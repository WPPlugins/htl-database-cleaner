<?php
/**
 * Deletes unused images.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes images the scan found unused — after checking each one again —
 * through wp_delete_attachment(), with a restore point that holds both the
 * database rows and copies of every file (all sizes and the original).
 */
final class Media_Cleaner {

	/**
	 * Scanner.
	 *
	 * @var Media_Scan
	 */
	private $scan;

	/**
	 * Restore points.
	 *
	 * @var Restore_Points
	 */
	private $restore;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Media_Scan     $scan     Scanner.
	 * @param Restore_Points $restore  Restore points.
	 * @param Logger         $logger   Logger.
	 * @param Settings       $settings Settings.
	 */
	public function __construct( Media_Scan $scan, Restore_Points $restore, Logger $logger, Settings $settings ) {
		$this->scan     = $scan;
		$this->restore  = $restore;
		$this->logger   = $logger;
		$this->settings = $settings;
	}

	/**
	 * Keeps only IDs that the last scan listed as unused.
	 *
	 * @param mixed $ids Raw IDs.
	 * @return int[]
	 */
	public function filter_ids( $ids ): array {
		$state  = $this->scan->state();
		$unused = isset( $state['unused'] ) ? array_map( 'intval', (array) $state['unused'] ) : array();
		$ids    = is_array( $ids ) ? array_map( 'intval', array_filter( $ids, 'is_scalar' ) ) : array();

		return array_values( array_intersect( $unused, array_unique( $ids ) ) );
	}

	/**
	 * Deletes the selected images.
	 *
	 * @param mixed $ids Raw IDs.
	 * @return array<string, mixed> Result.
	 */
	public function delete( $ids ): array {
		global $wpdb;

		$ids    = $this->filter_ids( $ids );
		$start  = microtime( true );
		$result = array(
			'type'     => 'media',
			'trigger'  => 'manual',
			'time'     => time(),
			'status'   => 'nothing',
			'duration' => 0.0,
			'deleted'  => 0,
			'bytes'    => 0,
			'items'    => array(),
		);

		if ( empty( $ids ) ) {
			return $result;
		}

		if ( ! Lock::acquire() ) {
			$result['status'] = 'busy';
			return $result;
		}

		$point = $this->restore->begin();

		if ( $this->restore->enabled() && '' === $point ) {
			Lock::release();
			$result['status']  = 'failed';
			$result['items'][] = $this->row( 'failed', 0, 0, 0, count( $ids ), $this->restore->error() . ' ' . __( 'Nothing was deleted.', 'htl-database-cleaner' ) );
			$this->logger->add( $result );

			return $result;
		}

		$deadline   = $start + Cleaner::time_budget();
		$suppressed = $wpdb->suppress_errors( true );
		$deleted    = array();
		$used_now   = 0;
		$failed     = 0;
		$error      = '';
		$done       = 0;

		try {
			foreach ( $ids as $id ) {
				if ( microtime( true ) >= $deadline ) {
					break;
				}

				++$done;

				if ( 'attachment' !== get_post_type( $id ) ) {
					$deleted[] = $id; // Already gone: drop it from the list.
					continue;
				}

				if ( $this->scan->is_used_now( $id ) ) {
					++$used_now;
					continue;
				}

				$bytes = Media_Scan::bytes( $id );
				$kept  = $this->keep( $id );

				if ( null === $kept ) {
					$error = $this->restore->error();
					break;
				}

				if ( wp_delete_attachment( $id, true ) ) {
					$deleted[]          = $id;
					$result['deleted'] += 1;
					$result['bytes']   += $bytes;
				} else {
					$this->restore->discard( $kept );
					++$failed;
				}
			}
		} finally {
			$wpdb->suppress_errors( $suppressed );
			Lock::release();
		}

		$left = count( $ids ) - $done;

		if ( '' !== $error ) {
			$status = $result['deleted'] > 0 ? 'partial' : 'failed';
			/* translators: 1: Number of images, 2: Error message. */
			$message = sprintf( __( 'Removed %1$s images, then stopped: %2$s', 'htl-database-cleaner' ), number_format_i18n( $result['deleted'] ), $error );
		} else {
			$parts = array(
				sprintf(
					/* translators: 1: Number of images, 2: Size. */
					_n( 'Removed %1$s image (%2$s).', 'Removed %1$s images (%2$s).', $result['deleted'], 'htl-database-cleaner' ),
					number_format_i18n( $result['deleted'] ),
					size_format( $result['bytes'], 1 ) ? size_format( $result['bytes'], 1 ) : '0 B'
				),
			);

			if ( $used_now > 0 ) {
				/* translators: %s: Number of images. */
				$parts[] = sprintf( _n( '%s image was kept because it is used now.', '%s images were kept because they are used now.', $used_now, 'htl-database-cleaner' ), number_format_i18n( $used_now ) );
			}
			if ( $failed > 0 ) {
				/* translators: %s: Number of images. */
				$parts[] = sprintf( _n( '%s image could not be removed by WordPress.', '%s images could not be removed by WordPress.', $failed, 'htl-database-cleaner' ), number_format_i18n( $failed ) );
			}
			if ( $left > 0 ) {
				/* translators: %s: Number of images. */
				$parts[] = sprintf( _n( '%s image is still waiting — the time limit for one run was reached. Select it again to continue.', '%s images are still waiting — the time limit for one run was reached. Select them again to continue.', $left, 'htl-database-cleaner' ), number_format_i18n( $left ) );
			}

			$status  = ( $failed > 0 || $left > 0 ) ? ( $result['deleted'] > 0 ? 'partial' : 'failed' ) : 'done';
			$message = implode( ' ', $parts );
		}

		$result['items'][]  = $this->row( $status, $result['deleted'], $failed, $used_now, $left, $message );
		$result['status']   = Cleaner::overall( $result['items'] );
		$result['duration'] = round( microtime( true ) - $start, 2 );

		if ( '' !== $point ) {
			$result['restore'] = $this->restore->finish( $result );
		}
		$this->restore->prune();

		$this->scan->forget( $deleted );

		if ( $result['deleted'] > 0 && 1 === $this->settings->get( 'clear_cache' ) && Cache_Bridge::is_available() ) {
			$result['cache'] = Cache_Bridge::clear();
		}

		$this->logger->add( $result );

		return $result;
	}

	/**
	 * Copies an image's rows and files into the restore point.
	 *
	 * @param int $id Attachment ID.
	 * @return int[]|null Stored row IDs, or null on failure.
	 */
	private function keep( int $id ): ?array {
		global $wpdb;

		$snapshot = Snapshot::post( $id );
		$rows     = $snapshot['rows'];

		// wp_delete_attachment() also removes the image as featured image everywhere.
		$thumbs = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s", (string) $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete.
		$rows   = array_merge( $rows, Snapshot::meta( 'postmeta', $wpdb->postmeta, 'meta_id', $thumbs ) );

		$ids = $this->restore->store( $rows );
		if ( null === $ids ) {
			return null;
		}

		foreach ( Media_Scan::files( $id ) as $file ) {
			$file_ids = $this->restore->store_file( $file );

			if ( null === $file_ids ) {
				$this->restore->discard( $ids );
				return null;
			}

			$ids = array_merge( $ids, $file_ids );
		}

		return $ids;
	}

	/**
	 * Result row.
	 *
	 * @param string $status    Status.
	 * @param int    $deleted   Deleted.
	 * @param int    $failed    Failed.
	 * @param int    $kept      Kept because used.
	 * @param int    $remaining Not processed.
	 * @param string $message   Message.
	 * @return array<string, mixed>
	 */
	private function row( string $status, int $deleted, int $failed, int $kept, int $remaining, string $message ): array {
		return array(
			'id'        => 'unused_images',
			'label'     => __( 'Unused images', 'htl-database-cleaner' ),
			'before'    => $deleted + $failed + $kept + $remaining,
			'deleted'   => $deleted,
			'failed'    => $failed,
			'remaining' => $remaining,
			'status'    => $status,
			'message'   => trim( $message ),
		);
	}
}
