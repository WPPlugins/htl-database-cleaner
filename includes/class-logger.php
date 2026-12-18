<?php
/**
 * Activity log.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a short history of cleanups and table optimizations.
 */
final class Logger {

	const OPTION = 'htldbc_log';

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
	 * Adds an entry to the top of the log.
	 *
	 * @param array<string, mixed> $entry Entry produced by Cleaner or Tables.
	 * @return void
	 */
	public function add( array $entry ): void {
		$entries = $this->all();

		$entry['user_id'] = get_current_user_id();
		array_unshift( $entries, $entry );

		$entries = array_slice( $entries, 0, max( 1, $this->settings->get( 'log_limit' ) ) );

		update_option( self::OPTION, $entries, false );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		$entries = get_option( self::OPTION, array() );

		return is_array( $entries ) ? array_values( array_filter( $entries, 'is_array' ) ) : array();
	}

	/**
	 * Most recent entry, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public function latest(): ?array {
		$entries = $this->all();

		return $entries ? $entries[0] : null;
	}

	/**
	 * Removes every entry.
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}
}
