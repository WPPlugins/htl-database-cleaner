<?php
/**
 * Post revisions.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Older saved copies of posts and pages (including autosaves).
 */
final class Revisions extends Abstract_Post_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'revisions';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Post revisions', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Older saved copies of your posts and pages, including autosaves. The current version of every post is never touched. Revisions of posts in the Trash are removed together with their post.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_age(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function filter(): array {
		// Revisions of trashed posts are skipped: deleting them makes WordPress also delete the
		// trashed post's own "trashed on" data. They go together with their post when the trash is emptied.
		return array(
			'column'               => 'post_type',
			'value'                => 'revision',
			'exclude_type'         => '',
			'skip_trashed_parents' => true,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param object $row Database row.
	 * @return array
	 */
	protected function preview_row( $row ): array {
		$parent = get_post( (int) $row->post_parent );
		$title  = $parent && '' !== trim( $parent->post_title ) ? $parent->post_title : __( '(no title)', 'htl-database-cleaner' );

		return array(
			/* translators: %s: Post title. */
			'label'  => sprintf( __( 'Revision of “%s”', 'htl-database-cleaner' ), $title ),
			'detail' => $parent
				/* translators: 1: Post type name, 2: Revision ID. */
				? sprintf( __( '%1$s · revision ID %2$d', 'htl-database-cleaner' ), self::type_label( $parent->post_type ), (int) $row->ID )
				/* translators: %d: Revision ID. */
				: sprintf( __( 'Parent post missing · revision ID %d', 'htl-database-cleaner' ), (int) $row->ID ),
			'date'   => (string) $row->row_date,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	protected function delete_post( int $id ): bool {
		$result = wp_delete_post_revision( $id );

		if ( $result instanceof \WP_Post ) {
			return true;
		}

		// A revision whose parent post is gone is not accepted by the revision API.
		return wp_delete_post( $id, true ) instanceof \WP_Post;
	}
}
