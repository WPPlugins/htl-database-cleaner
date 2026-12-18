<?php
/**
 * Trashed comments.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Trashed comments.
 */
final class Trashed_Comments extends Abstract_Comment_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'trashed_comments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Trashed comments', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Comments that were moved to the Trash.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function filter(): array {
		return array(
			'column' => 'comment_approved',
			'values' => array( 'trash' ),
		);
	}
}
