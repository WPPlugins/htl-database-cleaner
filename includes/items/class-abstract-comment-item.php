<?php
/**
 * Base class for items stored in the comments table.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Comments are always deleted through wp_delete_comment(), so their meta is
 * removed, comment counts are updated and the usual hooks fire.
 */
abstract class Abstract_Comment_Item extends Abstract_Item {

	/**
	 * Rows fetched per batch (each row is deleted through the API).
	 */
	const BATCH = 100;

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'comments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_age(): bool {
		return true;
	}

	/**
	 * Which comments this item matches: a column ("comment_approved" or
	 * "comment_type") and one or two values it may have.
	 *
	 * @return array{column:string, values:array<int, string>}
	 */
	abstract protected function filter(): array;

	/**
	 * Values for the shared WHERE clause, in placeholder order.
	 *
	 * The WHERE clause is the same literal SQL for every comment item; only
	 * these values change, and they always go through $wpdb->prepare().
	 *
	 * @return array<int, string>
	 */
	private function where_args(): array {
		$filter = $this->filter();
		$values = array_values( array_map( 'strval', (array) $filter['values'] ) );
		$cutoff = $this->cutoff();

		return array(
			in_array( $filter['column'], array( 'comment_approved', 'comment_type' ), true ) ? $filter['column'] : 'comment_approved',
			$values[0],
			isset( $values[1] ) ? $values[1] : $values[0],
			'' !== $cutoff ? $cutoff : '9999-12-31 23:59:59',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return int
	 */
	public function count(): int {
		global $wpdb;

		list( $column, $first, $second, $cutoff ) = $this->where_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts must be live.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} c WHERE c.%i IN (%s, %s) AND c.comment_date < %s", $column, $first, $second, $cutoff ) );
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

		list( $column, $first, $second, $cutoff ) = $this->where_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch lookup.
		return self::ints( $wpdb->get_col( $wpdb->prepare( "SELECT c.comment_ID FROM {$wpdb->comments} c WHERE c.%i IN (%s, %s) AND c.comment_date < %s AND c.comment_ID > %d ORDER BY c.comment_ID ASC LIMIT %d", $column, $first, $second, $cutoff, $after, $limit ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		list( $column, $first, $second, $cutoff ) = $this->where_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preview lookup.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.comment_ID, c.comment_author, c.comment_content, c.comment_date, c.comment_type FROM {$wpdb->comments} c WHERE c.%i IN (%s, %s) AND c.comment_date < %s ORDER BY c.comment_date DESC, c.comment_ID DESC LIMIT %d", $column, $first, $second, $cutoff, $limit ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$author = '' !== trim( (string) $row->comment_author ) ? (string) $row->comment_author : __( 'Anonymous', 'htl-database-cleaner' );
			$out[]  = array(
				'label'  => wp_html_excerpt( wp_strip_all_tags( (string) $row->comment_content ), 90, '…' ),
				/* translators: 1: Comment author, 2: Comment ID. */
				'detail' => sprintf( __( 'By %1$s · ID %2$d', 'htl-database-cleaner' ), $author, (int) $row->comment_ID ),
				'date'   => (string) $row->comment_date,
			);
		}

		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Primary key.
	 * @return bool
	 */
	protected function delete_one( int $id ): bool {
		$snapshot = Snapshot::comment( $id );
		$kept     = $this->keep( $snapshot['rows'] );

		if ( null === $kept ) {
			return false;
		}

		if ( ! wp_delete_comment( $id, true ) ) {
			$this->forget( $kept );
			return false;
		}

		// Replies WordPress moved up one level, so undo can move them back.
		$this->keep( Snapshot::relinks( 'comment_parent', $snapshot['children'] ) );

		return true;
	}
}
