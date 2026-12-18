<?php
/**
 * Run lock.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Prevents two cleanups (or optimizations) from running at the same time,
 * for example when a button is clicked twice or two administrators work at
 * once. The lock row is inserted atomically and expires on its own.
 */
final class Lock {

	const OPTION = 'htldbc_lock';
	const TTL    = 300;

	/**
	 * Tries to take the lock.
	 *
	 * @return bool True when this request now holds the lock.
	 */
	public static function acquire(): bool {
		global $wpdb;

		// A lock left behind by a request that died is released after TTL seconds.
		$since = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock must bypass every cache.
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION )
		);

		if ( $since > 0 && $since < time() - self::TTL ) {
			self::release();
		}

		// INSERT IGNORE succeeds for exactly one request.
		$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert is the point of the lock.
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				self::OPTION,
				(string) time()
			)
		);

		return 1 === $inserted;
	}

	/**
	 * Releases the lock.
	 *
	 * @return void
	 */
	public static function release(): void {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => self::OPTION ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock row is never cached.
		wp_cache_delete( self::OPTION, 'options' );
	}
}
