<?php
/**
 * Pingbacks and trackbacks.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

defined( 'ABSPATH' ) || exit;

/**
 * Pingbacks and trackbacks.
 */
final class Pingbacks extends Abstract_Comment_Item {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'pingbacks';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Pingbacks and trackbacks', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Automatic notifications from other sites that linked to you. Many sites never show them, but some keep them on purpose — check the preview first.', 'htl-database-cleaner' );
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
	protected function filter(): array {
		return array(
			'column' => 'comment_type',
			'values' => array( 'pingback', 'trackback' ),
		);
	}
}
