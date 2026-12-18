<?php
/**
 * Plugin leftovers: list, review and remove.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;

defined( 'ABSPATH' ) || exit;

$htldbc_result = $admin->pull_result();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen; the remove form carries its own nonce.
$htldbc_review      = isset( $_GET['view'] ) && 'review' === $_GET['view'];
$htldbc_unconfirmed = ! empty( $_GET['unconfirm'] );
$htldbc_items       = $htldbc_review
	? $plugin->leftovers()->filter(
		array(
			'options' => isset( $_GET['options'] ) ? wp_unslash( $_GET['options'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it matches a found leftover.
			'cron'    => isset( $_GET['cron'] ) ? wp_unslash( $_GET['cron'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it matches a found leftover.
			'tables'  => isset( $_GET['tables'] ) ? wp_unslash( $_GET['tables'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it matches a found leftover.
		)
	)
	: $plugin->leftovers()->find();
// phpcs:enable

$htldbc_total    = count( $htldbc_items['options'] ) + count( $htldbc_items['cron'] ) + count( $htldbc_items['tables'] );
$htldbc_sections = array(
	'options' => array(
		'title' => __( 'Plugin settings', 'htl-database-cleaner' ),
		'text'  => __( 'Settings saved by plugins that are not active. Only settings that can be matched to a plugin are listed.', 'htl-database-cleaner' ),
		'icon'  => 'dashicons-admin-settings',
	),
	'cron'    => array(
		'title' => __( 'Scheduled tasks', 'htl-database-cleaner' ),
		'text'  => __( 'Tasks WordPress keeps trying to run although no active plugin handles them any more.', 'htl-database-cleaner' ),
		'icon'  => 'dashicons-clock',
	),
	'tables'  => array(
		'title' => __( 'Database tables', 'htl-database-cleaner' ),
		'text'  => __( 'Tables created by plugins that are not active. They are listed for information only and are never removed here — if you are sure, remove them with your host\'s database tool after a backup.', 'htl-database-cleaner' ),
		'icon'  => 'dashicons-editor-table',
	),
);
?>
<div class="wrap htldbc-wrap" data-htldbc-page="leftovers">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_LEFTOVERS ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<?php if ( $htldbc_review ) : ?>
		<p class="htldbc-back"><a href="<?php echo esc_url( $admin->page_url( Admin::PAGE_LEFTOVERS ) ); ?>">&larr; <?php esc_html_e( 'Back to plugin leftovers', 'htl-database-cleaner' ); ?></a></p>
	<?php else : ?>
		<section class="htldbc-hero">
			<h2 class="htldbc-hero__title"><?php esc_html_e( 'What deleted and inactive plugins left behind', 'htl-database-cleaner' ); ?></h2>
			<p class="htldbc-hero__text"><?php esc_html_e( 'Many plugins keep their settings, tasks and tables after you remove them. Nothing is selected for you: tick only what you are sure about. Items that an active plugin might still use, shared libraries and anything that cannot be matched to a plugin are never listed. Every removal can be undone.', 'htl-database-cleaner' ); ?></p>
		</section>
	<?php endif; ?>

	<?php if ( 0 === $htldbc_total ) : ?>
		<div class="htldbc-panel htldbc-empty">
			<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<h2 class="htldbc-panel__title"><?php echo esc_html( $htldbc_review ? __( 'Nothing selected', 'htl-database-cleaner' ) : __( 'No leftovers found', 'htl-database-cleaner' ) ); ?></h2>
			<p class="htldbc-panel__text"><?php echo esc_html( $htldbc_review ? __( 'Go back and tick what you want to remove.', 'htl-database-cleaner' ) : __( 'No settings, scheduled tasks or tables of inactive plugins were found.', 'htl-database-cleaner' ) ); ?></p>
		</div>
	<?php else : ?>
		<form method="<?php echo $htldbc_review ? 'post' : 'get'; ?>" action="<?php echo esc_url( admin_url( $htldbc_review ? 'admin-post.php' : 'admin.php' ) ); ?>" <?php echo $htldbc_review ? 'class="htldbc-leftovers-form" data-htldbc-confirm-form data-htldbc-busy' : 'data-htldbc-select-form'; ?>>
			<?php if ( $htldbc_review ) : ?>
				<input type="hidden" name="action" value="htldbc_leftovers">
				<?php wp_nonce_field( Actions::NONCE_LEFTOVERS ); ?>
			<?php else : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_LEFTOVERS ); ?>">
				<input type="hidden" name="view" value="review">
			<?php endif; ?>

			<?php foreach ( $htldbc_sections as $htldbc_kind => $htldbc_section ) : ?>
				<?php
				if ( empty( $htldbc_items[ $htldbc_kind ] ) ) {
					continue;
				}
				?>
				<section class="htldbc-panel htldbc-panel--flush">
					<div class="htldbc-panel__head">
						<div>
							<h2 class="htldbc-panel__title"><span class="dashicons <?php echo esc_attr( $htldbc_section['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $htldbc_section['title'] ); ?> <span class="htldbc-count has-rows"><?php echo esc_html( number_format_i18n( count( $htldbc_items[ $htldbc_kind ] ) ) ); ?></span></h2>
							<p class="htldbc-panel__text"><?php echo esc_html( $htldbc_section['text'] ); ?></p>
						</div>
					</div>
					<div class="htldbc-table-scroll">
						<table class="widefat striped htldbc-leftovers">
							<thead>
								<tr>
									<?php if ( ! $htldbc_review ) : ?>
										<td class="check-column htldbc-tables__check"><span class="screen-reader-text"><?php esc_html_e( 'Select', 'htl-database-cleaner' ); ?></span></td>
									<?php endif; ?>
									<th scope="col"><?php esc_html_e( 'Name', 'htl-database-cleaner' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Probably from', 'htl-database-cleaner' ); ?></th>
									<th scope="col" class="htldbc-num"><?php echo esc_html( 'cron' === $htldbc_kind ? __( 'Next run', 'htl-database-cleaner' ) : __( 'Size', 'htl-database-cleaner' ) ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $htldbc_items[ $htldbc_kind ] as $htldbc_key => $htldbc_item ) : ?>
									<?php
									$htldbc_field = 'htldbc-lo-' . $htldbc_kind . '-' . md5( (string) $htldbc_key );
									$htldbc_known = '' !== $htldbc_item['plugin'];
									$htldbc_pick  = 'tables' !== $htldbc_kind;
									?>
									<tr>
										<?php if ( ! $htldbc_review ) : ?>
											<th scope="row" class="check-column htldbc-tables__check">
												<?php if ( $htldbc_pick ) : ?>
													<input type="checkbox" id="<?php echo esc_attr( $htldbc_field ); ?>" name="<?php echo esc_attr( $htldbc_kind ); ?>[]" value="<?php echo esc_attr( (string) $htldbc_key ); ?>" data-risk="review">
												<?php endif; ?>
											</th>
										<?php else : ?>
											<input type="hidden" name="<?php echo esc_attr( $htldbc_kind ); ?>[]" value="<?php echo esc_attr( (string) $htldbc_key ); ?>">
										<?php endif; ?>
										<td><label for="<?php echo esc_attr( $htldbc_field ); ?>"><code><?php echo esc_html( $htldbc_item['label'] ); ?></code></label></td>
										<td>
											<?php if ( $htldbc_known ) : ?>
												<?php echo esc_html( $htldbc_item['plugin'] ); ?>
												<span class="htldbc-badge htldbc-badge--<?php echo esc_attr( $htldbc_item['installed'] ? 'warning' : 'neutral' ); ?>"><?php echo esc_html( $htldbc_item['installed'] ? __( 'Installed, not active', 'htl-database-cleaner' ) : __( 'Not installed', 'htl-database-cleaner' ) ); ?></span>
											<?php else : ?>
												<span class="htldbc-muted"><?php esc_html_e( 'Unknown plugin — nothing handles this task', 'htl-database-cleaner' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="htldbc-num">
											<?php
											if ( 'cron' === $htldbc_kind ) {
												echo esc_html( $admin->format_time( (int) $htldbc_item['time'] ) );
											} else {
												echo esc_html( $admin->bytes( (int) $htldbc_item['size'] ) );
												if ( 'tables' === $htldbc_kind ) {
													/* translators: %s: Number of rows. */
													echo '<span class="htldbc-muted htldbc-block">' . esc_html( sprintf( _n( '%s row', '%s rows', (int) $htldbc_item['rows'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_item['rows'] ) ) ) . '</span>';
												}
											}
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endforeach; ?>

			<?php if ( $htldbc_review ) : ?>
				<?php $htldbc_undo_days = $plugin->restore_points()->keep_days(); ?>
				<div class="htldbc-confirm">
					<div class="htldbc-confirm__warning<?php echo $htldbc_undo_days > 0 ? ' htldbc-confirm__warning--safe' : ''; ?>">
						<span class="dashicons <?php echo esc_attr( $htldbc_undo_days > 0 ? 'dashicons-backup' : 'dashicons-warning' ); ?>" aria-hidden="true"></span>
						<div>
							<?php if ( $htldbc_undo_days > 0 ) : ?>
								<p class="htldbc-confirm__title">
									<?php
									/* translators: %s: Number of days. */
									echo esc_html( sprintf( _n( 'You can undo this for %s day', 'You can undo this for %s days', $htldbc_undo_days, 'htl-database-cleaner' ), number_format_i18n( $htldbc_undo_days ) ) );
									?>
								</p>
								<p><?php esc_html_e( 'Settings, scheduled tasks and complete tables (structure and every row) are saved first. If you install the plugin again later and miss its old settings, undo this from the Activity log.', 'htl-database-cleaner' ); ?></p>
							<?php else : ?>
								<p class="htldbc-confirm__title"><?php esc_html_e( 'This cannot be undone', 'htl-database-cleaner' ); ?></p>
								<p><?php esc_html_e( 'Restore points are switched off in Settings. Make a database backup first.', 'htl-database-cleaner' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<?php if ( $htldbc_unconfirmed ) : ?>
						<p class="htldbc-field-error" role="alert"><?php esc_html_e( 'Please tick the box below to confirm.', 'htl-database-cleaner' ); ?></p>
					<?php endif; ?>
					<label class="htldbc-confirm__check">
						<input type="checkbox" name="confirm" value="1" required data-htldbc-confirm>
						<?php esc_html_e( 'I understand that the items listed above will be removed.', 'htl-database-cleaner' ); ?>
					</label>
					<div class="htldbc-confirm__actions">
						<button type="submit" class="button button-primary button-large htldbc-button-danger" data-htldbc-delete>
							<span class="dashicons dashicons-trash" aria-hidden="true"></span>
							<?php
							/* translators: %s: Number of items. */
							echo esc_html( sprintf( _n( 'Remove %s item', 'Remove %s items', $htldbc_total, 'htl-database-cleaner' ), number_format_i18n( $htldbc_total ) ) );
							?>
						</button>
						<a class="button button-large" href="<?php echo esc_url( $admin->page_url( Admin::PAGE_LEFTOVERS ) ); ?>"><?php esc_html_e( 'Cancel', 'htl-database-cleaner' ); ?></a>
					</div>
				</div>
			<?php else : ?>
				<div class="htldbc-panel htldbc-leftovers-foot">
					<div class="htldbc-select-links htldbc-js-only">
						<button type="button" class="button-link" data-htldbc-select="all"><?php esc_html_e( 'Select all', 'htl-database-cleaner' ); ?></button>
						<span aria-hidden="true">·</span>
						<button type="button" class="button-link" data-htldbc-select="none"><?php esc_html_e( 'Clear selection', 'htl-database-cleaner' ); ?></button>
					</div>
					<button type="submit" class="button button-primary button-large" data-htldbc-submit data-htldbc-label="leftovers"><?php esc_html_e( 'Review & remove selected', 'htl-database-cleaner' ); ?></button>
				</div>
			<?php endif; ?>
		</form>
	<?php endif; ?>
</div>
