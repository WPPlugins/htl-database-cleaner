<?php
/**
 * Snapshots of rows before they are deleted.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Reads every row WordPress will remove together with a post or comment,
 * so the restore point holds a complete copy.
 *
 * Deleting a post through WordPress also removes its meta, its term links,
 * its comments (and their meta), its revisions and the menu items that
 * point to it, and moves its child pages to its parent. All of that is
 * captured here. Data that other plugins remove through their own hooks is
 * outside WordPress core and is not captured.
 */
final class Snapshot {

	/**
	 * Rows of one table by a column, as arrays.
	 *
	 * @param string $table  Table.
	 * @param string $column Column.
	 * @param int[]  $ids    Values.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( string $table, string $column, array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $table, $column ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete; one placeholder per value.
	}

	/**
	 * Tags rows with their logical table.
	 *
	 * @param string                           $tbl  Logical table.
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<int, array{0:string, 1:array<string, mixed>}>
	 */
	private static function tag( string $tbl, array $rows ): array {
		return array_map(
			static function ( $row ) use ( $tbl ) {
				return array( $tbl, $row );
			},
			$rows
		);
	}

	/**
	 * Everything removed when a post is deleted through WordPress.
	 *
	 * @param int $post_id Post ID.
	 * @return array{rows:array<int, array{0:string, 1:array<string, mixed>}>, children:array<int, array{id:int, parent:int}>}
	 */
	public static function post( int $post_id ): array {
		global $wpdb;

		// The post, its revisions, and menu items that link to it.
		$ids = array_merge(
			array( $post_id ),
			array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision'", $post_id ) ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete.
			array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->postmeta} pt ON pt.post_id = pm.post_id AND pt.meta_key = '_menu_item_type' AND pt.meta_value = 'post_type' WHERE pm.meta_key = '_menu_item_object_id' AND pm.meta_value = %s", (string) $post_id ) ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete.
		);

		$comment_ids = array_map( 'intval', wp_list_pluck( self::rows( $wpdb->comments, 'comment_post_ID', $ids ), 'comment_ID' ) );

		$rows = array_merge(
			self::tag( 'posts', self::rows( $wpdb->posts, 'ID', $ids ) ),
			self::tag( 'postmeta', self::rows( $wpdb->postmeta, 'post_id', $ids ) ),
			self::tag( 'term_relationships', self::rows( $wpdb->term_relationships, 'object_id', $ids ) ),
			self::tag( 'comments', self::rows( $wpdb->comments, 'comment_ID', $comment_ids ) ),
			self::tag( 'commentmeta', self::rows( $wpdb->commentmeta, 'comment_id', $comment_ids ) )
		);

		// Children that WordPress will move to another parent.
		$children = array();
		foreach ( self::rows( $wpdb->posts, 'post_parent', $ids ) as $child ) {
			if ( ! in_array( (int) $child['ID'], $ids, true ) && 'revision' !== $child['post_type'] ) {
				$children[] = array(
					'id'     => (int) $child['ID'],
					'parent' => (int) $child['post_parent'],
				);
			}
		}

		return array(
			'rows'     => $rows,
			'children' => $children,
		);
	}

	/**
	 * Everything removed when a comment is deleted through WordPress.
	 *
	 * @param int $comment_id Comment ID.
	 * @return array{rows:array<int, array{0:string, 1:array<string, mixed>}>, children:array<int, array{id:int, parent:int}>}
	 */
	public static function comment( int $comment_id ): array {
		global $wpdb;

		$children = array();
		foreach ( self::rows( $wpdb->comments, 'comment_parent', array( $comment_id ) ) as $child ) {
			$children[] = array(
				'id'     => (int) $child['comment_ID'],
				'parent' => (int) $child['comment_parent'],
			);
		}

		return array(
			'rows'     => array_merge(
				self::tag( 'comments', self::rows( $wpdb->comments, 'comment_ID', array( $comment_id ) ) ),
				self::tag( 'commentmeta', self::rows( $wpdb->commentmeta, 'comment_id', array( $comment_id ) ) )
			),
			'children' => $children,
		);
	}

	/**
	 * Parent links as they are now, for children captured before a delete.
	 *
	 * @param string                                $tbl      post_parent or comment_parent.
	 * @param array<int, array{id:int, parent:int}> $children Children with their original parent.
	 * @return array<int, array{0:string, 1:array<string, int>}>
	 */
	public static function relinks( string $tbl, array $children ): array {
		global $wpdb;

		$out = array();
		foreach ( $children as $child ) {
			$now = 'post_parent' === $tbl
				? $wpdb->get_var( $wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE ID = %d", $child['id'] ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read right after the delete.
				: $wpdb->get_var( $wpdb->prepare( "SELECT comment_parent FROM {$wpdb->comments} WHERE comment_ID = %d", $child['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read right after the delete.

			if ( null !== $now && (int) $now !== $child['parent'] ) {
				$out[] = array(
					$tbl,
					array(
						'id'     => $child['id'],
						'parent' => $child['parent'],
						'now'    => (int) $now,
					),
				);
			}
		}

		return $out;
	}

	/**
	 * Option rows by name.
	 *
	 * @param string[] $names Option names.
	 * @return array<int, array{0:string, 1:array<string, mixed>}>
	 */
	public static function options( array $names ): array {
		global $wpdb;

		$names = array_values( array_filter( array_map( 'strval', $names ) ) );
		if ( empty( $names ) ) {
			return array();
		}

		return self::tag( 'options', (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->options} WHERE option_name IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ')', $names ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete; one placeholder per value.
	}

	/**
	 * Network option rows by key (multisite).
	 *
	 * @param string[] $keys Meta keys.
	 * @return array<int, array{0:string, 1:array<string, mixed>}>
	 */
	public static function site_options( array $keys ): array {
		global $wpdb;

		$keys = array_values( array_filter( array_map( 'strval', $keys ) ) );
		if ( empty( $keys ) || ! is_multisite() ) {
			return array();
		}

		$args = array_merge( array( get_current_network_id() ), $keys );

		return self::tag( 'sitemeta', (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')', $args ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete; one placeholder per value.
	}

	/**
	 * Metadata rows by meta ID.
	 *
	 * @param string $tbl     Logical table (postmeta, commentmeta, usermeta).
	 * @param string $table   Real table.
	 * @param string $id_col  ID column.
	 * @param int[]  $ids     Meta IDs.
	 * @return array<int, array{0:string, 1:array<string, mixed>}>
	 */
	public static function meta( string $tbl, string $table, string $id_col, array $ids ): array {
		return self::tag( $tbl, self::rows( $table, $id_col, $ids ) );
	}

	/**
	 * One term relationship row.
	 *
	 * @param int $object_id        Object ID.
	 * @param int $term_taxonomy_id Term taxonomy ID.
	 * @return array<int, array{0:string, 1:array<string, mixed>}>
	 */
	public static function term_relationship( int $object_id, int $term_taxonomy_id ): array {
		global $wpdb;

		return self::tag( 'term_relationships', (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d", $object_id, $term_taxonomy_id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot before delete.
	}
}
