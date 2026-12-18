<?php
/**
 * Auto-drafts.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Empty drafts WordPress creates when "Add New" is opened.
 */
final class Auto_Drafts extends Abstract_Post_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'auto_drafts';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Auto-drafts', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Empty placeholders WordPress creates each time someone opens “Add New”. Your real drafts are not included.', 'htl-database-cleaner' );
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
		return array(
			'column'               => 'post_status',
			'value'                => 'auto-draft',
			'exclude_type'         => '',
			'skip_trashed_parents' => false,
		);
	}
}
