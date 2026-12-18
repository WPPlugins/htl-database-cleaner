<?php
/**
 * Orphaned term relationships.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Category and tag links that point to posts which no longer exist.
 *
 * Only taxonomies that are registered and used by post types are checked.
 * Taxonomies of plugins that link terms to users or other objects, and
 * taxonomies of plugins that are not active, are skipped because their
 * object IDs are not post IDs.
 */
final class Orphan_Term_Relationships extends Abstract_Item {

	/**
	 * Objects per batch.
	 */
	const BATCH = 200;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'orphan_term_relationships';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Orphaned term relationships', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Category and tag links that point to posts which no longer exist. Term counts are corrected afterwards.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'orphans';
	}

	/**
	 * Registered taxonomies whose object types are all post types.
	 *
	 * @return string[]
	 */
	private function taxonomies(): array {
		$post_types = get_post_types();
		$names      = array();

		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			$types = (array) $taxonomy->object_type;

			if ( 'link_category' === $taxonomy->name || empty( $types ) ) {
				continue;
			}

			if ( array_diff( $types, $post_types ) ) {
				continue;
			}

			$names[] = (string) $taxonomy->name;
		}

		return $names;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		global $wpdb;

		$taxonomies = $this->taxonomies();
		if ( empty( $taxonomies ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per taxonomy/ID.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ')', $taxonomies ) );
	}

	/**
	 * Batches are made of object IDs (a missing post can have many links).
	 *
	 * @param int $after Cursor.
	 * @param int $limit Batch size.
	 * @return int[]
	 */
	protected function next_batch( int $after, int $limit ): array {
		global $wpdb;

		$taxonomies = $this->taxonomies();
		if ( empty( $taxonomies ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per taxonomy/ID.
		return self::ints( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') AND tr.object_id > %d ORDER BY tr.object_id ASC LIMIT %d', array_merge( $taxonomies, array( $after, $limit ) ) ) ) );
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

		$taxonomies = $this->taxonomies();
		$ids        = self::ints( $ids );

		if ( empty( $ids ) || empty( $taxonomies ) ) {
			return array( 0, 0 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per taxonomy/ID.
		$pairs = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tr.term_taxonomy_id, tt.taxonomy FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') AND tr.object_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( $taxonomies, $ids ) ) );

		$deleted  = 0;
		$failed   = 0;
		$affected = array();

		foreach ( (array) $pairs as $pair ) {
			$kept = $this->keep( Snapshot::term_relationship( (int) $pair->object_id, (int) $pair->term_taxonomy_id ) );
			if ( null === $kept ) {
				break;
			}

			// Re-check at delete time: the post must still be missing.
			$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Targeted delete of one verified row.
				$wpdb->prepare(
					"DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tr.object_id = %d AND tr.term_taxonomy_id = %d",
					(int) $pair->object_id,
					(int) $pair->term_taxonomy_id
				)
			);

			if ( false === $result ) {
				$this->forget( $kept );
				$this->last_error = $wpdb->last_error;
				break;
			}

			if ( $result > 0 ) {
				$deleted                               += (int) $result;
				$affected[ (string) $pair->taxonomy ][] = (int) $pair->term_taxonomy_id;
				wp_cache_delete( (int) $pair->object_id, $pair->taxonomy . '_relationships' );
			} else {
				$this->forget( $kept );
				++$failed;
			}
		}

		foreach ( $affected as $taxonomy => $tt_ids ) {
			wp_update_term_count_now( array_values( array_unique( $tt_ids ) ), $taxonomy );
		}

		return array( $deleted, $failed );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		$taxonomies = $this->taxonomies();
		if ( empty( $taxonomies ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per taxonomy/ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id, tt.taxonomy, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL AND tt.taxonomy IN (" . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ') ORDER BY tr.object_id DESC LIMIT %d', array_merge( $taxonomies, array( $limit ) ) ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$term  = get_term( (int) $row->term_id, (string) $row->taxonomy );
			$name  = $term instanceof \WP_Term ? $term->name : '#' . (int) $row->term_id;
			$tax   = get_taxonomy( (string) $row->taxonomy );
			$out[] = array(
				/* translators: 1: Taxonomy name, 2: Term name. */
				'label'  => sprintf( __( '%1$s “%2$s”', 'htl-database-cleaner' ), $tax ? $tax->labels->singular_name : (string) $row->taxonomy, $name ),
				/* translators: %d: ID of the missing post. */
				'detail' => sprintf( __( 'Linked to post ID %d (missing)', 'htl-database-cleaner' ), (int) $row->object_id ),
				'date'   => '',
			);
		}

		return $out;
	}
}
