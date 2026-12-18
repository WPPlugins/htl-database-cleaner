<?php
/**
 * Cleaner.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

use HTL_DB_Cleaner\Items\Abstract_Item;
use HTL_DB_Cleaner\Items\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Runs a cleanup for the selected items and reports exactly what happened.
 *
 * Every item is counted before and after it runs. The status shown to the
 * user is based on that recount, so "done" means nothing matching is left —
 * never just that a query ran.
 */
final class Cleaner {

	/**
	 * Registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Scanner.
	 *
	 * @var Scanner
	 */
	private $scanner;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Settings.
	 *
	 * @var Settings|null
	 */
	private $settings;

	/**
	 * Restore points.
	 *
	 * @var Restore_Points|null
	 */
	private $restore;

	/**
	 * Constructor.
	 *
	 * @param Registry            $registry Registry.
	 * @param Scanner             $scanner  Scanner.
	 * @param Logger              $logger   Logger.
	 * @param Settings|null       $settings Settings (for the cache option).
	 * @param Restore_Points|null $restore  Restore points (undo).
	 */
	public function __construct( Registry $registry, Scanner $scanner, Logger $logger, ?Settings $settings = null, ?Restore_Points $restore = null ) {
		$this->registry = $registry;
		$this->scanner  = $scanner;
		$this->logger   = $logger;
		$this->settings = $settings;
		$this->restore  = $restore;
	}

	/**
	 * Seconds one request may spend cleaning.
	 *
	 * @return int
	 */
	public static function time_budget(): int {
		$budget = 20;
		$limit  = (int) ini_get( 'max_execution_time' );

		if ( $limit > 0 ) {
			$budget = min( $budget, max( 5, $limit - 10 ) );
		}

		/**
		 * Filters how many seconds one cleanup request may run.
		 *
		 * @param int $budget Seconds.
		 */
		return max( 1, (int) apply_filters( 'htldbc_time_budget', $budget ) );
	}

	/**
	 * Runs the cleanup.
	 *
	 * @param string[] $ids     Item IDs (unknown IDs are ignored).
	 * @param string   $trigger "manual" or "schedule".
	 * @return array<string, mixed> Result.
	 */
	public function run( array $ids, string $trigger = 'manual' ): array {
		global $wpdb;

		$ids    = $this->registry->filter_ids( $ids );
		$start  = microtime( true );
		$result = array(
			'type'     => 'cleanup',
			'trigger'  => 'schedule' === $trigger ? 'schedule' : 'manual',
			'time'     => time(),
			'status'   => 'nothing',
			'duration' => 0.0,
			'deleted'  => 0,
			'items'    => array(),
		);

		if ( empty( $ids ) ) {
			return $result;
		}

		if ( ! Lock::acquire() ) {
			$result['status'] = 'busy';
			return $result;
		}

		$point = null !== $this->restore ? $this->restore->begin() : '';

		// Never delete without the restore point the user expects.
		if ( null !== $this->restore && $this->restore->enabled() && '' === $point ) {
			Lock::release();

			$result['status']   = 'failed';
			$result['items'][]  = array(
				'id'        => 'restore_point',
				'label'     => __( 'Restore point', 'htl-database-cleaner' ),
				'before'    => 0,
				'deleted'   => 0,
				'failed'    => 0,
				'remaining' => 0,
				'status'    => 'failed',
				/* translators: %s: Error message. */
				'message'   => sprintf( __( '%s Nothing was deleted. To clean without restore points, set “Keep restore points” to 0 in Settings.', 'htl-database-cleaner' ), $this->restore->error() ),
			);
			$result['duration'] = round( microtime( true ) - $start, 2 );
			$this->logger->add( $result );

			return $result;
		}

		$deadline   = $start + self::time_budget();
		$suppressed = $wpdb->suppress_errors( true );

		try {
			foreach ( $ids as $id ) {
				$item = $this->registry->get( $id );
				if ( null === $item ) {
					continue;
				}

				if ( '' !== $point && '' !== $this->restore->error() ) {
					$result['items'][] = array(
						'id'        => $id,
						'label'     => $item->label(),
						'before'    => 0,
						'deleted'   => 0,
						'failed'    => 0,
						'remaining' => $item->count(),
						'status'    => 'skipped',
						'message'   => __( 'Not started, because the restore point could not be saved.', 'htl-database-cleaner' ),
					);
					continue;
				}

				$row = array(
					'id'        => $id,
					'label'     => $item->label(),
					'before'    => 0,
					'deleted'   => 0,
					'failed'    => 0,
					'remaining' => 0,
					'status'    => 'skipped',
					'message'   => '',
				);

				if ( microtime( true ) >= $deadline ) {
					$row['message']    = __( 'Not started: the time limit for one run was reached. Click “Continue” to finish.', 'htl-database-cleaner' );
					$row['remaining']  = $item->count();
					$result['items'][] = $row;
					continue;
				}

				$wpdb->flush();
				$row['before'] = $item->count();

				if ( 0 === $row['before'] && '' === $wpdb->last_error ) {
					$row['status']     = 'done';
					$row['message']    = __( 'Nothing to remove.', 'htl-database-cleaner' );
					$result['items'][] = $row;
					continue;
				}

				if ( $item instanceof Abstract_Item ) {
					$item->set_restore( '' !== $point ? $this->restore : null );
				}

				try {
					$outcome = $item->clean( $deadline );
				} catch ( \Throwable $e ) {
					$outcome = array(
						'deleted'   => 0,
						'failed'    => 0,
						'error'     => $e->getMessage(),
						'timed_out' => false,
					);
				}

				if ( $item instanceof Abstract_Item ) {
					$item->set_restore( null );
				}

				$wpdb->flush();
				$row['deleted']   = (int) $outcome['deleted'];
				$row['failed']    = (int) $outcome['failed'];
				$row['remaining'] = $item->count();

				list( $row['status'], $row['message'] ) = $this->describe( $row, (string) $outcome['error'], (bool) $outcome['timed_out'] );

				$result['deleted'] += $row['deleted'];
				$result['items'][]  = $row;
			}
		} finally {
			$wpdb->suppress_errors( $suppressed );
			Lock::release();
		}

		$result['status']   = self::overall( $result['items'] );
		$result['duration'] = round( microtime( true ) - $start, 2 );

		if ( '' !== $point ) {
			$result['restore'] = $this->restore->finish( $result );
		}

		if ( null !== $this->restore ) {
			$this->restore->prune();
		}

		// Visitors should not keep seeing cached pages built from removed data.
		if ( $result['deleted'] > 0 && null !== $this->settings && 1 === $this->settings->get( 'clear_cache' ) && Cache_Bridge::is_available() ) {
			$result['cache'] = Cache_Bridge::clear();
		}

		$this->scanner->scan();
		$this->logger->add( $result );

		/**
		 * Fires after a cleanup run.
		 *
		 * @param array<string, mixed> $result Result.
		 */
		do_action( 'htldbc_cleanup_done', $result );

		return $result;
	}

	/**
	 * Status and message for one item, based on the recount.
	 *
	 * @param array<string, mixed> $row       Item row.
	 * @param string               $error     Database error, if any.
	 * @param bool                 $timed_out Whether the time limit was hit.
	 * @return array{0:string, 1:string}
	 */
	private function describe( array $row, string $error, bool $timed_out ): array {
		$deleted   = (int) $row['deleted'];
		$remaining = (int) $row['remaining'];

		if ( '' !== $error ) {
			return array(
				$deleted > 0 ? 'partial' : 'failed',
				/* translators: 1: Number removed, 2: Database error message. */
				sprintf( __( 'Removed %1$s, then the database reported an error: %2$s', 'htl-database-cleaner' ), number_format_i18n( $deleted ), $error ),
			);
		}

		if ( 0 === $remaining ) {
			return array(
				'done',
				/* translators: %s: Number of rows removed. */
				sprintf( _n( 'Removed %s row.', 'Removed %s rows.', $deleted, 'htl-database-cleaner' ), number_format_i18n( $deleted ) ),
			);
		}

		if ( $timed_out ) {
			return array(
				'partial',
				/* translators: 1: Number removed, 2: Number remaining. */
				sprintf( __( 'Removed %1$s. %2$s remaining — the time limit for one run was reached. Click “Continue” to finish.', 'htl-database-cleaner' ), number_format_i18n( $deleted ), number_format_i18n( $remaining ) ),
			);
		}

		if ( (int) $row['failed'] > 0 ) {
			return array(
				$deleted > 0 ? 'partial' : 'failed',
				/* translators: 1: Number removed, 2: Number that could not be removed. */
				sprintf( __( 'Removed %1$s. %2$s could not be removed by WordPress (another plugin may be protecting them).', 'htl-database-cleaner' ), number_format_i18n( $deleted ), number_format_i18n( (int) $row['failed'] ) ),
			);
		}

		return array(
			'partial',
			/* translators: 1: Number removed, 2: Number remaining. */
			sprintf( __( 'Removed %1$s. %2$s new matching rows appeared while cleaning.', 'htl-database-cleaner' ), number_format_i18n( $deleted ), number_format_i18n( $remaining ) ),
		);
	}

	/**
	 * Overall status from item statuses.
	 *
	 * @param array<int, array<string, mixed>> $items Item rows.
	 * @return string success, partial or failed.
	 */
	public static function overall( array $items ): string {
		$statuses = wp_list_pluck( $items, 'status' );

		if ( empty( $statuses ) ) {
			return 'nothing';
		}

		if ( count( array_unique( $statuses ) ) === 1 && 'done' === $statuses[0] ) {
			return 'success';
		}

		if ( in_array( 'failed', $statuses, true ) && ! array_intersect( $statuses, array( 'done', 'partial' ) ) ) {
			return 'failed';
		}

		return 'partial';
	}
}
