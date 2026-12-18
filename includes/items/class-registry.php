<?php
/**
 * Cleanup item registry.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Holds every cleanup item, in the order they run.
 *
 * Content is removed before orphans, because deleting posts and comments
 * through WordPress also removes their meta.
 */
final class Registry {

	/**
	 * Items keyed by ID.
	 *
	 * @var array<string, Item_Interface>|null
	 */
	private $items = null;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Group names in display order.
	 *
	 * @return array<string, string>
	 */
	public static function groups(): array {
		return array(
			'posts'      => __( 'Posts and pages', 'htl-database-cleaner' ),
			'comments'   => __( 'Comments', 'htl-database-cleaner' ),
			'transients' => __( 'Temporary data', 'htl-database-cleaner' ),
			'orphans'    => __( 'Orphaned data', 'htl-database-cleaner' ),
		);
	}

	/**
	 * All items available on this site.
	 *
	 * @return array<string, Item_Interface>
	 */
	public function all(): array {
		if ( null !== $this->items ) {
			return $this->items;
		}

		$items = array(
			new Revisions( $this->settings ),
			new Auto_Drafts( $this->settings ),
			new Trashed_Posts( $this->settings ),
			new Spam_Comments( $this->settings ),
			new Trashed_Comments( $this->settings ),
			new Pingbacks( $this->settings ),
			new Expired_Transients( $this->settings ),
			new Oembed_Cache( $this->settings ),
			new Orphan_Postmeta( $this->settings ),
			new Orphan_Commentmeta( $this->settings ),
			new Orphan_Term_Relationships( $this->settings ),
			new Orphan_Usermeta( $this->settings ),
		);

		/**
		 * Filters the cleanup items. Extra items must implement Item_Interface.
		 *
		 * @param Item_Interface[] $items    Items in run order.
		 * @param Settings         $settings Plugin settings.
		 */
		$items = (array) apply_filters( 'htldbc_items', $items, $this->settings );

		$this->items = array();
		foreach ( $items as $item ) {
			if ( $item instanceof Item_Interface && $item->is_available() && preg_match( '/^[a-z0-9_]+$/', $item->id() ) ) {
				$this->items[ $item->id() ] = $item;
			}
		}

		return $this->items;
	}

	/**
	 * One item.
	 *
	 * @param string $id Item ID.
	 * @return Item_Interface|null
	 */
	public function get( string $id ): ?Item_Interface {
		$items = $this->all();

		return isset( $items[ $id ] ) ? $items[ $id ] : null;
	}

	/**
	 * Keeps only known item IDs, in run order, without duplicates.
	 *
	 * @param mixed $ids Raw IDs (for example from a form).
	 * @return string[]
	 */
	public function filter_ids( $ids ): array {
		$ids = is_array( $ids ) ? array_map( 'strval', array_filter( $ids, 'is_scalar' ) ) : array();

		return array_values( array_intersect( array_keys( $this->all() ), $ids ) );
	}
}
