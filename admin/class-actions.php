<?php
/**
 * Form and AJAX handlers.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner\Admin;

use HTL_DB_Cleaner\Modules;
use HTL_DB_Cleaner\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Handles every action that changes something. Each handler checks the
 * request method, the user's capability and a nonce before doing any work,
 * then redirects back (Post/Redirect/Get) so a reload never repeats it.
 */
final class Actions {

	const NONCE_SCAN     = 'htldbc_scan';
	const NONCE_CLEAN    = 'htldbc_clean';
	const NONCE_OPTIMIZE = 'htldbc_optimize';
	const NONCE_LOG      = 'htldbc_clear_log';
	const NONCE_PREVIEW  = 'htldbc_preview';
	const NONCE_MODULE   = 'htldbc_module';
	const NONCE_RESTORE  = 'htldbc_restore';

	const NONCE_MEDIA_SCAN   = 'htldbc_media_scan';
	const NONCE_MEDIA_DELETE = 'htldbc_media_delete';
	const NONCE_LEFTOVERS    = 'htldbc_leftovers';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Admin controller.
	 *
	 * @var Admin
	 */
	private $admin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 * @param Admin  $admin  Admin controller.
	 */
	public function __construct( Plugin $plugin, Admin $admin ) {
		$this->plugin = $plugin;
		$this->admin  = $admin;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_htldbc_scan', array( $this, 'scan' ) );
		add_action( 'admin_post_htldbc_clean', array( $this, 'clean' ) );
		add_action( 'admin_post_htldbc_optimize', array( $this, 'optimize' ) );
		add_action( 'admin_post_htldbc_clear_log', array( $this, 'clear_log' ) );
		add_action( 'admin_post_htldbc_module', array( $this, 'module' ) );
		add_action( 'admin_post_htldbc_restore', array( $this, 'restore' ) );
		add_action( 'admin_post_htldbc_media_scan', array( $this, 'media_scan' ) );
		add_action( 'admin_post_htldbc_media_delete', array( $this, 'media_delete' ) );
		add_action( 'admin_post_htldbc_leftovers', array( $this, 'leftovers' ) );
		add_action( 'wp_ajax_htldbc_preview', array( $this, 'preview' ) );
	}

	/**
	 * Common checks for form posts.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void Ends the request when a check fails.
	 */
	private function verify( string $nonce_action ): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action must be sent from the plugin screen.', 'htl-database-cleaner' ), 405 );
		}

		if ( ! Plugin::current_user_can() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'htl-database-cleaner' ), 403 );
		}

		check_admin_referer( $nonce_action );

		if ( in_array( $nonce_action, array( self::NONCE_SCAN, self::NONCE_CLEAN, self::NONCE_OPTIMIZE, self::NONCE_MEDIA_SCAN, self::NONCE_MEDIA_DELETE, self::NONCE_LEFTOVERS ), true ) && ! Modules::is_on( 'cleaner' ) ) {
			wp_die( esc_html__( 'The Site Cleaner module is switched off.', 'htl-database-cleaner' ), 403 );
		}
	}

	/**
	 * Starts or continues the unused image scan (one time-limited step).
	 *
	 * @return void
	 */
	public function media_scan(): void {
		$this->verify( self::NONCE_MEDIA_SCAN );

		$scan = $this->plugin->media_scan();

		if ( ! empty( $_POST['start'] ) || 'running' !== $scan->state()['status'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify() above.
			$scan->start();
		}

		$scan->step( microtime( true ) + \HTL_DB_Cleaner\Cleaner::time_budget() );

		$this->back( Admin::PAGE_MEDIA );
	}

	/**
	 * Deletes confirmed unused images.
	 *
	 * @return void
	 */
	public function media_delete(): void {
		$this->verify( self::NONCE_MEDIA_DELETE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in verify() above.
		$ids       = isset( $_POST['ids'] ) ? $this->plugin->media_cleaner()->filter_ids( wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it is an ID from the last scan.
		$confirmed = ! empty( $_POST['confirm'] );
		// phpcs:enable

		if ( ! $confirmed ) {
			$this->back(
				Admin::PAGE_MEDIA,
				array(
					'view'      => 'review',
					'ids'       => $ids,
					'unconfirm' => 1,
				)
			);
		}

		$this->admin->store_result( $this->plugin->media_cleaner()->delete( $ids ) );

		$this->back( Admin::PAGE_MEDIA );
	}

	/**
	 * Removes confirmed plugin leftovers.
	 *
	 * @return void
	 */
	public function leftovers(): void {
		$this->verify( self::NONCE_LEFTOVERS );

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in verify(); every key must match a found leftover.
		$selection = array(
			'options' => isset( $_POST['options'] ) ? wp_unslash( $_POST['options'] ) : array(),
			'cron'    => isset( $_POST['cron'] ) ? wp_unslash( $_POST['cron'] ) : array(),
			'tables'  => isset( $_POST['tables'] ) ? wp_unslash( $_POST['tables'] ) : array(),
		);
		$confirmed = ! empty( $_POST['confirm'] );
		// phpcs:enable

		if ( ! $confirmed ) {
			$this->back(
				Admin::PAGE_LEFTOVERS,
				array_merge(
					array(
						'view'      => 'review',
						'unconfirm' => 1,
					),
					array_map( 'array_values', array_map( 'array_keys', $this->plugin->leftovers()->filter( $selection ) ) )
				)
			);
		}

		$this->admin->store_result( $this->plugin->leftovers()->remove( $selection ) );

		$this->back( Admin::PAGE_LEFTOVERS );
	}

	/**
	 * Undoes a cleanup from its restore point.
	 *
	 * @return void
	 */
	public function restore(): void {
		$this->verify( self::NONCE_RESTORE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in verify() above.
		$id   = isset( $_POST['point'] ) ? sanitize_key( wp_unslash( $_POST['point'] ) ) : '';
		$back = isset( $_POST['back'] ) && in_array( $_POST['back'], array( Admin::PAGE_LOGS, Admin::PAGE_MEDIA, Admin::PAGE_LEFTOVERS ), true ) ? sanitize_key( $_POST['back'] ) : Admin::PAGE_DASHBOARD;
		// phpcs:enable

		$result = $this->plugin->restore_points()->restore( $id );

		if ( 'busy' !== $result['status'] && $result['restored'] + $result['skipped'] > 0 ) {
			$this->plugin->logger()->add( $result );

			if ( Modules::is_on( 'cleaner' ) ) {
				$this->plugin->scanner()->scan();
			}
		}

		$this->admin->store_result( $result );

		$this->back( Modules::is_on( 'cleaner' ) ? $back : Admin::PAGE_LOGS );
	}

	/**
	 * Switches a module on or off.
	 *
	 * @return void
	 */
	public function module(): void {
		$this->verify( self::NONCE_MODULE );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in verify() above.
		$id = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		$on = ! empty( $_POST['enable'] );
		// phpcs:enable

		$changed = Modules::set( $id, $on );
		$all     = Modules::all();

		$this->admin->store_result(
			array(
				'type'   => 'module',
				'status' => $changed ? 'success' : 'failed',
				'time'   => time(),
				'label'  => isset( $all[ $id ] ) ? $all[ $id ]['label'] : '',
				'on'     => $on,
			)
		);

		$this->back( Admin::PAGE_OVERVIEW );
	}

	/**
	 * Redirects to a plugin screen and ends the request.
	 *
	 * @param string               $page Page slug.
	 * @param array<string, mixed> $args Query arguments.
	 * @return void
	 */
	private function back( string $page, array $args = array() ): void {
		wp_safe_redirect( $this->admin->page_url( $page, $args ) );
		exit;
	}

	/**
	 * Rescans the database.
	 *
	 * @return void
	 */
	public function scan(): void {
		$this->verify( self::NONCE_SCAN );

		$scan = $this->plugin->scanner()->scan();

		$this->admin->store_result(
			array(
				'type'     => 'scan',
				'status'   => empty( $scan['errors'] ) ? 'success' : 'partial',
				'time'     => $scan['time'],
				'duration' => $scan['duration'],
				'errors'   => $scan['errors'],
			)
		);

		$this->back( Admin::PAGE_DASHBOARD );
	}

	/**
	 * Runs a confirmed cleanup.
	 *
	 * @return void
	 */
	public function clean(): void {
		$this->verify( self::NONCE_CLEAN );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in verify() above.
		$ids       = $this->plugin->registry()->filter_ids( isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it exactly matches a registered item ID.
		$confirmed = ! empty( $_POST['confirm'] );
		// phpcs:enable

		if ( ! $confirmed ) {
			$this->back(
				Admin::PAGE_DASHBOARD,
				array(
					'view'      => 'review',
					'items'     => $ids,
					'unconfirm' => 1,
				)
			);
		}

		$this->admin->store_result( $this->plugin->cleaner()->run( $ids ) );

		$this->back( Admin::PAGE_DASHBOARD );
	}

	/**
	 * Optimizes selected tables.
	 *
	 * @return void
	 */
	public function optimize(): void {
		$this->verify( self::NONCE_OPTIMIZE );

		$tables = isset( $_POST['tables'] ) ? wp_unslash( $_POST['tables'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in verify(); kept only if it exactly matches a table of this site.

		$this->admin->store_result( $this->plugin->tables()->optimize( $tables ) );

		$this->back( Admin::PAGE_TABLES );
	}

	/**
	 * Empties the activity log.
	 *
	 * @return void
	 */
	public function clear_log(): void {
		$this->verify( self::NONCE_LOG );

		$this->plugin->logger()->clear();
		$this->admin->store_result(
			array(
				'type'   => 'log_cleared',
				'status' => 'success',
				'time'   => time(),
			)
		);

		$this->back( Admin::PAGE_LOGS );
	}

	/**
	 * Returns preview HTML for one item (read-only).
	 *
	 * @return void
	 */
	public function preview(): void {
		if ( ! check_ajax_referer( self::NONCE_PREVIEW, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'htl-database-cleaner' ) ), 403 );
		}

		if ( ! Plugin::current_user_can() || ! Modules::is_on( 'cleaner' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do this.', 'htl-database-cleaner' ) ), 403 );
		}

		$id   = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( $_POST['item'] ) ) : '';
		$item = $this->plugin->registry()->get( $id );

		if ( null === $item ) {
			wp_send_json_error( array( 'message' => __( 'Unknown item.', 'htl-database-cleaner' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'title' => $item->label(),
				'html'  => $this->admin->partial_html(
					'preview',
					array(
						'item'  => $item,
						'limit' => 50,
					)
				),
			)
		);
	}
}
