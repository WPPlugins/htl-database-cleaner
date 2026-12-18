<?php
/**
 * Orphaned comment meta.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Orphaned comment meta.
 */
final class Orphan_Commentmeta extends Abstract_Orphan_Meta {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'orphan_commentmeta';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Orphaned comment meta', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Extra comment details left behind after their comment was deleted.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tables(): array {
		global $wpdb;

		return array(
			'tbl'       => 'commentmeta',
			'meta'      => $wpdb->commentmeta,
			'id'        => 'meta_id',
			'object'    => 'comment_id',
			'parent'    => $wpdb->comments,
			'parent_id' => 'comment_ID',
			'cache'     => 'comment_meta',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $object_id ID of the missing owner.
	 * @param string $value     Shortened stored value.
	 * @return string
	 */
	protected function detail( int $object_id, string $value ): string {
		/* translators: 1: ID of the deleted owner, 2: Shortened stored value. */
		return sprintf( __( 'Comment ID %1$d (missing) · %2$s', 'htl-database-cleaner' ), $object_id, $value );
	}
}
