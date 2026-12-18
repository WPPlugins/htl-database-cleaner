<?php
/**
 * Dashboard: overview and the list of clutter.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Items\Registry;
use HTL_DB_Cleaner\Scanner;
use HTL_DB_Cleaner\Tables;

defined( 'ABSPATH' ) || exit;

$htldbc_result    = $admin->pull_result();
$htldbc_scan      = $plugin->scanner()->get();
$htldbc_total     = Scanner::total( $htldbc_scan );
$htldbc_tables    = Tables::totals( $plugin->tables()->all() );
$htldbc_autoload  = $plugin->autoload()->totals();
$htldbc_keep_days = $plugin->settings()->get( 'keep_days' );
$htldbc_items     = $plugin->registry()->all();
$htldbc_log       = array_slice( $plugin->logger()->all(), 0, 5 );
$htldbc_auto_tone = $htldbc_autoload['size'] >= $htldbc_autoload['limit'] ? 'error' : ( $htldbc_autoload['size'] >= 0.7 * $htldbc_autoload['limit'] ? 'warning' : 'success' );
$htldbc_with_rows = count( array_filter( $htldbc_scan['counts'] ) );
?>
<div class="wrap htldbc-wrap" data-htldbc-page="dashboard">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_DASHBOARD ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<div class="htldbc-stats">
		<div class="htldbc-stat">
			<span class="htldbc-stat__icon dashicons dashicons-database" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Database size', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( $htldbc_tables['size'] ) ); ?></p>
			<p class="htldbc-stat__note">
				<?php
				/* translators: %s: Number of tables. */
				echo esc_html( sprintf( _n( '%s table on this site', '%s tables on this site', $htldbc_tables['count'], 'htl-database-cleaner' ), number_format_i18n( $htldbc_tables['count'] ) ) );
				?>
			</p>
		</div>
		<div class="htldbc-stat<?php echo $htldbc_total > 0 ? ' htldbc-stat--accent' : ''; ?>">
			<span class="htldbc-stat__icon dashicons dashicons-trash" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Clutter found', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( number_format_i18n( $htldbc_total ) ); ?></p>
			<p class="htldbc-stat__note">
				<?php
				echo esc_html(
					$htldbc_total > 0
						/* translators: %s: Number of categories. */
						? sprintf( _n( 'rows in %s category', 'rows in %s categories', $htldbc_with_rows, 'htl-database-cleaner' ), number_format_i18n( $htldbc_with_rows ) )
						: __( 'Your database is clean', 'htl-database-cleaner' )
				);
				?>
			</p>
		</div>
		<div class="htldbc-stat">
			<span class="htldbc-stat__icon dashicons dashicons-performance" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Free space in tables', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( $htldbc_tables['free'] ) ); ?></p>
			<p class="htldbc-stat__note"><a href="<?php echo esc_url( $admin->page_url( Admin::PAGE_TABLES ) ); ?>"><?php esc_html_e( 'Optimize tables', 'htl-database-cleaner' ); ?></a></p>
		</div>
		<div class="htldbc-stat htldbc-stat--<?php echo esc_attr( $htldbc_auto_tone ); ?>">
			<span class="htldbc-stat__icon dashicons dashicons-admin-settings" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Autoloaded options', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( $htldbc_autoload['size'] ) ); ?></p>
			<p class="htldbc-stat__note"><a href="<?php echo esc_url( $admin->page_url( Admin::PAGE_AUTOLOAD ) ); ?>"><?php esc_html_e( 'View report', 'htl-database-cleaner' ); ?></a></p>
		</div>
	</div>

	<div class="htldbc-layout">
		<section class="htldbc-panel htldbc-panel--flush" aria-labelledby="htldbc-clutter-title">
			<div class="htldbc-panel__head">
				<div>
					<h2 id="htldbc-clutter-title" class="htldbc-panel__title"><?php esc_html_e( 'Database clutter', 'htl-database-cleaner' ); ?></h2>
					<p class="htldbc-panel__text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: Relative time, e.g. "5 mins ago". */
								__( 'Counted %s. Select what to remove — you will see a preview and confirm before anything is deleted.', 'htl-database-cleaner' ),
								$admin->time_ago( (int) $htldbc_scan['time'] )
							)
						);
						?>
					</p>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy>
					<input type="hidden" name="action" value="htldbc_scan">
					<?php wp_nonce_field( Actions::NONCE_SCAN ); ?>
					<button type="submit" class="button">
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<?php esc_html_e( 'Scan again', 'htl-database-cleaner' ); ?>
					</button>
				</form>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="htldbc-clutter-form" data-htldbc-select-form>
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_DASHBOARD ); ?>">
				<input type="hidden" name="view" value="review">

				<table class="htldbc-clutter">
					<?php foreach ( Registry::groups() as $htldbc_group => $htldbc_group_label ) : ?>
						<?php
						$htldbc_group_items = array_filter(
							$htldbc_items,
							static function ( $item ) use ( $htldbc_group ) {
								return $item->group() === $htldbc_group;
							}
						);
						if ( empty( $htldbc_group_items ) ) {
							continue;
						}
						?>
						<tbody>
							<tr class="htldbc-clutter__group">
								<th colspan="4" scope="colgroup"><?php echo esc_html( $htldbc_group_label ); ?></th>
							</tr>
							<?php foreach ( $htldbc_group_items as $htldbc_id => $htldbc_item ) : ?>
								<?php
								$htldbc_count = isset( $htldbc_scan['counts'][ $htldbc_id ] ) ? (int) $htldbc_scan['counts'][ $htldbc_id ] : 0;
								$htldbc_field = 'htldbc-item-' . $htldbc_id;
								?>
								<tr class="htldbc-clutter__row<?php echo 0 === $htldbc_count ? ' is-empty' : ''; ?>">
									<td class="htldbc-clutter__check">
										<input type="checkbox" id="<?php echo esc_attr( $htldbc_field ); ?>" name="items[]" value="<?php echo esc_attr( $htldbc_id ); ?>" data-risk="<?php echo esc_attr( $htldbc_item->risk() ); ?>"<?php checked( $htldbc_count > 0 && 'safe' === $htldbc_item->risk() ); ?><?php disabled( 0 === $htldbc_count ); ?>>
									</td>
									<td class="htldbc-clutter__main">
										<label for="<?php echo esc_attr( $htldbc_field ); ?>" class="htldbc-clutter__label"><?php echo esc_html( $htldbc_item->label() ); ?></label>
										<?php if ( 'review' === $htldbc_item->risk() ) : ?>
											<span class="htldbc-badge htldbc-badge--warning"><?php esc_html_e( 'Check first', 'htl-database-cleaner' ); ?></span>
										<?php endif; ?>
										<?php if ( $htldbc_item->uses_age() && $htldbc_keep_days > 0 ) : ?>
											<span class="htldbc-badge htldbc-badge--neutral">
												<?php
												/* translators: %s: Number of days. */
												echo esc_html( sprintf( _n( 'Older than %s day', 'Older than %s days', $htldbc_keep_days, 'htl-database-cleaner' ), number_format_i18n( $htldbc_keep_days ) ) );
												?>
											</span>
										<?php endif; ?>
										<p class="htldbc-clutter__desc"><?php echo esc_html( $htldbc_item->description() ); ?></p>
									</td>
									<td class="htldbc-clutter__count">
										<span class="htldbc-count<?php echo $htldbc_count > 0 ? ' has-rows' : ''; ?>"><?php echo esc_html( number_format_i18n( $htldbc_count ) ); ?></span>
									</td>
									<td class="htldbc-clutter__action">
										<?php if ( $htldbc_count > 0 ) : ?>
											<a class="button button-small" href="
											<?php
											echo esc_url(
												$admin->page_url(
													Admin::PAGE_DASHBOARD,
													array(
														'view' => 'review',
														'items' => array( $htldbc_id ),
													)
												)
											);
											?>
																					" data-htldbc-preview="<?php echo esc_attr( $htldbc_id ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Item name. */ __( 'Preview %s', 'htl-database-cleaner' ), $htldbc_item->label() ) ); ?>"><?php esc_html_e( 'Preview', 'htl-database-cleaner' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					<?php endforeach; ?>
				</table>

				<div class="htldbc-panel__foot">
					<div class="htldbc-select-links htldbc-js-only">
						<button type="button" class="button-link" data-htldbc-select="safe"><?php esc_html_e( 'Select recommended', 'htl-database-cleaner' ); ?></button>
						<span aria-hidden="true">·</span>
						<button type="button" class="button-link" data-htldbc-select="all"><?php esc_html_e( 'Select all', 'htl-database-cleaner' ); ?></button>
						<span aria-hidden="true">·</span>
						<button type="button" class="button-link" data-htldbc-select="none"><?php esc_html_e( 'Clear selection', 'htl-database-cleaner' ); ?></button>
					</div>
					<button type="submit" class="button button-primary button-large" data-htldbc-submit<?php disabled( 0 === $htldbc_total ); ?>>
						<?php esc_html_e( 'Review & clean selected', 'htl-database-cleaner' ); ?>
					</button>
				</div>
			</form>
		</section>

		<aside class="htldbc-aside">
			<section class="htldbc-panel">
				<h2 class="htldbc-panel__title"><?php esc_html_e( 'Recent activity', 'htl-database-cleaner' ); ?></h2>
				<?php if ( empty( $htldbc_log ) ) : ?>
					<p class="htldbc-panel__text"><?php esc_html_e( 'No cleanups yet. Your first cleanup will be listed here.', 'htl-database-cleaner' ); ?></p>
				<?php else : ?>
					<ul class="htldbc-activity">
						<?php foreach ( $htldbc_log as $htldbc_entry ) : ?>
							<li>
								<span class="htldbc-dot htldbc-dot--<?php echo esc_attr( $admin->status_tone( (string) $htldbc_entry['status'] ) ); ?>" aria-hidden="true"></span>
								<div>
									<strong>
										<?php
										if ( 'restore' === $htldbc_entry['type'] ) {
											/* translators: %s: Number of rows. */
											echo esc_html( sprintf( _n( 'Undo: %s row put back', 'Undo: %s rows put back', (int) $htldbc_entry['restored'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['restored'] ) ) );
										} elseif ( 'leftovers' === $htldbc_entry['type'] ) {
											/* translators: %s: Number of items. */
											echo esc_html( sprintf( _n( '%s plugin leftover removed', '%s plugin leftovers removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
										} elseif ( 'media' === $htldbc_entry['type'] ) {
											/* translators: %s: Number of images. */
											echo esc_html( sprintf( _n( '%s unused image removed', '%s unused images removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
										} elseif ( 'optimize' === $htldbc_entry['type'] ) {
											/* translators: %s: Number of tables. */
											echo esc_html( sprintf( _n( '%s table optimized', '%s tables optimized', count( (array) $htldbc_entry['items'] ), 'htl-database-cleaner' ), number_format_i18n( count( (array) $htldbc_entry['items'] ) ) ) );
										} else {
											/* translators: %s: Number of rows. */
											echo esc_html( sprintf( _n( '%s row removed', '%s rows removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
										}
										?>
									</strong>
									<span class="htldbc-muted htldbc-block"><?php echo esc_html( ( 'schedule' === ( $htldbc_entry['trigger'] ?? '' ) ? __( 'Automatic', 'htl-database-cleaner' ) . ' · ' : '' ) . $admin->status_label( (string) $htldbc_entry['status'] ) . ' · ' . $admin->time_ago( (int) $htldbc_entry['time'] ) ); ?></span>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
					<p><a href="<?php echo esc_url( $admin->page_url( Admin::PAGE_LOGS ) ); ?>"><?php esc_html_e( 'View full activity log', 'htl-database-cleaner' ); ?></a></p>
				<?php endif; ?>
			</section>

			<section class="htldbc-panel htldbc-panel--tip">
				<h2 class="htldbc-panel__title">
					<span class="dashicons dashicons-shield" aria-hidden="true"></span>
					<?php esc_html_e( 'Safety first', 'htl-database-cleaner' ); ?>
				</h2>
				<ul class="htldbc-checklist">
					<li>
						<?php
						$htldbc_undo_days = $plugin->restore_points()->keep_days();
						if ( $htldbc_undo_days > 0 ) {
							/* translators: %s: Number of days. */
							echo esc_html( sprintf( _n( 'Every cleanup can be undone for %s day.', 'Every cleanup can be undone for %s days.', $htldbc_undo_days, 'htl-database-cleaner' ), number_format_i18n( $htldbc_undo_days ) ) );
						} else {
							esc_html_e( 'Make a backup before your first cleanup.', 'htl-database-cleaner' );
						}
						?>
					</li>
					<li><?php esc_html_e( 'Items marked “Check first” are not selected for you.', 'htl-database-cleaner' ); ?></li>
					<li><?php esc_html_e( 'Posts and comments are deleted through WordPress, so other plugins are informed.', 'htl-database-cleaner' ); ?></li>
					<li>
						<?php
						if ( $htldbc_keep_days > 0 ) {
							/* translators: %s: Number of days. */
							echo esc_html( sprintf( _n( 'Content from the last %s day is kept.', 'Content from the last %s days is kept.', $htldbc_keep_days, 'htl-database-cleaner' ), number_format_i18n( $htldbc_keep_days ) ) );
						} else {
							esc_html_e( 'No recent content is kept (change this in Settings).', 'htl-database-cleaner' );
						}
						?>
					</li>
				</ul>
			</section>
		</aside>
	</div>

	<dialog class="htldbc-modal" data-htldbc-modal aria-labelledby="htldbc-modal-title">
		<div class="htldbc-modal__head">
			<h2 id="htldbc-modal-title" class="htldbc-modal__title"></h2>
			<button type="button" class="htldbc-modal__close" data-htldbc-close aria-label="<?php esc_attr_e( 'Close', 'htl-database-cleaner' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
		</div>
		<div class="htldbc-modal__body" data-htldbc-modal-body aria-live="polite"></div>
		<div class="htldbc-modal__foot">
			<p class="htldbc-muted"><?php esc_html_e( 'This is a preview only. Nothing has been deleted.', 'htl-database-cleaner' ); ?></p>
			<button type="button" class="button" data-htldbc-close><?php esc_html_e( 'Close', 'htl-database-cleaner' ); ?></button>
		</div>
	</dialog>
</div>
