<?php
/**
 * Database tables.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Lists this site's tables and optimizes the ones the user selects.
 *
 * Only tables that start with this site's table prefix are listed. Table
 * names submitted from a form are never used directly: they must match a
 * name in that list.
 */
final class Tables {

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Logger $logger Logger.
	 */
	public function __construct( Logger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * This site's tables with their sizes.
	 *
	 * @return array<string, array{name:string, engine:string, rows:int, size:int, free:int}>
	 */
	public function all(): array {
		global $wpdb;

		$prefix = $wpdb->get_blog_prefix();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live table statistics.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_ROWS AS row_count, DATA_LENGTH AS data_size, INDEX_LENGTH AS index_size, DATA_FREE AS free FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_TYPE = %s AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME',
				DB_NAME,
				'BASE TABLE',
				$wpdb->esc_like( $prefix ) . '%'
			)
		);

		$tables = array();
		foreach ( (array) $rows as $row ) {
			$name = (string) $row->name;

			// On the main site of a multisite network, wp_2_… tables belong to other sites.
			if ( is_multisite() && preg_match( '/^' . preg_quote( $prefix, '/' ) . '[0-9]+_/', $name ) ) {
				continue;
			}

			$tables[ $name ] = array(
				'name'   => $name,
				'engine' => (string) $row->engine,
				'rows'   => (int) $row->row_count,
				'size'   => (int) $row->data_size + (int) $row->index_size,
				'free'   => (int) $row->free,
			);
		}

		return $tables;
	}

	/**
	 * Totals for a table list.
	 *
	 * @param array<string, array<string, mixed>> $tables Tables.
	 * @return array{count:int, size:int, free:int}
	 */
	public static function totals( array $tables ): array {
		return array(
			'count' => count( $tables ),
			'size'  => (int) array_sum( wp_list_pluck( $tables, 'size' ) ),
			'free'  => (int) array_sum( wp_list_pluck( $tables, 'free' ) ),
		);
	}

	/**
	 * Whether a table is worth optimizing: at least 1 MB and 10% free space.
	 *
	 * @param array<string, mixed> $table Table.
	 * @return bool
	 */
	public static function is_recommended( array $table ): bool {
		return (int) $table['free'] >= MB_IN_BYTES && (int) $table['free'] >= 0.1 * max( 1, (int) $table['size'] );
	}

	/**
	 * Optimizes the selected tables.
	 *
	 * @param mixed $names Raw table names from a form.
	 * @return array<string, mixed>
	 */
	public function optimize( $names ): array {
		global $wpdb;

		$known  = $this->all();
		$names  = is_array( $names ) ? array_map( 'strval', array_filter( $names, 'is_scalar' ) ) : array();
		$names  = array_values( array_intersect( array_keys( $known ), $names ) );
		$start  = microtime( true );
		$result = array(
			'type'     => 'optimize',
			'time'     => time(),
			'status'   => 'nothing',
			'duration' => 0.0,
			'deleted'  => 0,
			'items'    => array(),
		);

		if ( empty( $names ) ) {
			return $result;
		}

		if ( ! Lock::acquire() ) {
			$result['status'] = 'busy';
			return $result;
		}

		$deadline   = $start + Cleaner::time_budget();
		$suppressed = $wpdb->suppress_errors( true );

		try {
			foreach ( $names as $name ) {
				$row = array(
					'id'        => $name,
					'label'     => $name,
					'before'    => (int) $known[ $name ]['free'],
					'deleted'   => 0,
					'failed'    => 0,
					'remaining' => 0,
					'status'    => 'skipped',
					'message'   => __( 'Not started: the time limit for one run was reached. Run it again for the remaining tables.', 'htl-database-cleaner' ),
				);

				if ( microtime( true ) < $deadline ) {
					list( $row['status'], $row['message'] ) = $this->optimize_one( $name );
				}

				$result['items'][] = $row;
			}
		} finally {
			$wpdb->suppress_errors( $suppressed );
			Lock::release();
		}

		$result['status']   = Cleaner::overall( $result['items'] );
		$result['duration'] = round( microtime( true ) - $start, 2 );

		$this->logger->add( $result );

		return $result;
	}

	/**
	 * Runs OPTIMIZE TABLE and reads the server's answer.
	 *
	 * @param string $name Verified table name.
	 * @return array{0:string, 1:string} Status and message.
	 */
	private function optimize_one( string $name ): array {
		global $wpdb;

		$wpdb->flush();

		// The name was matched against this site's table list before; it is still passed as a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( 'OPTIMIZE TABLE %i', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Optimizing a table the user selected.

		if ( '' !== $wpdb->last_error ) {
			return array( 'failed', $wpdb->last_error );
		}

		$messages = array();
		$failed   = false;

		foreach ( (array) $rows as $row ) {
			$type = isset( $row->Msg_type ) ? strtolower( (string) $row->Msg_type ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Column name set by MySQL.
			$text = isset( $row->Msg_text ) ? (string) $row->Msg_text : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Column name set by MySQL.

			if ( 'error' === $type ) {
				$failed = true;
			}

			// InnoDB always adds this note; it is the normal way InnoDB optimizes.
			if ( false !== stripos( $text, 'doing recreate + analyze instead' ) ) {
				continue;
			}

			if ( '' !== $text ) {
				$messages[] = $text;
			}
		}

		if ( empty( $rows ) ) {
			return array( 'failed', __( 'The database server did not answer.', 'htl-database-cleaner' ) );
		}

		if ( $failed ) {
			return array( 'failed', implode( ' ', array_unique( $messages ) ) );
		}

		return array( 'done', __( 'Optimized. The database server reported OK.', 'htl-database-cleaner' ) );
	}
}
