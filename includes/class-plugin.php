<?php
/**
 * Main plugin class.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Items\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the plugin and gives access to its services.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Activity log.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Cleanup item registry.
	 *
	 * @var Registry|null
	 */
	private $registry = null;

	/**
	 * Scanner.
	 *
	 * @var Scanner|null
	 */
	private $scanner = null;

	/**
	 * Cleaner.
	 *
	 * @var Cleaner|null
	 */
	private $cleaner = null;

	/**
	 * Restore points.
	 *
	 * @var Restore_Points|null
	 */
	private $restore = null;

	/**
	 * Unused image scan.
	 *
	 * @var Media_Scan|null
	 */
	private $media_scan = null;

	/**
	 * Tables service.
	 *
	 * @var Tables|null
	 */
	private $tables = null;

	/**
	 * Autoload report service.
	 *
	 * @var Autoload_Report|null
	 */
	private $autoload = null;

	/**
	 * Returns the plugin instance, creating it on first use.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Creates the light-weight services.
	 */
	private function __construct() {
		$this->settings = new Settings();
		$this->logger   = new Logger( $this->settings );
	}

	/**
	 * Registers hooks. Nothing runs on the front end: all work happens on
	 * the plugin's own admin screens.
	 *
	 * @return void
	 */
	private function init(): void {
		add_action( 'admin_init', array( $this->settings, 'register' ) );

		( new Scheduler( $this ) )->register_hooks();

		if ( is_admin() ) {
			( new Admin( $this ) )->register_hooks();
		}
	}

	/**
	 * Runs on activation: stores default settings without autoloading them.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}

		Restore_Points::install();

		// Restore the automatic cleanup after a deactivate/activate cycle.
		( new Scheduler( self::instance() ) )->sync();
	}

	/**
	 * Runs on deactivation: removes the scheduled event (settings are kept).
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Scheduler::unschedule();
	}

	/**
	 * Capability needed to use the plugin.
	 *
	 * On multisite the database is shared by every site, so only network
	 * administrators may clean it.
	 *
	 * @return string
	 */
	public static function capability(): string {
		$capability = is_multisite() ? 'manage_network_options' : 'manage_options';

		/**
		 * Filters the capability required to use HTL Database & Media Cleaner.
		 *
		 * @param string $capability Capability name.
		 */
		return (string) apply_filters( 'htldbc_capability', $capability );
	}

	/**
	 * Whether the current user may use the plugin.
	 *
	 * @return bool
	 */
	public static function current_user_can(): bool {
		return current_user_can( self::capability() );
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Activity log.
	 *
	 * @return Logger
	 */
	public function logger(): Logger {
		return $this->logger;
	}

	/**
	 * Cleanup item registry.
	 *
	 * @return Registry
	 */
	public function registry(): Registry {
		if ( null === $this->registry ) {
			$this->registry = new Registry( $this->settings );
		}

		return $this->registry;
	}

	/**
	 * Scanner.
	 *
	 * @return Scanner
	 */
	public function scanner(): Scanner {
		if ( null === $this->scanner ) {
			$this->scanner = new Scanner( $this->registry() );
		}

		return $this->scanner;
	}

	/**
	 * Cleaner.
	 *
	 * @return Cleaner
	 */
	public function cleaner(): Cleaner {
		if ( null === $this->cleaner ) {
			$this->cleaner = new Cleaner( $this->registry(), $this->scanner(), $this->logger, $this->settings, $this->restore_points() );
		}

		return $this->cleaner;
	}

	/**
	 * Unused image scan.
	 *
	 * @return Media_Scan
	 */
	public function media_scan(): Media_Scan {
		if ( null === $this->media_scan ) {
			$this->media_scan = new Media_Scan( $this->settings );
		}

		return $this->media_scan;
	}

	/**
	 * Unused image cleaner.
	 *
	 * @return Media_Cleaner
	 */
	public function media_cleaner(): Media_Cleaner {
		return new Media_Cleaner( $this->media_scan(), $this->restore_points(), $this->logger, $this->settings );
	}

	/**
	 * Plugin leftovers.
	 *
	 * @return Leftovers
	 */
	public function leftovers(): Leftovers {
		return new Leftovers( $this->autoload(), $this->restore_points(), $this->logger, $this->tables() );
	}

	/**
	 * Restore points (undo).
	 *
	 * @return Restore_Points
	 */
	public function restore_points(): Restore_Points {
		if ( null === $this->restore ) {
			$this->restore = new Restore_Points( $this->settings );
		}

		return $this->restore;
	}

	/**
	 * Tables service.
	 *
	 * @return Tables
	 */
	public function tables(): Tables {
		if ( null === $this->tables ) {
			$this->tables = new Tables( $this->logger );
		}

		return $this->tables;
	}

	/**
	 * Autoload report service.
	 *
	 * @return Autoload_Report
	 */
	public function autoload(): Autoload_Report {
		if ( null === $this->autoload ) {
			$this->autoload = new Autoload_Report();
		}

		return $this->autoload;
	}
}
