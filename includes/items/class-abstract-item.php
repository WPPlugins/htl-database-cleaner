<?php
/**
 * Base class for cleanup items.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Restore_Points;
use HTL_DB_Cleaner\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shared batching logic.
 *
 * Rows are processed in batches, walking forward through the primary key
 * (a cursor), so a row that cannot be deleted is skipped instead of being
 * retried forever. Work stops at the deadline and the caller reports the
 * rest as "remaining" — never as done.
 */
abstract class Abstract_Item implements Item_Interface {

	/**
	 * Rows fetched per batch.
	 */
	const BATCH = 200;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Last database error seen while cleaning.
	 *
	 * @var string
	 */
	protected $last_error = '';

	/**
	 * Restore point to copy rows into before deleting them.
	 *
	 * @var Restore_Points|null
	 */
	protected $restore = null;

	/**
	 * Sets (or clears) the restore point used for the next cleanup.
	 *
	 * @param Restore_Points|null $restore Restore points service.
	 * @return void
	 */
	public function set_restore( ?Restore_Points $restore ): void {
		$this->restore = $restore;
	}

	/**
	 * Copies rows into the restore point before they are deleted.
	 *
	 * @param array<int, array{0:string, 1:array<string, mixed>}> $rows Rows.
	 * @return int[]|null Stored row IDs, or null when the copy failed — then nothing may be deleted.
	 */
	protected function keep( array $rows ): ?array {
		if ( null === $this->restore || empty( $rows ) ) {
			return array();
		}

		$ids = $this->restore->store( $rows );

		if ( null === $ids ) {
			$this->last_error = sprintf(
				/* translators: %s: Error message. */
				__( 'The restore point could not be saved (%s), so cleaning stopped before anything else was deleted.', 'htl-database-cleaner' ),
				$this->restore->error()
			);
		}

		return $ids;
	}

	/**
	 * Removes copied rows again when the delete did not happen.
	 *
	 * @param int[]|null $ids Stored row IDs.
	 * @return void
	 */
	protected function forget( ?array $ids ): void {
		if ( null !== $this->restore && ! empty( $ids ) ) {
			$this->restore->discard( $ids );
		}
	}

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'safe';
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_age(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Local date-time before which rows may be removed, or '' for no limit.
	 *
	 * @return string MySQL datetime in the site's time zone.
	 */
	protected function cutoff(): string {
		$days = $this->uses_age() ? $this->settings->get( 'keep_days' ) : 0;

		if ( $days <= 0 ) {
			return '';
		}

		return wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	}

	/**
	 * Next batch of primary keys after the cursor, ascending.
	 *
	 * @param int $after Cursor (last processed key).
	 * @param int $limit Batch size.
	 * @return int[]
	 */
	abstract protected function next_batch( int $after, int $limit ): array;

	/**
	 * Deletes one row through the WordPress API.
	 *
	 * @param int $id Primary key.
	 * @return bool
	 */
	protected function delete_one( int $id ): bool {
		unset( $id );
		return false;
	}

	/**
	 * Deletes a batch. The default deletes one row at a time.
	 *
	 * @param int[] $ids           Primary keys.
	 * @param float $deadline Stop time.
	 * @return array{0:int, 1:int} Deleted and failed counts.
	 */
	protected function delete_batch( array $ids, float $deadline ): array {
		$deleted = 0;
		$failed  = 0;

		foreach ( $ids as $id ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}

			if ( $this->delete_one( (int) $id ) ) {
				++$deleted;
			} elseif ( '' === $this->last_error ) {
				++$failed;
			}

			if ( '' !== $this->last_error ) {
				break;
			}
		}

		return array( $deleted, $failed );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param float $deadline Stop time (microtime).
	 * @return array
	 */
	public function clean( float $deadline ): array {
		global $wpdb;

		$this->last_error = '';
		$deleted          = 0;
		$failed           = 0;
		$cursor           = 0;

		while ( microtime( true ) < $deadline ) {
			$ids = $this->next_batch( $cursor, static::BATCH );

			if ( '' !== $wpdb->last_error ) {
				$this->last_error = $wpdb->last_error;
				break;
			}

			if ( empty( $ids ) ) {
				break;
			}

			$cursor = max( $ids );

			list( $batch_deleted, $batch_failed ) = $this->delete_batch( $ids, $deadline );

			$deleted += $batch_deleted;
			$failed  += $batch_failed;

			if ( '' !== $this->last_error ) {
				break;
			}
		}

		return array(
			'deleted'   => $deleted,
			'failed'    => $failed,
			'error'     => $this->last_error,
			'timed_out' => microtime( true ) >= $deadline,
		);
	}


	/**
	 * Casts a list of database values to unique positive integers.
	 *
	 * @param array<int, mixed> $values Values.
	 * @return int[]
	 */
	protected static function ints( array $values ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', $values ) ) ) );
	}
}
