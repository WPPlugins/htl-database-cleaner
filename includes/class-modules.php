<?php
/**
 * Modules.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * The parts of HTL Database & Media Cleaner. Each available module can be switched on or
 * off; a module that is off registers no screens and runs no code.
 */
final class Modules {

	const OPTION = 'htldbc_modules';

	/**
	 * All modules in display order.
	 *
	 * @return array<string, array{label:string, description:string, icon:string, available:bool, default:bool}>
	 */
	public static function all(): array {
		return array(
			'cleaner'      => array(
				'label'       => __( 'Site Cleaner', 'htl-database-cleaner' ),
				'description' => __( 'Remove database clutter, unused images and plugin leftovers — with a preview before anything is deleted and one-click undo. Includes automatic cleaning, table optimization and an autoload report.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-trash',
				'available'   => true,
				'default'     => true,
			),
			'speed'        => array(
				'label'       => __( 'Speed Tweaks', 'htl-database-cleaner' ),
				'description' => __( 'Switch off features your site does not need and stop scripts loading on pages where they are not used.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-performance',
				'available'   => false,
				'default'     => false,
			),
			'images'       => array(
				'label'       => __( 'Image Optimizer', 'htl-database-cleaner' ),
				'description' => __( 'Make images smaller and serve modern formats such as WebP, on your own server.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-format-image',
				'available'   => false,
				'default'     => false,
			),
			'report'       => array(
				'label'       => __( 'Client Report', 'htl-database-cleaner' ),
				'description' => __( 'A monthly report of everything done to keep the site healthy, ready to send to your client.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-media-document',
				'available'   => false,
				'default'     => false,
			),
			'coming_soon'  => array(
				'label'       => __( 'Coming Soon & Maintenance', 'htl-database-cleaner' ),
				'description' => __( 'Beautiful “coming soon” and “under maintenance” pages with ready-made designs.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-hammer',
				'available'   => false,
				'default'     => false,
			),
			'branding'     => array(
				'label'       => __( 'Login & Admin Branding', 'htl-database-cleaner' ),
				'description' => __( 'Your logo and colors on the login page and in the dashboard.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-admin-appearance',
				'available'   => false,
				'default'     => false,
			),
			'announcement' => array(
				'label'       => __( 'Announcement Bar', 'htl-database-cleaner' ),
				'description' => __( 'Stylish bars for sales, news and notices at the top of your site.', 'htl-database-cleaner' ),
				'icon'        => 'dashicons-megaphone',
				'available'   => false,
				'default'     => false,
			),
		);
	}

	/**
	 * Whether a module is available and switched on.
	 *
	 * @param string $id Module ID.
	 * @return bool
	 */
	public static function is_on( string $id ): bool {
		$all = self::all();

		if ( ! isset( $all[ $id ] ) || ! $all[ $id ]['available'] ) {
			return false;
		}

		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) && array_key_exists( $id, $stored ) ? (bool) $stored[ $id ] : $all[ $id ]['default'];
	}

	/**
	 * Switches an available module on or off.
	 *
	 * @param string $id Module ID.
	 * @param bool   $on New state.
	 * @return bool False for unknown or unavailable modules.
	 */
	public static function set( string $id, bool $on ): bool {
		$all = self::all();

		if ( ! isset( $all[ $id ] ) || ! $all[ $id ]['available'] ) {
			return false;
		}

		$stored        = get_option( self::OPTION, array() );
		$stored        = is_array( $stored ) ? $stored : array();
		$stored[ $id ] = $on;

		update_option( self::OPTION, $stored, false );

		return true;
	}
}
