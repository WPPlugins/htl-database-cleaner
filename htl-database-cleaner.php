<?php
/**
 * Plugin Name:       HTL Database & Media Cleaner with Undo
 * Description:       Clean. Fast. Beautiful. One plugin with switchable modules to keep your site healthy — starting with a safe database cleaner that previews every row before anything is deleted.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Hash Tech Logic
 * Author URI:        https://hashtechlogic.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       htl-database-cleaner
 * Domain Path:       /languages
 *
 * @package HTL_DB_Cleaner
 */

defined( 'ABSPATH' ) || exit;

// Bail out quietly if another copy of the plugin is already loaded.
if ( defined( 'HTLDBC_VERSION' ) ) {
	return;
}

define( 'HTLDBC_VERSION', '1.0.0' );
define( 'HTLDBC_FILE', __FILE__ );
define( 'HTLDBC_DIR', plugin_dir_path( __FILE__ ) );
define( 'HTLDBC_URL', plugin_dir_url( __FILE__ ) );
define( 'HTLDBC_BASENAME', plugin_basename( __FILE__ ) );
define( 'HTLDBC_MIN_PHP', '7.4' );
define( 'HTLDBC_MIN_WP', '6.2' );

/**
 * Checks whether the server meets the minimum requirements.
 *
 * This file intentionally uses syntax that older PHP versions can parse, so
 * an outdated server gets a readable notice instead of a fatal error.
 *
 * @return bool
 */
function htldbc_requirements_met() {
	global $wp_version;

	return version_compare( PHP_VERSION, HTLDBC_MIN_PHP, '>=' )
		&& version_compare( $wp_version, HTLDBC_MIN_WP, '>=' );
}

/**
 * Shows an admin notice when requirements are not met.
 *
 * @return void
 */
function htldbc_requirements_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html(
			sprintf(
				/* translators: 1: Required PHP version, 2: Required WordPress version. */
				__( 'HTL Database & Media Cleaner needs PHP %1$s and WordPress %2$s or newer. The plugin is inactive until the server is updated.', 'htl-database-cleaner' ),
				HTLDBC_MIN_PHP,
				HTLDBC_MIN_WP
			)
		)
	);
}

if ( ! htldbc_requirements_met() ) {
	add_action( 'admin_notices', 'htldbc_requirements_notice' );
	return;
}

require_once HTLDBC_DIR . 'includes/class-autoloader.php';
\HTL_DB_Cleaner\Autoloader::register();

/**
 * Returns the plugin instance.
 *
 * @return \HTL_DB_Cleaner\Plugin
 */
function htldbc() {
	return \HTL_DB_Cleaner\Plugin::instance();
}

register_activation_hook( __FILE__, array( '\HTL_DB_Cleaner\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\HTL_DB_Cleaner\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', 'htldbc' );
