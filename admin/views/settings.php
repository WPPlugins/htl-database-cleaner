<?php
/**
 * Settings screen.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Settings;

defined( 'ABSPATH' ) || exit;

$htldbc_settings = $plugin->settings()->all();
$htldbc_ranges   = Settings::ranges();
?>
<div class="wrap htldbc-wrap" data-htldbc-page="settings">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_SETTINGS ) ); ?>

	<?php settings_errors(); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="htldbc-panel">
		<?php settings_fields( Settings::GROUP ); ?>

		<h2 class="htldbc-panel__title"><?php esc_html_e( 'Cleanup rules', 'htl-database-cleaner' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="htldbc-keep-days"><?php esc_html_e( 'Keep recent items', 'htl-database-cleaner' ); ?></label></th>
				<td>
					<input type="number" id="htldbc-keep-days" class="small-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[keep_days]" value="<?php echo esc_attr( (string) $htldbc_settings['keep_days'] ); ?>" min="<?php echo esc_attr( (string) $htldbc_ranges['keep_days'][0] ); ?>" max="<?php echo esc_attr( (string) $htldbc_ranges['keep_days'][1] ); ?>" step="1" aria-describedby="htldbc-keep-days-help">
					<?php esc_html_e( 'days', 'htl-database-cleaner' ); ?>
					<p class="description" id="htldbc-keep-days-help"><?php esc_html_e( 'Revisions, auto-drafts, trashed posts, spam, trashed comments and pingbacks newer than this are kept. Use 0 to include everything.', 'htl-database-cleaner' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="htldbc-panel__title"><?php esc_html_e( 'Undo', 'htl-database-cleaner' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="htldbc-restore-days"><?php esc_html_e( 'Keep restore points', 'htl-database-cleaner' ); ?></label></th>
				<td>
					<input type="number" id="htldbc-restore-days" class="small-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[restore_days]" value="<?php echo esc_attr( (string) $htldbc_settings['restore_days'] ); ?>" min="<?php echo esc_attr( (string) $htldbc_ranges['restore_days'][0] ); ?>" max="<?php echo esc_attr( (string) $htldbc_ranges['restore_days'][1] ); ?>" step="1" aria-describedby="htldbc-restore-days-help">
					<?php esc_html_e( 'days', 'htl-database-cleaner' ); ?>
					<p class="description" id="htldbc-restore-days-help"><?php esc_html_e( 'Before every cleanup, an exact copy of the removed rows is saved so you can undo it from the Activity log. Older restore points are removed automatically. Use 0 to switch restore points off — existing ones are then removed too.', 'htl-database-cleaner' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="htldbc-panel__title"><?php esc_html_e( 'Automatic cleaning', 'htl-database-cleaner' ); ?></h2>

		<?php $htldbc_next = wp_next_scheduled( \HTL_DB_Cleaner\Scheduler::HOOK ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="htldbc-schedule"><?php esc_html_e( 'Clean automatically', 'htl-database-cleaner' ); ?></label></th>
				<td>
					<select id="htldbc-schedule" name="<?php echo esc_attr( Settings::OPTION ); ?>[schedule]" aria-describedby="htldbc-schedule-help">
						<option value="0"<?php selected( 0, $htldbc_settings['schedule'] ); ?>><?php esc_html_e( 'Off', 'htl-database-cleaner' ); ?></option>
						<option value="1"<?php selected( 1, $htldbc_settings['schedule'] ); ?>><?php esc_html_e( 'Every week', 'htl-database-cleaner' ); ?></option>
						<option value="2"<?php selected( 2, $htldbc_settings['schedule'] ); ?>><?php esc_html_e( 'Every month', 'htl-database-cleaner' ); ?></option>
					</select>
					<p class="description" id="htldbc-schedule-help"><?php esc_html_e( 'Only the recommended items are cleaned automatically, and the “keep recent items” rule above still applies. Trashed posts and pingbacks are never removed automatically.', 'htl-database-cleaner' ); ?></p>
					<?php if ( $htldbc_next ) : ?>
						<p class="description">
							<?php
							/* translators: %s: Date and time. */
							echo esc_html( sprintf( __( 'Next automatic cleanup: %s', 'htl-database-cleaner' ), $admin->format_time( (int) $htldbc_next ) ) );
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Email report', 'htl-database-cleaner' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[email_report]" value="0">
					<label for="htldbc-email-report">
						<input type="checkbox" id="htldbc-email-report" name="<?php echo esc_attr( Settings::OPTION ); ?>[email_report]" value="1"<?php checked( 1, $htldbc_settings['email_report'] ); ?>>
						<?php
						/* translators: %s: Email address. */
						echo esc_html( sprintf( __( 'Send a short report to %s after each automatic cleanup', 'htl-database-cleaner' ), (string) get_option( 'admin_email' ) ) );
						?>
					</label>
				</td>
			</tr>
		</table>

		<h2 class="htldbc-panel__title"><?php esc_html_e( 'Cache', 'htl-database-cleaner' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'After a cleanup', 'htl-database-cleaner' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[clear_cache]" value="0">
					<label for="htldbc-clear-cache">
						<input type="checkbox" id="htldbc-clear-cache" name="<?php echo esc_attr( Settings::OPTION ); ?>[clear_cache]" value="1"<?php checked( 1, $htldbc_settings['clear_cache'] ); ?>>
						<?php esc_html_e( 'Clear the site cache with HTL Clear All Cache (when it is installed)', 'htl-database-cleaner' ); ?>
					</label>
					<p class="description"><?php echo esc_html( \HTL_DB_Cleaner\Cache_Bridge::is_available() ? __( 'HTL Clear All Cache is active on this site.', 'htl-database-cleaner' ) : __( 'HTL Clear All Cache is not active on this site, so this has no effect right now.', 'htl-database-cleaner' ) ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="htldbc-panel__title"><?php esc_html_e( 'Activity log', 'htl-database-cleaner' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="htldbc-log-limit"><?php esc_html_e( 'Entries to keep', 'htl-database-cleaner' ); ?></label></th>
				<td>
					<input type="number" id="htldbc-log-limit" class="small-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[log_limit]" value="<?php echo esc_attr( (string) $htldbc_settings['log_limit'] ); ?>" min="<?php echo esc_attr( (string) $htldbc_ranges['log_limit'][0] ); ?>" max="<?php echo esc_attr( (string) $htldbc_ranges['log_limit'][1] ); ?>" step="1" aria-describedby="htldbc-log-limit-help">
					<p class="description" id="htldbc-log-limit-help">
						<?php
						/* translators: 1: Minimum, 2: Maximum. */
						echo esc_html( sprintf( __( 'Between %1$s and %2$s. Older entries are removed automatically.', 'htl-database-cleaner' ), number_format_i18n( $htldbc_ranges['log_limit'][0] ), number_format_i18n( $htldbc_ranges['log_limit'][1] ) ) );
						?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save settings', 'htl-database-cleaner' ) ); ?>
	</form>

	<section class="htldbc-panel">
		<h2 class="htldbc-panel__title"><?php esc_html_e( 'About your data', 'htl-database-cleaner' ); ?></h2>
		<ul class="htldbc-checklist">
			<li><?php esc_html_e( 'Nothing is deleted automatically unless you switch on automatic cleaning above — and even then only the recommended items.', 'htl-database-cleaner' ); ?></li>
			<li><?php esc_html_e( 'The plugin sends no data anywhere and adds nothing to your site’s front end.', 'htl-database-cleaner' ); ?></li>
			<li><?php esc_html_e( 'Deleting the plugin removes its own settings, scan results, log and restore points — nothing else.', 'htl-database-cleaner' ); ?></li>
		</ul>
	</section>
</div>
