<?php
/**
 * Trashed posts.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Posts, pages and other content in the Trash.
 */
final class Trashed_Posts extends Abstract_Post_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'trashed_posts';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Trashed posts and pages', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Content that was moved to the Trash. Emptying it is permanent, so check the preview first.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk(): string {
		return 'review';
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_age(): bool {
		return true;
	}

	/**
	 * Trashing a post updates its modified date, so this is the trash date.
	 *
	 * @return string
	 */
	protected function date_column(): string {
		return 'post_modified';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function filter(): array {
		// Media is left out: deleting an attachment also deletes its files, which undo cannot bring back.
		return array(
			'column'               => 'post_status',
			'value'                => 'trash',
			'exclude_type'         => 'attachment',
			'skip_trashed_parents' => false,
		);
	}
}
