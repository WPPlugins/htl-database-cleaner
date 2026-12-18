<?php
/**
 * Base class for orphaned metadata.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Metadata rows whose post, comment or user no longer exists.
 *
 * The delete query repeats the "owner is missing" check, so a row is only
 * removed if it is still an orphan at the moment of deletion.
 */
abstract class Abstract_Orphan_Meta extends Abstract_Item {

	/**
	 * Rows per batch (deleted with one query).
	 */
	const BATCH = 500;

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'orphans';
	}

	/**
	 * Table and column names.
	 *
	 * @return array{tbl:string, meta:string, id:string, object:string, parent:string, parent_id:string, cache:string}
	 */
	abstract protected function tables(): array;

	/**
	 * {@inheritDoc}
	 *
	 * @return int
	 */
	public function count(): int {
		global $wpdb;

		$t = $this->tables();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts must be live.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i m LEFT JOIN %i o ON o.%i = m.%i WHERE o.%i IS NULL', $t['meta'], $t['parent'], $t['parent_id'], $t['object'], $t['parent_id'] ) );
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

		$t = $this->tables();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch lookup.
		return self::ints( $wpdb->get_col( $wpdb->prepare( 'SELECT m.%i FROM %i m LEFT JOIN %i o ON o.%i = m.%i WHERE o.%i IS NULL AND m.%i > %d ORDER BY m.%i ASC LIMIT %d', $t['id'], $t['meta'], $t['parent'], $t['parent_id'], $t['object'], $t['parent_id'], $t['id'], $after, $t['id'], $limit ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int[] $ids      Primary keys.
	 * @param float $deadline Stop time (microtime).
	 * @return array
	 */
	protected function delete_batch( array $ids, float $deadline ): array {
		global $wpdb;

		unset( $deadline );

		$t   = $this->tables();
		$ids = self::ints( $ids );

		if ( empty( $ids ) ) {
			return array( 0, 0 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per ID.
		$objects = self::ints( $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $t['object'], $t['meta'], $t['id'] ), $ids ) ) ) );

		// Copy the rows that are still orphans, then delete exactly those rows.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per ID.
		$orphans = self::ints( $wpdb->get_col( $wpdb->prepare( 'SELECT m.%i FROM %i m LEFT JOIN %i o ON o.%i = m.%i WHERE o.%i IS NULL AND m.%i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $t['id'], $t['meta'], $t['parent'], $t['parent_id'], $t['object'], $t['parent_id'], $t['id'] ), $ids ) ) ) );
		$kept    = $this->keep( Snapshot::meta( $t['tbl'], $t['meta'], $t['id'], $orphans ) );

		if ( null === $kept || empty( $orphans ) ) {
			return array( 0, 0 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per ID.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE m FROM %i m LEFT JOIN %i o ON o.%i = m.%i WHERE o.%i IS NULL AND m.%i IN (' . implode( ',', array_fill( 0, count( $orphans ), '%d' ) ) . ')', array_merge( array( $t['meta'], $t['parent'], $t['parent_id'], $t['object'], $t['parent_id'], $t['id'] ), $orphans ) ) );

		if ( false === $deleted ) {
			$this->forget( $kept );
			$this->last_error = '' !== $wpdb->last_error ? $wpdb->last_error : __( 'The database did not accept the delete query.', 'htl-database-cleaner' );
			return array( 0, 0 );
		}

		foreach ( $objects as $object_id ) {
			wp_cache_delete( $object_id, $t['cache'] );
		}

		return array( (int) $deleted, max( 0, count( $ids ) - (int) $deleted ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		$t = $this->tables();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preview lookup.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT m.%i AS row_id, m.%i AS object_id, m.meta_key, LEFT(m.meta_value, 200) AS meta_value FROM %i m LEFT JOIN %i o ON o.%i = m.%i WHERE o.%i IS NULL ORDER BY m.%i DESC LIMIT %d', $t['id'], $t['object'], $t['meta'], $t['parent'], $t['parent_id'], $t['object'], $t['parent_id'], $t['id'], $limit ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$value = wp_html_excerpt( (string) $row->meta_value, 60, '…' );
			$out[] = array(
				'label'  => (string) $row->meta_key,
				'detail' => $this->detail( (int) $row->object_id, $value ),
				'date'   => '',
			);
		}

		return $out;
	}

	/**
	 * Detail line for a preview row.
	 *
	 * @param int    $object_id Missing owner ID.
	 * @param string $value     Shortened value.
	 * @return string
	 */
	abstract protected function detail( int $object_id, string $value ): string;
}
