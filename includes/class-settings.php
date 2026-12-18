<?php
/**
 * Settings.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and validates the plugin settings.
 */
final class Settings {

	const OPTION = 'htldbc_settings';
	const GROUP  = 'htldbc_settings_group';

	/**
	 * Default values.
	 *
	 * @return array<string, int>
	 */
	public static function defaults(): array {
		return array(
			'keep_days'    => 7,
			'log_limit'    => 100,
			'clear_cache'  => 1,
			'schedule'     => 0,
			'email_report' => 1,
			'restore_days' => 30,
		);
	}

	/**
	 * Allowed range per numeric setting.
	 *
	 * @return array<string, array{0:int,1:int}>
	 */
	public static function ranges(): array {
		return array(
			'keep_days'    => array( 0, 3650 ),
			'log_limit'    => array( 10, 500 ),
			'clear_cache'  => array( 0, 1 ),
			'schedule'     => array( 0, 2 ),
			'email_report' => array( 0, 1 ),
			'restore_days' => array( 0, 365 ),
		);
	}

	/**
	 * Registers the setting with WordPress, including a sanitize callback.
	 *
	 * @return void
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, int>
	 */
	public function all(): array {
		$stored = get_option( self::OPTION, array() );

		return $this->sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return int
	 */
	public function get( string $key ): int {
		$all = $this->all();

		return isset( $all[ $key ] ) ? (int) $all[ $key ] : 0;
	}

	/**
	 * Validates submitted settings. Unknown keys are dropped; numbers are
	 * clamped to their allowed range.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, int>
	 */
	public function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$clean  = self::defaults();
		$ranges = self::ranges();

		foreach ( $clean as $key => $default ) {
			if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) || '' === trim( (string) $input[ $key ] ) || ! is_numeric( $input[ $key ] ) ) {
				continue;
			}

			$value         = (int) $input[ $key ];
			$clean[ $key ] = max( $ranges[ $key ][0], min( $ranges[ $key ][1], $value ) );
		}

		return $clean;
	}
}
