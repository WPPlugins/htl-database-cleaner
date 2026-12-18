<?php
/**
 * Orphaned user meta.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Orphaned user meta.
 */
final class Orphan_Usermeta extends Abstract_Orphan_Meta {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'orphan_usermeta';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Orphaned user meta', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'User settings left behind after their user account was deleted.', 'htl-database-cleaner' );
	}

	/**
	 * User tables are shared by every site of a multisite network, so
	 * this item is only offered on single sites.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return ! is_multisite();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function tables(): array {
		global $wpdb;

		return array(
			'tbl'       => 'usermeta',
			'meta'      => $wpdb->usermeta,
			'id'        => 'umeta_id',
			'object'    => 'user_id',
			'parent'    => $wpdb->users,
			'parent_id' => 'ID',
			'cache'     => 'user_meta',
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
		return sprintf( __( 'User ID %1$d (missing) · %2$s', 'htl-database-cleaner' ), $object_id, $value );
	}
}
