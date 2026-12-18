<?php
/**
 * Automatic cleaning.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the recommended cleanup weekly or monthly through WP-Cron and
 * optionally emails a short report to the site administrator.
 *
 * Only items marked "safe" are cleaned automatically; items that need a
 * second look (trash, pingbacks) are never touched without a person.
 */
final class Scheduler {

	const HOOK    = 'htldbc_scheduled_cleanup';
	const MONTHLY = 'htldbc_monthly';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers hooks (no database work happens here).
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Monthly interval, far above 15 minutes.
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'sync' ) );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'sync' ) );
	}

	/**
	 * Adds a monthly interval.
	 *
	 * @param array<string, array{interval:int, display:string}> $schedules Schedules.
	 * @return array<string, array{interval:int, display:string}>
	 */
	public static function schedules( $schedules ) {
		$schedules = is_array( $schedules ) ? $schedules : array();

		$schedules[ self::MONTHLY ] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once a month (HTL Database & Media Cleaner)', 'htl-database-cleaner' ),
		);

		return $schedules;
	}

	/**
	 * Recurrence name for a schedule setting, or '' for off.
	 *
	 * @param int $setting 0 off, 1 weekly, 2 monthly.
	 * @return string
	 */
	public static function recurrence( int $setting ): string {
		if ( 1 === $setting ) {
			return 'weekly';
		}

		return 2 === $setting ? self::MONTHLY : '';
	}

	/**
	 * Makes the WP-Cron event match the setting.
	 *
	 * @return void
	 */
	public function sync(): void {
		$recurrence = self::recurrence( $this->plugin->settings()->get( 'schedule' ) );
		$event      = wp_get_scheduled_event( self::HOOK );

		if ( $event && $event->schedule === $recurrence ) {
			return;
		}

		wp_clear_scheduled_hook( self::HOOK );

		if ( '' !== $recurrence ) {
			// First run in one hour, so it never starts while the settings are being saved.
			wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, self::HOOK );
		}
	}

	/**
	 * Removes the event (deactivation and uninstall).
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Item IDs cleaned automatically: the "safe" ones only.
	 *
	 * @return string[]
	 */
	public function item_ids(): array {
		$ids = array();

		foreach ( $this->plugin->registry()->all() as $id => $item ) {
			if ( 'safe' === $item->risk() ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Runs the automatic cleanup.
	 *
	 * @return array<string, mixed>|null Result, or null when skipped.
	 */
	public function run(): ?array {
		if ( ! Modules::is_on( 'cleaner' ) || 0 === $this->plugin->settings()->get( 'schedule' ) ) {
			return null;
		}

		$result = $this->plugin->cleaner()->run( $this->item_ids(), 'schedule' );

		if ( 1 === $this->plugin->settings()->get( 'email_report' ) && 'nothing' !== $result['status'] ) {
			$this->email( $result );
		}

		return $result;
	}

	/**
	 * Emails a plain-text report to the site administrator.
	 *
	 * @param array<string, mixed> $result Cleanup result.
	 * @return bool Whether WordPress accepted the email.
	 */
	public function email( array $result ): bool {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();

		switch ( $result['status'] ) {
			case 'success':
				/* translators: %s: Number of rows. */
				$lines[] = sprintf( __( 'The automatic cleanup finished. %s rows were removed.', 'htl-database-cleaner' ), number_format_i18n( (int) $result['deleted'] ) );
				break;
			case 'busy':
				$lines[] = __( 'The automatic cleanup was skipped because another cleanup was running. It will run again at the next scheduled time.', 'htl-database-cleaner' );
				break;
			default:
				/* translators: %s: Number of rows. */
				$lines[] = sprintf( __( 'The automatic cleanup did not finish completely. %s rows were removed. Details are below and in the activity log.', 'htl-database-cleaner' ), number_format_i18n( (int) $result['deleted'] ) );
		}

		$lines[] = '';

		foreach ( (array) $result['items'] as $row ) {
			$lines[] = '- ' . $row['label'] . ': ' . $row['message'];
		}

		if ( ! empty( $result['restore']['id'] ) ) {
			$lines[] = '';
			$lines[] = __( 'A restore point was saved. You can undo this cleanup from the activity log.', 'htl-database-cleaner' );
		}

		if ( isset( $result['cache'] ) && 'cleared' === $result['cache'] ) {
			$lines[] = '';
			$lines[] = __( 'Your site cache was cleared with HTL Clear All Cache.', 'htl-database-cleaner' );
		}

		$lines[] = '';
		$lines[] = __( 'Activity log:', 'htl-database-cleaner' ) . ' ' . admin_url( 'admin.php?page=htldbc-logs' );
		$lines[] = __( 'Change or switch off automatic cleaning:', 'htl-database-cleaner' ) . ' ' . admin_url( 'admin.php?page=htldbc-settings' );

		/* translators: %s: Site name. */
		$subject = sprintf( __( '[%s] Automatic database cleanup report', 'htl-database-cleaner' ), $site );

		return wp_mail( (string) get_option( 'admin_email' ), $subject, implode( "\n", $lines ) );
	}
}
