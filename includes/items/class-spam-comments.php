<?php
/**
 * Spam comments.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Spam comments.
 */
final class Spam_Comments extends Abstract_Comment_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'spam_comments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Spam comments', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Comments marked as spam by you or by an anti-spam plugin.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function filter(): array {
		return array(
			'column' => 'comment_approved',
			'values' => array( 'spam' ),
		);
	}
}
