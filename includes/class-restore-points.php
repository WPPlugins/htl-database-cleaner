<?php
/**
 * Restore points (undo).
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps an exact copy of every database row a cleanup removes, so the
 * cleanup can be undone.
 *
 * Rows are stored as JSON in the plugin's own table, grouped by restore
 * point. Restoring inserts them back with their original IDs (INSERT
 * IGNORE: a row that exists again is skipped and reported, never
 * overwritten), puts back parent links WordPress changed while deleting,
 * and recounts comment and term counts. Restored rows are removed from the
 * table as they go, so a restore that hits the time limit simply continues
 * where it stopped.
 */
final class Restore_Points {

	const OPTION     = 'htldbc_restore_points';
	const DB_OPTION  = 'htldbc_db_version';
	const DB_VERSION = '1';

	/**
	 * Logical table names and their restore order.
	 */
	const GROUPS = array(
		'posts'              => 1,
		'postmeta'           => 2,
		'term_relationships' => 3,
		'comments'           => 4,
		'commentmeta'        => 5,
		'options'            => 6,
		'sitemeta'           => 7,
		'usermeta'           => 8,
		'post_parent'        => 9,
		'comment_parent'     => 10,
		'file'               => 11,
		'cron'               => 14,
	);

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Restore point being restored right now, or ''.
	 *
	 * @var string
	 */
	private $restoring = '';

	/**
	 * Restore point being written during a cleanup, or ''.
	 *
	 * @var string
	 */
	private $current = '';

	/**
	 * Rows and bytes written to the current restore point.
	 *
	 * @var array{rows:int, bytes:int}
	 */
	private $written = array(
		'rows'  => 0,
		'bytes' => 0,
	);

	/**
	 * Whether storing failed during the current cleanup.
	 *
	 * @var string
	 */
	private $error = '';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * The plugin's table.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'htldbc_restore';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				point varchar(20) NOT NULL,
				grp tinyint(3) unsigned NOT NULL,
				tbl varchar(32) NOT NULL,
				data longtext NOT NULL,
				created bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (id),
				KEY point (point,grp,id),
				KEY created (created)
			) {$charset};"
		);

		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Creates the table after an update that skipped activation.
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Whether the table exists.
	 *
	 * @return bool
	 */
	public static function table_exists(): bool {
		global $wpdb;

		$table = self::table();

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check of the plugin's own table.
	}

	/**
	 * Days restore points are kept (0 = do not save restore points).
	 *
	 * @return int
	 */
	public function keep_days(): int {
		return $this->settings->get( 'restore_days' );
	}

	/**
	 * Whether restore points are being saved.
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->keep_days() > 0;
	}

	/**
	 * Starts a restore point for a cleanup.
	 *
	 * @return string Restore point ID, or '' when restore points are off or unavailable.
	 */
	public function begin(): string {
		$this->current = '';
		$this->error   = '';
		$this->written = array(
			'rows'  => 0,
			'bytes' => 0,
		);

		if ( ! $this->enabled() ) {
			return '';
		}

		self::maybe_install();

		if ( ! self::table_exists() ) {
			$this->error = __( 'The restore point table could not be created.', 'htl-database-cleaner' );
			return '';
		}

		$this->current = strtolower( wp_generate_password( 12, false, false ) );

		return $this->current;
	}

	/**
	 * Whether rows should be captured right now.
	 *
	 * @return bool
	 */
	public function is_recording(): bool {
		return '' !== $this->current && '' === $this->error;
	}

	/**
	 * Stores captured rows in the current restore point.
	 *
	 * @param array<int, array{0:string, 1:array<string, mixed>}> $rows List of [logical table, row].
	 * @return int[]|null IDs of the stored rows (empty when not recording), or null when storing failed.
	 */
	public function store( array $rows ): ?array {
		global $wpdb;

		if ( ! $this->is_recording() ) {
			return '' === $this->error ? array() : null;
		}

		$now = time();
		$ids = array();

		foreach ( $rows as $entry ) {
			list( $tbl, $row ) = $entry;

			if ( ! isset( self::GROUPS[ $tbl ] ) ) {
				continue;
			}

			$data = wp_json_encode( $row );

			$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes to the plugin's own table.
				self::table(),
				array(
					'point'   => $this->current,
					'grp'     => self::GROUPS[ $tbl ],
					'tbl'     => $tbl,
					'data'    => (string) $data,
					'created' => $now,
				),
				array( '%s', '%d', '%s', '%s', '%d' )
			);

			if ( false === $ok || false === $data ) {
				$this->error = '' !== $wpdb->last_error ? $wpdb->last_error : __( 'A row could not be saved to the restore point.', 'htl-database-cleaner' );
				$this->discard( $ids );
				return null;
			}

			$ids[] = (int) $wpdb->insert_id;
			++$this->written['rows'];
			$this->written['bytes'] += strlen( (string) $data );
		}

		return $ids;
	}

	/**
	 * Folder that holds copies of deleted files, inside the uploads folder.
	 *
	 * @return string
	 */
	public static function files_dir(): string {
		return trailingslashit( wp_get_upload_dir()['basedir'] ) . 'htldbc-restore';
	}

	/**
	 * Creates the copies folder with files that block directory listing and web access.
	 *
	 * @return bool
	 */
	private static function protect_files_dir(): bool {
		$dir = self::files_dir();

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);

		foreach ( $guards as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small guard file in the plugin's own folder.
			}
		}

		return true;
	}

	/**
	 * Whether a relative uploads path is safe (no "..", no absolute path).
	 *
	 * @param string $path Relative path.
	 * @return bool
	 */
	private static function safe_relative( string $path ): bool {
		return '' !== $path && false === strpos( $path, '..' ) && 0 !== strpos( $path, '/' ) && ! preg_match( '#^[a-z]:#i', $path ) && false === strpos( $path, "\0" );
	}

	/**
	 * Copies a file from the uploads folder into the current restore point.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 * @return int[]|null Stored row IDs (empty when not recording or the file is missing), or null on failure.
	 */
	public function store_file( string $relative ): ?array {
		if ( ! $this->is_recording() ) {
			return '' === $this->error ? array() : null;
		}

		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		$source   = trailingslashit( wp_get_upload_dir()['basedir'] ) . $relative;

		if ( ! self::safe_relative( $relative ) || ! is_file( $source ) ) {
			return array();
		}

		$target = self::files_dir() . '/' . $this->current . '/' . $relative;

		if ( ! self::protect_files_dir() || ! wp_mkdir_p( dirname( $target ) ) || ! copy( $source, $target ) ) {
			/* translators: %s: File path. */
			$this->error = sprintf( __( 'The file %s could not be copied to the restore point.', 'htl-database-cleaner' ), $relative );
			return null;
		}

		return $this->store(
			array(
				array(
					'file',
					array(
						'path' => $relative,
						'size' => (int) filesize( $target ),
					),
				),
			)
		);
	}

	/**
	 * Deletes a folder inside the copies folder, after checking where it is.
	 *
	 * @param string $dir Folder.
	 * @return void
	 */
	private static function remove_dir( string $dir ): void {
		$root = realpath( self::files_dir() );
		$real = realpath( $dir );

		if ( false === $root || false === $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || is_link( $dir ) ) {
			return;
		}

		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $real, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $items as $item ) {
			if ( $item->isLink() || $item->isFile() ) {
				wp_delete_file( $item->getPathname() );
			} elseif ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty folder inside the plugin's own copies folder.
			}
		}

		rmdir( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty folder inside the plugin's own copies folder.
	}

	/**
	 * Removes stored rows again (the delete they belonged to did not happen).
	 *
	 * @param int[] $ids Stored row IDs.
	 * @return void
	 */
	public function discard( array $ids ): void {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return;
		}

		$files = $wpdb->get_col( $wpdb->prepare( "SELECT data FROM %i WHERE tbl = 'file' AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::table() ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.
		foreach ( (array) $files as $data ) {
			$file = json_decode( (string) $data, true );
			if ( is_array( $file ) && isset( $file['path'] ) && self::safe_relative( (string) $file['path'] ) && '' !== $this->current ) {
				wp_delete_file( self::files_dir() . '/' . $this->current . '/' . $file['path'] );
			}
		}

		$bytes = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(LENGTH(data)), 0) FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::table() ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.
		$gone  = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::table() ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.

		$this->written['rows']  = max( 0, $this->written['rows'] - $gone );
		$this->written['bytes'] = max( 0, $this->written['bytes'] - $bytes );
	}

	/**
	 * Error that stopped the current restore point, if any.
	 *
	 * @return string
	 */
	public function error(): string {
		return $this->error;
	}

	/**
	 * Finishes the current restore point and records it.
	 *
	 * @param array<string, mixed> $result Cleanup result.
	 * @return array{id:string, rows:int, bytes:int, error:string} Summary for the result.
	 */
	public function finish( array $result ): array {
		$id      = $this->current;
		$summary = array(
			'id'    => '',
			'rows'  => $this->written['rows'],
			'bytes' => $this->written['bytes'],
			'error' => $this->error,
		);

		$this->current = '';

		if ( '' === $id ) {
			return $summary;
		}

		if ( 0 === $this->written['rows'] ) {
			$this->delete_rows( $id );
			return $summary;
		}

		$points        = $this->all();
		$points[ $id ] = array(
			'id'       => $id,
			'time'     => (int) $result['time'],
			'trigger'  => isset( $result['trigger'] ) ? (string) $result['trigger'] : 'manual',
			'user_id'  => get_current_user_id(),
			'rows'     => $this->written['rows'],
			'bytes'    => $this->written['bytes'],
			'items'    => wp_list_pluck( (array) $result['items'], 'label' ),
			'status'   => 'available',
			'restored' => 0,
			'skipped'  => 0,
		);

		$this->save( $points );

		$summary['id'] = $id;

		return $summary;
	}

	/**
	 * All restore points, newest first.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		$points = get_option( self::OPTION, array() );
		$points = is_array( $points ) ? array_filter( $points, 'is_array' ) : array();

		uasort(
			$points,
			static function ( $a, $b ) {
				return (int) $b['time'] - (int) $a['time'];
			}
		);

		return $points;
	}

	/**
	 * One restore point.
	 *
	 * @param string $id Restore point ID.
	 * @return array<string, mixed>|null
	 */
	public function get( string $id ): ?array {
		$points = $this->all();

		return isset( $points[ $id ] ) ? $points[ $id ] : null;
	}

	/**
	 * Saves the index.
	 *
	 * @param array<string, array<string, mixed>> $points Restore points.
	 * @return void
	 */
	private function save( array $points ): void {
		update_option( self::OPTION, $points, false );
	}

	/**
	 * Deletes the stored rows of a restore point.
	 *
	 * @param string $id Restore point ID.
	 * @return void
	 */
	private function delete_rows( string $id ): void {
		global $wpdb;

		if ( self::table_exists() ) {
			$suppressed = $wpdb->suppress_errors( true );
			$wpdb->delete( self::table(), array( 'point' => $id ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$wpdb->suppress_errors( $suppressed );
		}

		if ( preg_match( '/^[a-z0-9]+$/', $id ) && is_dir( self::files_dir() . '/' . $id ) ) {
			self::remove_dir( self::files_dir() . '/' . $id );
		}
	}

	/**
	 * Removes restore points older than the setting (and orphaned rows).
	 *
	 * @return int Number of restore points removed.
	 */
	public function prune(): int {
		global $wpdb;

		$days    = $this->keep_days();
		$cutoff  = time() - max( 1, $days ) * DAY_IN_SECONDS;
		$points  = $this->all();
		$removed = 0;

		foreach ( $points as $id => $point ) {
			if ( ! isset( $point['status'], $point['time'] ) ) {
				unset( $points[ $id ] );
				continue;
			}

			if ( 'available' === $point['status'] && ( 0 === $days || (int) $point['time'] < $cutoff ) ) {
				$this->delete_rows( (string) $id );
				$points[ $id ]['status'] = 'expired';
				++$removed;
			}
		}

		// Keep the index short: forget expired or restored entries after 90 days.
		foreach ( $points as $id => $point ) {
			if ( 'available' !== $point['status'] && (int) $point['time'] < time() - 90 * DAY_IN_SECONDS ) {
				unset( $points[ $id ] );
			}
		}

		$this->save( $points );

		if ( self::table_exists() ) {
			$suppressed = $wpdb->suppress_errors( true );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %d', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.
			$wpdb->suppress_errors( $suppressed );
		}

		return $removed;
	}

	/**
	 * Real table and its primary key (or unique key) for a logical table.
	 *
	 * @param string $tbl Logical table.
	 * @return array{0:string, 1:string}|null
	 */
	private static function target( string $tbl ): ?array {
		global $wpdb;

		$map = array(
			'posts'              => array( $wpdb->posts, 'ID' ),
			'postmeta'           => array( $wpdb->postmeta, 'meta_id' ),
			'term_relationships' => array( $wpdb->term_relationships, 'object_id' ),
			'comments'           => array( $wpdb->comments, 'comment_ID' ),
			'commentmeta'        => array( $wpdb->commentmeta, 'meta_id' ),
			'options'            => array( $wpdb->options, 'option_id' ),
			'sitemeta'           => array( is_multisite() ? $wpdb->sitemeta : '', 'meta_id' ),
			'usermeta'           => array( $wpdb->usermeta, 'umeta_id' ),
		);

		return isset( $map[ $tbl ] ) && '' !== $map[ $tbl ][0] ? $map[ $tbl ] : null;
	}

	/**
	 * Column names of a table (to accept only real columns from stored JSON).
	 *
	 * @param string $table Table name.
	 * @return string[]
	 */
	private static function columns( string $table ): array {
		global $wpdb;

		static $cache = array();

		if ( ! isset( $cache[ $table ] ) ) {
			$cache[ $table ] = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $table ), 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Reads column names of a WordPress table.
		}

		return $cache[ $table ];
	}

	/**
	 * Restores a restore point.
	 *
	 * @param string $id Restore point ID.
	 * @return array<string, mixed> Result.
	 */
	public function restore( string $id ): array {
		global $wpdb;

		$start  = microtime( true );
		$point  = $this->get( $id );
		$result = array(
			'type'     => 'restore',
			'time'     => time(),
			'status'   => 'failed',
			'duration' => 0.0,
			'restored' => 0,
			'skipped'  => 0,
			'left'     => 0,
			'message'  => '',
			'point'    => $id,
		);

		if ( null === $point || 'available' !== $point['status'] ) {
			$result['message'] = __( 'This restore point is no longer available.', 'htl-database-cleaner' );
			return $result;
		}

		if ( ! self::table_exists() ) {
			$result['message'] = __( 'The restore point table is missing.', 'htl-database-cleaner' );
			return $result;
		}

		if ( ! Lock::acquire() ) {
			$result['status']  = 'busy';
			$result['message'] = __( 'A cleanup or restore is already running. Please try again in a minute.', 'htl-database-cleaner' );
			return $result;
		}

		$deadline        = $start + Cleaner::time_budget();
		$suppressed      = $wpdb->suppress_errors( true );
		$this->restoring = $id;
		$affected        = array(
			'posts'     => array(),
			'post_rows' => array(),
			'comments'  => array(),
			'tt'        => array(),
			'options'   => array(),
			'site'      => array(),
			'meta'      => array(),
		);

		try {
			while ( microtime( true ) < $deadline ) {
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, tbl, data FROM %i WHERE point = %s ORDER BY grp ASC, id ASC LIMIT 200', self::table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.

				if ( empty( $rows ) ) {
					break;
				}

				$done = array();

				foreach ( $rows as $stored ) {
					if ( microtime( true ) >= $deadline ) {
						break;
					}

					$data = json_decode( (string) $stored->data, true );
					$ok   = is_array( $data ) ? $this->restore_row( (string) $stored->tbl, $data, $affected ) : null;

					if ( true === $ok ) {
						++$result['restored'];
					} elseif ( false === $ok ) {
						++$result['skipped'];
					} else {
						$result['message'] = '' !== $wpdb->last_error ? $wpdb->last_error : __( 'A stored row could not be read.', 'htl-database-cleaner' );
						break 2;
					}

					$done[] = (int) $stored->id;
				}

				if ( $done ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $done ), '%d' ) ) . ')', array_merge( array( self::table() ), $done ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.
				}
			}

			$this->refresh( $affected );

			$result['left'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE point = %s', self::table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; values are placeholders.
		} finally {
			$wpdb->suppress_errors( $suppressed );
			$this->restoring = '';
			Lock::release();
		}

		$points = $this->all();
		if ( isset( $points[ $id ] ) ) {
			$points[ $id ]['restored'] = (int) $points[ $id ]['restored'] + $result['restored'];
			$points[ $id ]['skipped']  = (int) $points[ $id ]['skipped'] + $result['skipped'];

			if ( 0 === $result['left'] && '' === $result['message'] ) {
				$points[ $id ]['status']      = 'restored';
				$points[ $id ]['restored_at'] = time();

				if ( is_dir( self::files_dir() . '/' . $id ) ) {
					self::remove_dir( self::files_dir() . '/' . $id );
				}
			}

			$this->save( $points );
			$point = $points[ $id ];
		}

		if ( '' !== $result['message'] ) {
			$result['status'] = $result['restored'] > 0 ? 'partial' : 'failed';
		} elseif ( $result['left'] > 0 ) {
			$result['status']  = 'partial';
			$result['message'] = sprintf(
				/* translators: %s: Number of rows. */
				__( '%s rows are still waiting — the time limit for one run was reached. Click “Continue restoring” to finish.', 'htl-database-cleaner' ),
				number_format_i18n( $result['left'] )
			);
		} else {
			$result['status'] = 'success';
		}

		$result['total_restored'] = (int) $point['restored'];
		$result['total_skipped']  = (int) $point['skipped'];
		$result['duration']       = round( microtime( true ) - $start, 2 );

		return $result;
	}

	/**
	 * Restores one stored row.
	 *
	 * @param string                           $tbl      Logical table.
	 * @param array<string, mixed>             $row      Row data.
	 * @param array<string, array<int, mixed>> $affected Objects to refresh afterwards (by reference).
	 * @return bool|null True restored, false skipped (exists already), null on a database error.
	 */
	private function restore_row( string $tbl, array $row, array &$affected ): ?bool {
		global $wpdb;

		if ( 'post_parent' === $tbl || 'comment_parent' === $tbl ) {
			return $this->restore_parent( $tbl, $row, $affected );
		}

		if ( 'file' === $tbl ) {
			return $this->restore_file( $row );
		}

		if ( 'cron' === $tbl ) {
			return $this->restore_cron( $row );
		}

		$target = self::target( $tbl );
		if ( null === $target ) {
			return false;
		}

		list( $table ) = $target;

		$inserted = $this->insert_row( $table, $row );

		if ( null !== $inserted ) {
			$this->note( $tbl, $row, $affected );
		}

		return $inserted;
	}

	/**
	 * Inserts a stored row (INSERT IGNORE: an existing row is never overwritten).
	 *
	 * @param string               $table Table name.
	 * @param array<string, mixed> $row   Row.
	 * @return bool|null True inserted, false skipped, null on a database error.
	 */
	private function insert_row( string $table, array $row ): ?bool {
		global $wpdb;

		// Only real columns (checked against DESCRIBE). A NULL value is left out, so the
		// column gets its default, which is NULL for every nullable WordPress column.
		$columns = array();
		$values  = array();
		foreach ( array_intersect( array_keys( $row ), self::columns( $table ) ) as $column ) {
			if ( null !== $row[ $column ] ) {
				$columns[] = (string) $column;
				$values[]  = (string) $row[ $column ];
			}
		}

		if ( empty( $columns ) ) {
			return false;
		}

		$wpdb->flush();

		// Table and column names are %i placeholders; every value is a %s placeholder.
		// The number of placeholders always equals 1 + count( $columns ) + count( $values ).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Restoring a saved row; one placeholder per column and value.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (' . implode( ',', array_fill( 0, count( $columns ), '%i' ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ')',
				array_merge( array( $table ), $columns, $values )
			)
		);
		// phpcs:enable

		if ( false === $inserted ) {
			return null;
		}

		return 1 === (int) $inserted;
	}

	/**
	 * Schedules a removed task again (unless it is scheduled already).
	 *
	 * @param array<string, mixed> $row Stored event.
	 * @return bool
	 */
	private function restore_cron( array $row ): bool {
		$hook = isset( $row['hook'] ) ? (string) $row['hook'] : '';
		$args = isset( $row['args'] ) && is_array( $row['args'] ) ? $row['args'] : array();

		if ( '' === $hook || false !== wp_next_scheduled( $hook, $args ) ) {
			return false;
		}

		$time     = max( (int) $row['time'], time() + MINUTE_IN_SECONDS );
		$schedule = isset( $row['schedule'] ) ? (string) $row['schedule'] : '';

		if ( '' !== $schedule && isset( wp_get_schedules()[ $schedule ] ) ) {
			return true === wp_schedule_event( $time, $schedule, $hook, $args, true );
		}

		return true === wp_schedule_single_event( $time, $hook, $args, true );
	}

	/**
	 * Copies a saved file back to the uploads folder (never over an existing file).
	 *
	 * @param array<string, mixed> $row Stored file entry.
	 * @return bool|null True restored, false skipped, null on failure.
	 */
	private function restore_file( array $row ): ?bool {
		$relative = isset( $row['path'] ) ? (string) $row['path'] : '';

		if ( ! self::safe_relative( $relative ) || '' === $this->restoring ) {
			return false;
		}

		$copy   = self::files_dir() . '/' . $this->restoring . '/' . $relative;
		$target = trailingslashit( wp_get_upload_dir()['basedir'] ) . $relative;

		if ( ! is_file( $copy ) || file_exists( $target ) ) {
			return false;
		}

		if ( ! wp_mkdir_p( dirname( $target ) ) || ! copy( $copy, $target ) ) {
			return null;
		}

		wp_delete_file( $copy );

		return true;
	}

	/**
	 * Puts back a parent link that WordPress changed while deleting.
	 *
	 * @param string                           $tbl      post_parent or comment_parent.
	 * @param array<string, mixed>             $row      Stored link.
	 * @param array<string, array<int, mixed>> $affected Objects to refresh (by reference).
	 * @return bool|null
	 */
	private function restore_parent( string $tbl, array $row, array &$affected ): ?bool {
		global $wpdb;

		$id     = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$parent = isset( $row['parent'] ) ? (int) $row['parent'] : 0;
		$now    = isset( $row['now'] ) ? (int) $row['now'] : 0;

		if ( $id <= 0 ) {
			return false;
		}

		if ( 'post_parent' === $tbl ) {
			// Only change it back if nobody changed it again since the cleanup.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restoring a link removed by the cleanup.
			$updated             = $wpdb->update(
				$wpdb->posts,
				array( 'post_parent' => $parent ),
				array(
					'ID'          => $id,
					'post_parent' => $now,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
			$affected['posts'][] = $id;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restoring a link removed by the cleanup.
			$updated                = $wpdb->update(
				$wpdb->comments,
				array( 'comment_parent' => $parent ),
				array(
					'comment_ID'     => $id,
					'comment_parent' => $now,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
			$affected['comments'][] = $id;
		}

		return false === $updated ? null : (bool) $updated;
	}

	/**
	 * Remembers which caches and counts must be refreshed.
	 *
	 * @param string                           $tbl      Logical table.
	 * @param array<string, mixed>             $row      Row.
	 * @param array<string, array<int, mixed>> $affected Objects (by reference).
	 * @return void
	 */
	private function note( string $tbl, array $row, array &$affected ): void {
		switch ( $tbl ) {
			case 'posts':
				$affected['posts'][]     = (int) $row['ID'];
				$affected['post_rows'][] = (int) $row['ID'];
				break;
			case 'postmeta':
				$affected['meta'][] = array( 'post_meta', (int) $row['post_id'] );
				break;
			case 'term_relationships':
				$affected['tt'][]   = (int) $row['term_taxonomy_id'];
				$affected['meta'][] = array( 'rel', (int) $row['object_id'] );
				break;
			case 'comments':
				$affected['comments'][] = (int) $row['comment_ID'];
				break;
			case 'commentmeta':
				$affected['meta'][] = array( 'comment_meta', (int) $row['comment_id'] );
				break;
			case 'usermeta':
				$affected['meta'][] = array( 'user_meta', (int) $row['user_id'] );
				break;
			case 'options':
				$affected['options'][] = (string) $row['option_name'];
				break;
			case 'sitemeta':
				$affected['site'][] = (string) $row['meta_key'];
				break;
		}
	}

	/**
	 * Clears caches and recounts what restored rows affect.
	 *
	 * @param array<string, array<int, mixed>> $affected Objects.
	 * @return void
	 */
	private function refresh( array $affected ): void {
		global $wpdb;

		foreach ( array_unique( $affected['posts'] ) as $post_id ) {
			clean_post_cache( (int) $post_id );
		}

		$comment_posts = array();
		foreach ( array_unique( $affected['comments'] ) as $comment_id ) {
			clean_comment_cache( (int) $comment_id );
			$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT comment_post_ID FROM {$wpdb->comments} WHERE comment_ID = %d", $comment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lookup after restore.
			if ( $post_id > 0 ) {
				$comment_posts[ $post_id ] = true;
			}
		}

		// A post restored from the restore point already has its exact original count.
		foreach ( array_diff( array_keys( $comment_posts ), $affected['post_rows'] ) as $post_id ) {
			wp_update_comment_count_now( (int) $post_id );
		}

		foreach ( $affected['meta'] as $meta ) {
			if ( 'rel' === $meta[0] ) {
				foreach ( get_taxonomies() as $taxonomy ) {
					wp_cache_delete( $meta[1], $taxonomy . '_relationships' );
				}
				continue;
			}

			wp_cache_delete( $meta[1], $meta[0] );
		}

		$tt_ids = array_values( array_unique( array_map( 'intval', $affected['tt'] ) ) );
		if ( $tt_ids ) {
			$by_tax = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN (" . implode( ',', array_fill( 0, count( $tt_ids ), '%d' ) ) . ')', $tt_ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per ID.
			$groups = array();
			foreach ( (array) $by_tax as $tax_row ) {
				$groups[ (string) $tax_row->taxonomy ][] = (int) $tax_row->term_taxonomy_id;
			}
			foreach ( $groups as $taxonomy => $ids ) {
				if ( taxonomy_exists( $taxonomy ) ) {
					wp_update_term_count_now( $ids, $taxonomy );
				}
			}
		}

		if ( $affected['options'] ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			foreach ( array_unique( $affected['options'] ) as $name ) {
				wp_cache_delete( $name, 'options' );
			}
		}

		if ( $affected['site'] && is_multisite() ) {
			$network = get_current_network_id();
			wp_cache_delete( $network . ':notoptions', 'site-options' );
			foreach ( array_unique( $affected['site'] ) as $key ) {
				wp_cache_delete( $network . ':' . $key, 'site-options' );
			}
		}
	}

	/**
	 * Removes every restore point (used by the settings "0 days" and uninstall).
	 *
	 * @return void
	 */
	public static function drop_table(): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin's own table, on uninstall.
	}
}
