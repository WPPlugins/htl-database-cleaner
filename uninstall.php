<?php
/**
 * Uninstall routine.
 *
 * Removes only data created by HTL Database & Media Cleaner: its settings, last
 * scan, activity log, lock and short-lived result messages. Nothing else in
 * the database is touched.
 *
 * @package HTL_DB_Cleaner
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the plugin's options and transients for the current site.
 *
 * @return void
 */
function htldbc_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'htldbc_scheduled_cleanup' );

	// Copies of deleted images kept for undo: wp-content/uploads/htldbc-restore/ of this site.
	$htldbc_base = realpath( wp_get_upload_dir()['basedir'] );
	$htldbc_dir  = realpath( wp_get_upload_dir()['basedir'] . '/htldbc-restore' );
	if ( false !== $htldbc_base && false !== $htldbc_dir && 'htldbc-restore' === basename( $htldbc_dir ) && dirname( $htldbc_dir ) === $htldbc_base && ! is_link( $htldbc_dir ) ) {
		$htldbc_items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $htldbc_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $htldbc_items as $htldbc_item ) {
			if ( $htldbc_item->isDir() && ! $htldbc_item->isLink() ) {
				rmdir( $htldbc_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty folder inside the plugin's own folder.
			} else {
				wp_delete_file( $htldbc_item->getPathname() );
			}
		}
		rmdir( $htldbc_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The plugin's own folder.
	}

	// The plugin's own restore point table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'htldbc_restore' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing this plugin's own table on uninstall.

	foreach ( array( 'htldbc_settings', 'htldbc_log', 'htldbc_scan', 'htldbc_lock', 'htldbc_modules', 'htldbc_restore_points', 'htldbc_db_version', 'htldbc_media_scan', 'htldbc_media_used' ) as $htldbc_option ) {
		delete_option( $htldbc_option );
	}

	// One-time result messages: htldbc_result_{user ID}, kept for 10 minutes at most.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup of this plugin's own rows.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_htldbc_result_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_htldbc_result_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	$htldbc_offset = 0;

	do {
		$htldbc_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $htldbc_offset,
			)
		);

		foreach ( $htldbc_sites as $htldbc_site_id ) {
			switch_to_blog( (int) $htldbc_site_id );
			htldbc_uninstall_site();
			restore_current_blog();
		}

		$htldbc_offset += 100;
		$htldbc_batch   = count( $htldbc_sites );
	} while ( 100 === $htldbc_batch );
} else {
	htldbc_uninstall_site();
}
