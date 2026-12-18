<?php
/**
 * Orphaned post meta.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Orphaned post meta.
 */
final class Orphan_Postmeta extends Abstract_Orphan_Meta {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'orphan_postmeta';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Orphaned post meta', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Extra post details left behind after their post was deleted outside WordPress or by a plugin.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tables(): array {
		global $wpdb;

		return array(
			'tbl'       => 'postmeta',
			'meta'      => $wpdb->postmeta,
			'id'        => 'meta_id',
			'object'    => 'post_id',
			'parent'    => $wpdb->posts,
			'parent_id' => 'ID',
			'cache'     => 'post_meta',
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
		return sprintf( __( 'Post ID %1$d (missing) · %2$s', 'htl-database-cleaner' ), $object_id, $value );
	}
}
