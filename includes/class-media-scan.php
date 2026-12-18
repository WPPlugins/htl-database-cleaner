<?php
/**
 * Unused image scan.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Finds images in the Media Library that are not used anywhere.
 *
 * The scan walks once through every place WordPress and common plugins keep
 * image references — post content (blocks, galleries, shortcodes, page
 * builder JSON), post meta (featured images, product galleries, custom
 * fields), term meta (category images) and site options (logo, site icon,
 * theme and widget settings) — and collects every image file path and every
 * number that could be an image ID. An image counts as unused only when
 * neither its file nor its ID was found anywhere, so doubt always means
 * "used". Big sites are scanned in steps; the progress is stored and the
 * scan continues where it stopped.
 */
final class Media_Scan {

	const OPTION      = 'htldbc_media_scan';
	const USED_OPTION = 'htldbc_media_used';

	const PHASES = array( 'posts', 'postmeta', 'termmeta', 'options', 'evaluate' );

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Current scan state.
	 *
	 * @return array<string, mixed>
	 */
	public function state(): array {
		$state = get_option( self::OPTION, array() );

		return is_array( $state ) && isset( $state['status'] ) ? $state : array( 'status' => 'none' );
	}

	/**
	 * Starts a fresh scan.
	 *
	 * @return void
	 */
	public function start(): void {
		update_option(
			self::OPTION,
			array(
				'status'  => 'running',
				'phase'   => 'posts',
				'cursor'  => 0,
				'started' => time(),
				'checked' => 0,
				'unused'  => array(),
				'bytes'   => 0,
			),
			false
		);
		update_option(
			self::USED_OPTION,
			array(
				'files' => array(),
				'ids'   => array(),
			),
			false
		);
	}

	/**
	 * Continues the scan until it is done or the deadline passes.
	 *
	 * @param float $deadline Stop time (microtime).
	 * @return array<string, mixed> New state.
	 */
	public function step( float $deadline ): array {
		$state = $this->state();

		if ( 'running' !== $state['status'] ) {
			return $state;
		}

		$used = get_option( self::USED_OPTION, array() );
		$used = is_array( $used ) && isset( $used['files'], $used['ids'] ) ? $used : array(
			'files' => array(),
			'ids'   => array(),
		);

		// At least one batch per step, so a scan always moves forward.
		do {
			$phase = (string) $state['phase'];
			$rows  = 'evaluate' === $phase ? $this->evaluate( $state, $used ) : $this->collect( $phase, (int) $state['cursor'], $used );

			if ( null === $rows ) {
				$next = array_search( $phase, self::PHASES, true );
				$next = false === $next ? count( self::PHASES ) : $next + 1;

				if ( isset( self::PHASES[ $next ] ) ) {
					$state['phase']  = self::PHASES[ $next ];
					$state['cursor'] = 0;
				} else {
					$state['status']   = 'done';
					$state['finished'] = time();
				}
			} else {
				$state['cursor'] = $rows;
			}
		} while ( microtime( true ) < $deadline && 'running' === $state['status'] );

		if ( 'done' === $state['status'] ) {
			delete_option( self::USED_OPTION );
		} else {
			update_option( self::USED_OPTION, $used, false );
		}

		update_option( self::OPTION, $state, false );

		return $state;
	}

	/**
	 * Progress in percent (rough, by phase).
	 *
	 * @param array<string, mixed> $state State.
	 * @return int
	 */
	public static function progress( array $state ): int {
		if ( 'done' === $state['status'] ) {
			return 100;
		}

		$index = array_search( $state['phase'] ?? 'posts', self::PHASES, true );

		return (int) min( 99, round( ( false === $index ? 0 : $index ) / count( self::PHASES ) * 100 ) + 5 );
	}

	/**
	 * Reads one batch of a phase and collects references.
	 *
	 * @param string                        $phase  Phase.
	 * @param int                           $cursor Last processed key.
	 * @param array{files:array, ids:array} $used   Collected references (by reference).
	 * @return int|null New cursor, or null when the phase is finished.
	 */
	private function collect( string $phase, int $cursor, array &$used ): ?int {
		global $wpdb;

		switch ( $phase ) {
			case 'posts':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID AS k, CONCAT(post_content, ' ', post_excerpt) AS v FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision', 'attachment') AND post_status <> 'auto-draft' ORDER BY ID ASC LIMIT 100", $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch scan.
				break;
			case 'postmeta':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS k, meta_key AS mk, meta_value AS v FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_time', '_wp_trash_meta_status') ORDER BY meta_id ASC LIMIT 1000", $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch scan.
				break;
			case 'termmeta':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS k, meta_key AS mk, meta_value AS v FROM {$wpdb->termmeta} WHERE meta_id > %d ORDER BY meta_id ASC LIMIT 1000", $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch scan.
				break;
			case 'options':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id AS k, option_name AS mk, option_value AS v FROM {$wpdb->options} WHERE option_id > %d AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN ('cron', 'rewrite_rules') ORDER BY option_id ASC LIMIT 200", $cursor, $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%', $wpdb->esc_like( 'htldbc_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch scan.
				break;
			default:
				return null;
		}

		if ( empty( $rows ) ) {
			return null;
		}

		foreach ( $rows as $row ) {
			$this->find_references( (string) $row->v, 'posts' === $phase ? '' : (string) $row->mk, $used );
			$cursor = max( $cursor, (int) $row->k );
		}

		return $cursor;
	}

	/**
	 * Collects image file paths and possible image IDs from a value.
	 *
	 * @param string                        $value Text, JSON or serialized data.
	 * @param string                        $key   Meta key or option name ('' for content).
	 * @param array{files:array, ids:array} $used  Collected references (by reference).
	 * @return void
	 */
	public function find_references( string $value, string $key, array &$used ): void {
		if ( '' === $value ) {
			return;
		}

		// Page builders store JSON with escaped slashes; links may be URL-encoded.
		$text = str_replace( array( '\\/', '\\\\/' ), '/', $value );
		if ( false !== strpos( $text, '%2F' ) ) {
			$text .= ' ' . rawurldecode( $text );
		}

		// File paths below the uploads folder.
		if ( preg_match_all( '#' . preg_quote( self::uploads_path(), '#' ) . '/([^\s"\'<>()\\\\?\#,;]+?\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?|ico|heic))#i', $text, $m ) ) {
			foreach ( $m[1] as $path ) {
				$used['files'][ self::stem( $path ) ] = true;
			}
		}

		// A value that is only a number (or a list of numbers), e.g. a featured image or gallery field.
		$trim = trim( $value );
		if ( preg_match( '/^\d+(\s*,\s*\d+)*$/', $trim ) ) {
			foreach ( preg_split( '/\s*,\s*/', $trim ) as $id ) {
				$used['ids'][ (int) $id ] = true;
			}
		}

		$patterns = array(
			'/wp-image-(\d+)/',
			'/attachment_(\d+)/',
			'/"(?:id|ID|imageId|image_id|mediaId|media_id|attachment_id|attachmentId|thumbnail_id|logo|icon|image)"\s*:\s*"?(\d+)/',
			'/\bids\s*=\s*["\']?([\d,\s]+)/',
			'/\b(?:id|image|attachment|media)\s*=\s*["\']?(\d+)/',
		);

		// Serialized settings (theme mods, widgets, custom field groups) are scanned for every number.
		if ( '' !== $key && ( is_serialized( $trim ) || 0 === strpos( $key, 'theme_mods_' ) || 0 === strpos( $key, 'widget_' ) ) ) {
			$patterns[] = '/i:(\d+);/';
			$patterns[] = '/s:\d+:"(\d+)"/';
		}

		foreach ( $patterns as $pattern ) {
			if ( preg_match_all( $pattern, $value, $m ) ) {
				foreach ( $m[1] as $match ) {
					foreach ( preg_split( '/[\s,]+/', (string) $match ) as $id ) {
						if ( '' !== $id ) {
							$used['ids'][ (int) $id ] = true;
						}
					}
				}
			}
		}
	}

	/**
	 * Uploads folder path as it appears in URLs, e.g. "wp-content/uploads".
	 *
	 * @return string
	 */
	public static function uploads_path(): string {
		$dir  = wp_get_upload_dir();
		$path = (string) wp_parse_url( (string) $dir['baseurl'], PHP_URL_PATH );

		return trim( $path, '/' );
	}

	/**
	 * Normalized file key: folder + name without size suffix and extension.
	 *
	 * "2024/05/photo-300x200.jpg", "2024/05/photo-scaled.jpg" and
	 * "2024/05/photo.jpg" all become "2024/05/photo".
	 *
	 * @param string $path Path relative to the uploads folder.
	 * @return string
	 */
	public static function stem( string $path ): string {
		$path = strtolower( ltrim( str_replace( '\\', '/', $path ), '/' ) );
		$path = (string) preg_replace( '/\.[a-z0-9]+$/', '', $path );
		$path = (string) preg_replace( '/-\d+x\d+$/', '', $path );
		$path = (string) preg_replace( '/-(scaled|rotated)$/', '', $path );
		$path = (string) preg_replace( '/-e\d{13}$/', '', $path );

		return $path;
	}

	/**
	 * Every stem an attachment can appear under.
	 *
	 * @param int $id Attachment ID.
	 * @return string[]
	 */
	public static function stems( int $id ): array {
		$stems = array();
		$file  = (string) get_post_meta( $id, '_wp_attached_file', true );

		if ( '' !== $file ) {
			$stems[] = self::stem( $file );
		}

		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['original_image'] ) && '' !== $file ) {
			$stems[] = self::stem( trailingslashit( dirname( $file ) ) . $meta['original_image'] );
		}

		return array_values( array_unique( $stems ) );
	}

	/**
	 * Checks one batch of images against the collected references.
	 *
	 * @param array<string, mixed>          $state State (by reference).
	 * @param array{files:array, ids:array} $used  References.
	 * @return int|null New cursor, or null when done.
	 */
	private function evaluate( array &$state, array $used ): ?int {
		global $wpdb;

		$cursor = (int) $state['cursor'];
		$cutoff = $this->cutoff();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_date FROM {$wpdb->posts} WHERE ID > %d AND post_type = 'attachment' AND post_mime_type LIKE %s ORDER BY ID ASC LIMIT 300", $cursor, $wpdb->esc_like( 'image/' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch scan.

		if ( empty( $rows ) ) {
			return null;
		}

		$special = array_map( 'intval', array( get_option( 'site_icon' ), get_option( 'site_logo' ), get_theme_mod( 'custom_logo' ) ) );

		foreach ( $rows as $row ) {
			$id     = (int) $row->ID;
			$cursor = max( $cursor, $id );
			++$state['checked'];

			if ( isset( $used['ids'][ $id ] ) || in_array( $id, $special, true ) ) {
				continue;
			}

			if ( '' !== $cutoff && (string) $row->post_date >= $cutoff ) {
				continue;
			}

			foreach ( self::stems( $id ) as $stem ) {
				if ( isset( $used['files'][ $stem ] ) ) {
					continue 2;
				}
			}

			$state['unused'][] = $id;
			$state['bytes']   += self::bytes( $id );
		}

		return $cursor;
	}

	/**
	 * Images newer than this local date are skipped ('' = no limit).
	 *
	 * @return string
	 */
	private function cutoff(): string {
		$days = $this->settings->get( 'keep_days' );

		return $days > 0 ? (string) wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '';
	}

	/**
	 * Every file of an attachment: the main file, all sizes and the original.
	 *
	 * @param int $id Attachment ID.
	 * @return string[] Paths relative to the uploads folder.
	 */
	public static function files( int $id ): array {
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $file ) {
			return array();
		}

		$dir   = '.' === dirname( $file ) ? '' : trailingslashit( dirname( $file ) );
		$files = array( $file );
		$meta  = wp_get_attachment_metadata( $id );

		if ( is_array( $meta ) ) {
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $dir . $size['file'];
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$files[] = $dir . $meta['original_image'];
			}
		}

		$backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		if ( is_array( $backup ) ) {
			foreach ( $backup as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $dir . $size['file'];
				}
			}
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Disk space used by an attachment's files.
	 *
	 * @param int $id Attachment ID.
	 * @return int Bytes.
	 */
	public static function bytes( int $id ): int {
		$base  = trailingslashit( wp_get_upload_dir()['basedir'] );
		$bytes = 0;

		foreach ( self::files( $id ) as $file ) {
			if ( is_file( $base . $file ) ) {
				$bytes += (int) filesize( $base . $file );
			}
		}

		return $bytes;
	}

	/**
	 * Whether an image is used right now (quick re-check before deleting).
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_used_now( int $id ): bool {
		global $wpdb;

		if ( in_array( $id, array_map( 'intval', array( get_option( 'site_icon' ), get_option( 'site_logo' ), get_theme_mod( 'custom_logo' ) ) ), true ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live re-check.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT 1", (string) $id ) ) ) {
			return true;
		}

		foreach ( self::stems( $id ) as $stem ) {
			$name = basename( $stem );
			if ( '' === $name ) {
				continue;
			}

			$like = '%' . $wpdb->esc_like( $name ) . '%';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live re-check.
			$hits = $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT(post_content, ' ', post_excerpt) FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'attachment') AND post_status <> 'auto-draft' AND (post_content LIKE %s OR post_excerpt LIKE %s) LIMIT 50", $like, $like ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live re-check.
			$hits = array_merge( $hits, $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes') LIMIT 50", $like ) ) );

			$used = array(
				'files' => array(),
				'ids'   => array(),
			);
			foreach ( $hits as $hit ) {
				$this->find_references( (string) $hit, '', $used );
			}

			if ( isset( $used['files'][ $stem ] ) ) {
				return true;
			}
		}

		// Block markup and galleries reference images by ID.
		$patterns = array( 'wp-image-' . $id . '"', 'wp-image-' . $id . ' ', '"id":' . $id . ',', '"id":' . $id . '}' );
		foreach ( $patterns as $pattern ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live re-check.
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'attachment') AND post_status <> 'auto-draft' AND post_content LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $pattern ) . '%' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Forgets images that were deleted (or restored) from the stored result.
	 *
	 * @param int[] $removed Attachment IDs no longer in the list.
	 * @return void
	 */
	public function forget( array $removed ): void {
		$state = $this->state();

		if ( ! isset( $state['unused'] ) ) {
			return;
		}

		$state['unused'] = array_values( array_diff( array_map( 'intval', (array) $state['unused'] ), array_map( 'intval', $removed ) ) );
		$bytes           = 0;
		foreach ( $state['unused'] as $id ) {
			$bytes += self::bytes( (int) $id );
		}
		$state['bytes'] = $bytes;

		update_option( self::OPTION, $state, false );
	}
}
