<?php
/**
 * Expired transients.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Temporary cached values whose expiry time has passed.
 *
 * Only transients with an expiry time in the past are matched; transients
 * without an expiry are permanent by design and never touched. Rows are
 * removed with delete_option() / delete_network_option() so the option
 * caches stay correct — including on sites with a persistent object cache,
 * where delete_transient() would not reach leftover database rows.
 */
final class Expired_Transients extends Abstract_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'expired_transients';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Expired transients', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Temporary data that plugins stored with an end date that has already passed. WordPress or the plugin creates it again if it is needed.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'transients';
	}

	/**
	 * Whether network-wide (site) transients in the sitemeta table are included.
	 *
	 * @return bool
	 */
	private function includes_network(): bool {
		return is_multisite() && is_main_site();
	}

	/**
	 * Values for the WHERE clause of expired timeout rows in the options table:
	 * (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d.
	 *
	 * @return array<int, string|int>
	 */
	private function options_args(): array {
		global $wpdb;

		return array(
			$wpdb->esc_like( '_transient_timeout_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
			time(),
		);
	}

	/**
	 * Values for the WHERE clause of expired timeout rows in the sitemeta table:
	 * site_id = %d AND meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < %d.
	 *
	 * @return array<int, string|int>
	 */
	private function network_args(): array {
		global $wpdb;

		return array(
			get_current_network_id(),
			$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
			time(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		global $wpdb;

		list( $like_a, $like_b, $now ) = $this->options_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders; counts must be live.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d", $like_a, $like_b, $now ) );

		if ( $this->includes_network() ) {
			list( $site, $like, $now ) = $this->network_args();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders; counts must be live.
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < %d", $site, $like, $now ) );
		}

		return $count;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $after Cursor (last processed key).
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	protected function next_batch( int $after, int $limit ): array {
		global $wpdb;

		list( $like_a, $like_b, $now ) = $this->options_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders.
		return self::ints( $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d AND option_id > %d ORDER BY option_id ASC LIMIT %d", $like_a, $like_b, $now, $after, $limit ) ) );
	}

	/**
	 * Removes a timeout row (by ID) and the value row that belongs to it.
	 *
	 * @param int $id option_id of the timeout row.
	 * @return bool
	 */
	protected function delete_one( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lookup by primary key of a row found moments ago.
		$name = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_id = %d", $id ) );

		foreach ( array( '_site_transient_timeout_', '_transient_timeout_' ) as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				$value_name = str_replace( '_timeout_', '_', $prefix ) . substr( $name, strlen( $prefix ) );
				$kept       = $this->keep( Snapshot::options( array( $value_name, $name ) ) );

				if ( null === $kept ) {
					return false;
				}

				delete_option( $value_name );

				if ( ! delete_option( $name ) ) {
					$this->forget( $kept );
					return false;
				}

				return true;
			}
		}

		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param float $deadline Stop time (microtime).
	 * @return array
	 */
	public function clean( float $deadline ): array {
		$result = parent::clean( $deadline );

		if ( '' !== $result['error'] || ! $this->includes_network() ) {
			return $result;
		}

		// Network transients live in the sitemeta table on multisite.
		global $wpdb;

		$cursor = 0;
		while ( microtime( true ) < $deadline ) {
			list( $site, $like, $now ) = $this->network_args();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_key FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < %d AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", $site, $like, $now, $cursor, self::BATCH ) );

			if ( '' !== $wpdb->last_error ) {
				$result['error'] = $wpdb->last_error;
				break;
			}

			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				$cursor = max( $cursor, (int) $row->meta_id );

				if ( microtime( true ) >= $deadline ) {
					break 2;
				}

				$key   = (string) $row->meta_key;
				$value = '_site_transient_' . substr( $key, strlen( '_site_transient_timeout_' ) );
				$kept  = $this->keep( Snapshot::site_options( array( $value, $key ) ) );

				if ( null === $kept ) {
					$result['error'] = $this->last_error;
					break 2;
				}

				delete_network_option( null, $value );

				if ( delete_network_option( null, $key ) ) {
					++$result['deleted'];
				} else {
					$this->forget( $kept );
					++$result['failed'];
				}
			}
		}

		$result['timed_out'] = microtime( true ) >= $deadline;

		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		list( $like_a, $like_b, $now ) = $this->options_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name AS name, option_value AS expires FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND CAST(option_value AS UNSIGNED) < %d ORDER BY CAST(option_value AS UNSIGNED) DESC LIMIT %d", $like_a, $like_b, $now, $limit ) );

		if ( $this->includes_network() && count( (array) $rows ) < $limit ) {
			list( $site, $like, $now ) = $this->network_args();
			$left                      = $limit - count( (array) $rows );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL with placeholders.
			$more = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key AS name, meta_value AS expires FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < %d ORDER BY CAST(meta_value AS UNSIGNED) DESC LIMIT %d", $site, $like, $now, $left ) );
			$rows = array_merge( (array) $rows, (array) $more );
		}

		$out = array();
		foreach ( (array) $rows as $row ) {
			$name    = (string) $row->name;
			$network = 0 === strpos( $name, '_site_transient_timeout_' );
			$short   = (string) preg_replace( '/^_(site_)?transient_timeout_/', '', $name );

			$out[] = array(
				'label'  => $short,
				'detail' => $network ? __( 'Network transient', 'htl-database-cleaner' ) : __( 'Transient', 'htl-database-cleaner' ),
				'date'   => wp_date( 'Y-m-d H:i:s', (int) $row->expires ),
			);
		}

		return $out;
	}
}
