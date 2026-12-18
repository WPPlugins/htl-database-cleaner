<?php
/**
 * Cleanup item: oEmbed caches.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Items;

use HTL_DB_Cleaner\Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Cached embed HTML (YouTube, X, Vimeo…) stored with posts. WordPress
 * fetches it again the next time the post is viewed or edited.
 */
final class Oembed_Cache extends Abstract_Item {

	/**
	 * Rows per batch.
	 */
	const BATCH = 200;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'oembed_cache';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'oEmbed caches', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'Saved copies of embedded videos and social posts. WordPress downloads them again the next time the post is viewed.', 'htl-database-cleaner' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'transients';
	}

	/**
	 * LIKE pattern for oEmbed meta keys.
	 *
	 * @return string
	 */
	private function pattern(): string {
		global $wpdb;

		return $wpdb->esc_like( '_oembed_' ) . '%';
	}

	/**
	 * {@inheritDoc}
	 */
	public function count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts must be live.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $this->pattern() ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $after Cursor (last processed key).
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	protected function next_batch( int $after, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch lookup.
		return self::ints( $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d", $this->pattern(), $after, $limit ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Primary key.
	 * @return bool
	 */
	protected function delete_one( int $id ): bool {
		global $wpdb;

		$kept = $this->keep( Snapshot::meta( 'postmeta', $wpdb->postmeta, 'meta_id', array( $id ) ) );

		if ( null === $kept ) {
			return false;
		}

		if ( ! delete_metadata_by_mid( 'post', $id ) ) {
			$this->forget( $kept );
			return false;
		}

		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public function preview( int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preview lookup.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_id, m.post_id, m.meta_key, p.post_title FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key LIKE %s ORDER BY m.meta_id DESC LIMIT %d", $this->pattern(), $limit ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$title = '' !== trim( (string) $row->post_title ) ? (string) $row->post_title : __( '(no title)', 'htl-database-cleaner' );
			$out[] = array(
				/* translators: %s: Post title. */
				'label'  => sprintf( __( 'Embed cache on “%s”', 'htl-database-cleaner' ), $title ),
				/* translators: 1: Post ID, 2: Meta key. */
				'detail' => sprintf( __( 'Post ID %1$d · %2$s', 'htl-database-cleaner' ), (int) $row->post_id, wp_html_excerpt( (string) $row->meta_key, 40, '…' ) ),
				'date'   => '',
			);
		}

		return $out;
	}
}
