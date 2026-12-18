<?php
/**
 * Base class for items stored in the posts table.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Posts are always deleted through wp_delete_post() (or the revision API),
 * so WordPress also removes their meta, term relationships and comments and
 * fires the usual hooks other plugins rely on.
 */
abstract class Abstract_Post_Item extends Abstract_Item {

	/**
	 * Rows fetched per batch (each row is deleted through the API).
	 */
	const BATCH = 100;

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'posts';
	}

	/**
	 * Which posts this item matches.
	 *
	 * Keys: "column" is post_type or post_status; "value" is the value it must
	 * have; "exclude_type" is a post type to leave out ('' for none);
	 * "skip_trashed_parents" leaves out posts whose parent is in the Trash.
	 *
	 * @return array{column:string, value:string, exclude_type:string, skip_trashed_parents:bool}
	 */
	abstract protected function filter(): array;

	/**
	 * Date column used by the "keep the last N days" setting.
	 *
	 * @return string
	 */
	protected function date_column(): string {
		return 'post_date';
	}

	/**
	 * Values for the shared WHERE clause, in placeholder order.
	 *
	 * The WHERE clause is the same literal SQL for every post item; only these
	 * values change, and they are always passed through $wpdb->prepare().
	 *
	 * @return array<int, string|int>
	 */
	private function where_args(): array {
		$filter = $this->filter();
		$cutoff = $this->cutoff();

		return array(
			in_array( $filter['column'], array( 'post_type', 'post_status' ), true ) ? $filter['column'] : 'post_type',
			(string) $filter['value'],
			(string) $filter['exclude_type'],
			in_array( $this->date_column(), array( 'post_date', 'post_modified' ), true ) ? $this->date_column() : 'post_date',
			'' !== $cutoff ? $cutoff : '9999-12-31 23:59:59',
			empty( $filter['skip_trashed_parents'] ) ? 0 : 1,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return int
	 */
	public function count(): int {
		global $wpdb;

		list( $column, $value, $exclude, $date, $cutoff, $skip ) = $this->where_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts must be live.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.%i = %s AND p.post_type <> %s AND p.%i < %s AND ( %d = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} tp WHERE tp.ID = p.post_parent AND tp.post_status = 'trash' ) )",
				$column,
				$value,
				$exclude,
				$date,
				$cutoff,
				$skip
			)
		);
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

		list( $column, $value, $exclude, $date, $cutoff, $skip ) = $this->where_args();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch lookup.
		$ids = self::ints(
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p WHERE p.%i = %s AND p.post_type <> %s AND p.%i < %s AND ( %d = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} tp WHERE tp.ID = p.post_parent AND tp.post_status = 'trash' ) ) AND p.ID > %d ORDER BY p.ID ASC LIMIT %d",
					$column,
					$value,
					$exclude,
					$date,
					$cutoff,
					$skip,
					$after,
					$limit
				)
			)
		);
		// phpcs:enable

		return $ids;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		list( $column, $value, $exclude, $date, $cutoff, $skip ) = $this->where_args();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preview lookup.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type, p.post_parent, p.%i AS row_date FROM {$wpdb->posts} p WHERE p.%i = %s AND p.post_type <> %s AND p.%i < %s AND ( %d = 0 OR NOT EXISTS ( SELECT 1 FROM {$wpdb->posts} tp WHERE tp.ID = p.post_parent AND tp.post_status = 'trash' ) ) ORDER BY p.%i DESC, p.ID DESC LIMIT %d",
				$date,
				$column,
				$value,
				$exclude,
				$date,
				$cutoff,
				$skip,
				$date,
				$limit
			)
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = $this->preview_row( $row );
		}

		return $out;
	}

	/**
	 * Turns a database row into a preview row.
	 *
	 * @param object $row Row with ID, post_title, post_type, post_parent, row_date.
	 * @return array{label:string, detail:string, date:string}
	 */
	protected function preview_row( $row ): array {
		$title = '' !== trim( (string) $row->post_title ) ? (string) $row->post_title : __( '(no title)', 'htl-database-cleaner' );

		return array(
			'label'  => $title,
			/* translators: 1: Post type name, 2: Post ID. */
			'detail' => sprintf( __( '%1$s · ID %2$d', 'htl-database-cleaner' ), self::type_label( (string) $row->post_type ), (int) $row->ID ),
			'date'   => (string) $row->row_date,
		);
	}

	/**
	 * Human name of a post type, falling back to its key.
	 *
	 * @param string $type Post type key.
	 * @return string
	 */
	protected static function type_label( string $type ): string {
		$object = get_post_type_object( $type );

		return $object && isset( $object->labels->singular_name ) ? (string) $object->labels->singular_name : $type;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Primary key.
	 * @return bool
	 */
	protected function delete_one( int $id ): bool {
		$snapshot = Snapshot::post( $id );
		$kept     = $this->keep( $snapshot['rows'] );

		if ( null === $kept ) {
			return false;
		}

		if ( ! $this->delete_post( $id ) ) {
			$this->forget( $kept );
			return false;
		}

		// Child pages WordPress moved to another parent, so undo can move them back.
		$this->keep( Snapshot::relinks( 'post_parent', $snapshot['children'] ) );

		return true;
	}

	/**
	 * Deletes the post through WordPress.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	protected function delete_post( int $id ): bool {
		return wp_delete_post( $id, true ) instanceof \WP_Post;
	}
}
