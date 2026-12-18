<?php
/**
 * Admin controller.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Admin;

use HTL_DB_Cleaner\Modules;
use HTL_DB_Cleaner\Plugin;
use HTL_DB_Cleaner\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin screens and renders them.
 */
final class Admin {

	const PAGE_OVERVIEW  = 'htl-database-cleaner';
	const PAGE_DASHBOARD = 'htldbc-cleaner';
	const PAGE_MEDIA     = 'htldbc-media';
	const PAGE_LEFTOVERS = 'htldbc-leftovers';
	const PAGE_TABLES    = 'htldbc-tables';
	const PAGE_AUTOLOAD  = 'htldbc-autoload';
	const PAGE_LOGS      = 'htldbc-logs';
	const PAGE_SETTINGS  = 'htldbc-settings';

	const RESULT_TRANSIENT = 'htldbc_result_';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Hook suffixes of the plugin's screens.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . HTLDBC_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'option_page_capability_' . Settings::GROUP, array( Plugin::class, 'capability' ) );

		( new Actions( $this->plugin, $this ) )->register_hooks();
	}

	/**
	 * Page slugs and their menu titles.
	 *
	 * @return array<string, string>
	 */
	public static function pages(): array {
		$pages = array( self::PAGE_OVERVIEW => __( 'Overview', 'htl-database-cleaner' ) );

		if ( Modules::is_on( 'cleaner' ) ) {
			$pages[ self::PAGE_DASHBOARD ] = __( 'Site Cleaner', 'htl-database-cleaner' );
			$pages[ self::PAGE_MEDIA ]     = __( 'Unused images', 'htl-database-cleaner' );
			$pages[ self::PAGE_LEFTOVERS ] = __( 'Plugin leftovers', 'htl-database-cleaner' );
			$pages[ self::PAGE_TABLES ]    = __( 'Tables', 'htl-database-cleaner' );
			$pages[ self::PAGE_AUTOLOAD ]  = __( 'Autoload', 'htl-database-cleaner' );
		}

		$pages[ self::PAGE_LOGS ]     = __( 'Activity log', 'htl-database-cleaner' );
		$pages[ self::PAGE_SETTINGS ] = __( 'Settings', 'htl-database-cleaner' );

		return $pages;
	}

	/**
	 * Adds the menu.
	 *
	 * @return void
	 */
	public function menu(): void {
		$capability = Plugin::capability();

		$this->hooks[] = (string) add_menu_page(
			__( 'HTL Database & Media Cleaner', 'htl-database-cleaner' ),
			__( 'Database Cleaner', 'htl-database-cleaner' ),
			$capability,
			self::PAGE_OVERVIEW,
			array( $this, 'render' ),
			'dashicons-admin-site-alt3',
			80
		);

		foreach ( self::pages() as $slug => $title ) {
			$this->hooks[] = (string) add_submenu_page(
				self::PAGE_OVERVIEW,
				$title . ' ‹ ' . __( 'HTL Database & Media Cleaner', 'htl-database-cleaner' ),
				$title,
				$capability,
				$slug,
				array( $this, 'render' )
			);
		}
	}

	/**
	 * Loads CSS and JavaScript on the plugin's screens only.
	 *
	 * @param string $hook Current screen hook suffix.
	 * @return void
	 */
	public function assets( string $hook ): void {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'htldbc-admin', HTLDBC_URL . 'admin/css/admin.css', array(), HTLDBC_VERSION );
		wp_enqueue_script( 'htldbc-admin', HTLDBC_URL . 'admin/js/admin.js', array( 'wp-a11y' ), HTLDBC_VERSION, true );
		wp_localize_script(
			'htldbc-admin',
			'htldbcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Actions::NONCE_PREVIEW ),
				'i18n'    => array(
					'loading'   => __( 'Loading preview…', 'htl-database-cleaner' ),
					'error'     => __( 'The preview could not be loaded. Please reload the page and try again.', 'htl-database-cleaner' ),
					'working'   => __( 'Working…', 'htl-database-cleaner' ),
					'close'     => __( 'Close', 'htl-database-cleaner' ),
					/* translators: %s: Number of selected items. */
					'selected'  => __( 'Review & clean selected (%s)', 'htl-database-cleaner' ),
					/* translators: %s: Number of selected tables. */
					'tables'    => __( 'Optimize selected (%s)', 'htl-database-cleaner' ),
					/* translators: %s: Number of selected images. */
					'images'    => __( 'Review & delete selected (%s)', 'htl-database-cleaner' ),
					/* translators: %s: Number of selected items. */
					'leftovers' => __( 'Review & remove selected (%s)', 'htl-database-cleaner' ),
				),
			)
		);
	}

	/**
	 * Adds an "Open" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		if ( Plugin::current_user_can() ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( $this->page_url( self::PAGE_OVERVIEW ) ), esc_html__( 'Open', 'htl-database-cleaner' ) )
			);
		}

		return $links;
	}

	/**
	 * Renders the current screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Plugin::current_user_can() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'htl-database-cleaner' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::PAGE_OVERVIEW;
		$view = 'dashboard';

		if ( self::PAGE_OVERVIEW === $page ) {
			$view = 'overview';
		} elseif ( self::PAGE_MEDIA === $page ) {
			$view = 'media';
		} elseif ( self::PAGE_LEFTOVERS === $page ) {
			$view = 'leftovers';
		} elseif ( self::PAGE_TABLES === $page ) {
			$view = 'tables';
		} elseif ( self::PAGE_AUTOLOAD === $page ) {
			$view = 'autoload';
		} elseif ( self::PAGE_LOGS === $page ) {
			$view = 'logs';
		} elseif ( self::PAGE_SETTINGS === $page ) {
			$view = 'settings';
		} elseif ( isset( $_GET['view'] ) && 'review' === $_GET['view'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
			$view = 'review';
		}

		$this->render_view( $view, array( 'page' => $page ) );
	}

	/**
	 * Includes a view file.
	 *
	 * @param string               $view View name.
	 * @param array<string, mixed> $args Arguments.
	 * @return void
	 */
	public function render_view( string $view, array $args = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $args is used by the included view.
		$file = HTLDBC_DIR . 'admin/views/' . $view . '.php';

		if ( ! preg_match( '/^[a-z0-9\/-]+$/', $view ) || ! is_readable( $file ) ) {
			return;
		}

		$admin  = $this;
		$plugin = $this->plugin;

		include $file;
	}

	/**
	 * Includes a partial view.
	 *
	 * @param string               $name Partial name.
	 * @param array<string, mixed> $args Arguments.
	 * @return void
	 */
	public function render_partial( string $name, array $args = array() ): void {
		$this->render_view( 'partials/' . $name, $args );
	}

	/**
	 * Returns a partial as a string.
	 *
	 * @param string               $name Partial name.
	 * @param array<string, mixed> $args Arguments.
	 * @return string
	 */
	public function partial_html( string $name, array $args = array() ): string {
		ob_start();
		$this->render_partial( $name, $args );

		return (string) ob_get_clean();
	}

	/**
	 * URL of a plugin screen.
	 *
	 * @param string               $page Page slug.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public function page_url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Stores a result for the current user, shown once after the redirect.
	 *
	 * @param array<string, mixed> $result Result.
	 * @return void
	 */
	public function store_result( array $result ): void {
		set_transient( self::RESULT_TRANSIENT . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Returns and forgets the stored result.
	 *
	 * @return array<string, mixed>|null
	 */
	public function pull_result(): ?array {
		$key    = self::RESULT_TRANSIENT . get_current_user_id();
		$result = get_transient( $key );

		if ( false === $result ) {
			return null;
		}

		delete_transient( $key );

		return is_array( $result ) ? $result : null;
	}

	/**
	 * Human file size.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public function bytes( int $bytes ): string {
		if ( $bytes <= 0 ) {
			return '0 B';
		}

		return (string) size_format( $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 );
	}

	/**
	 * Date and time in the site's format.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	public function format_time( int $timestamp ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Formats a MySQL date from the site's time zone.
	 *
	 * @param string $mysql Date-time string.
	 * @return string
	 */
	public function format_mysql_date( string $mysql ): string {
		if ( '' === $mysql || 0 === strpos( $mysql, '0000' ) ) {
			return '—';
		}

		return (string) mysql2date( get_option( 'date_format' ), $mysql );
	}

	/**
	 * "5 mins ago".
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	public function time_ago( int $timestamp ): string {
		/* translators: %s: Human-readable time difference, e.g. "5 mins". */
		return sprintf( __( '%s ago', 'htl-database-cleaner' ), human_time_diff( $timestamp, time() ) );
	}

	/**
	 * Label for a run or item status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public function status_label( string $status ): string {
		$labels = array(
			'success' => __( 'Completed', 'htl-database-cleaner' ),
			'done'    => __( 'Done', 'htl-database-cleaner' ),
			'partial' => __( 'Partly done', 'htl-database-cleaner' ),
			'failed'  => __( 'Failed', 'htl-database-cleaner' ),
			'skipped' => __( 'Not started', 'htl-database-cleaner' ),
			'busy'    => __( 'Busy', 'htl-database-cleaner' ),
			'nothing' => __( 'Nothing selected', 'htl-database-cleaner' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Color tone for a status.
	 *
	 * @param string $status Status.
	 * @return string success, warning, error or neutral.
	 */
	public function status_tone( string $status ): string {
		if ( in_array( $status, array( 'success', 'done' ), true ) ) {
			return 'success';
		}

		if ( in_array( $status, array( 'partial', 'skipped', 'busy' ), true ) ) {
			return 'warning';
		}

		return 'failed' === $status ? 'error' : 'neutral';
	}

	/**
	 * Display name of a user.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function user_name( int $user_id ): string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		return $user ? $user->display_name : __( 'Unknown user', 'htl-database-cleaner' );
	}
}
