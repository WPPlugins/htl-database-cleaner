<?php
/**
 * Review screen: fresh counts and samples, then confirm.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen; the delete form below carries its own nonce.
$htldbc_ids         = $plugin->registry()->filter_ids( isset( $_GET['items'] ) ? wp_unslash( $_GET['items'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it exactly matches a registered item ID.
$htldbc_unconfirmed = ! empty( $_GET['unconfirm'] );
// phpcs:enable

$htldbc_rows  = array();
$htldbc_total = 0;

foreach ( $htldbc_ids as $htldbc_id ) {
	$htldbc_item = $plugin->registry()->get( $htldbc_id );
	$htldbc_cnt  = $htldbc_item->count();

	$htldbc_rows[ $htldbc_id ] = array(
		'item'  => $htldbc_item,
		'count' => $htldbc_cnt,
	);

	$htldbc_total += $htldbc_cnt;
}

$htldbc_back = $admin->page_url( Admin::PAGE_DASHBOARD );
?>
<div class="wrap htldbc-wrap" data-htldbc-page="review">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_DASHBOARD ) ); ?>

	<p class="htldbc-back"><a href="<?php echo esc_url( $htldbc_back ); ?>">&larr; <?php esc_html_e( 'Back to the dashboard', 'htl-database-cleaner' ); ?></a></p>

	<?php if ( empty( $htldbc_ids ) ) : ?>
		<div class="htldbc-panel htldbc-empty">
			<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<h2 class="htldbc-panel__title"><?php esc_html_e( 'Nothing selected', 'htl-database-cleaner' ); ?></h2>
			<p class="htldbc-panel__text"><?php esc_html_e( 'Go back and tick at least one item to review it.', 'htl-database-cleaner' ); ?></p>
		</div>
	<?php else : ?>
		<section class="htldbc-hero">
			<h2 class="htldbc-hero__title"><?php esc_html_e( 'Review before deleting', 'htl-database-cleaner' ); ?></h2>
			<p class="htldbc-hero__text">
				<?php
				echo esc_html(
					$htldbc_total > 0
						/* translators: %s: Number of rows. */
						? sprintf( _n( 'These counts were taken just now. %s row will be permanently removed. Open each section to see examples.', 'These counts were taken just now. %s rows will be permanently removed. Open each section to see examples.', $htldbc_total, 'htl-database-cleaner' ), number_format_i18n( $htldbc_total ) )
						: __( 'These counts were taken just now. There is nothing left to remove in the selected items.', 'htl-database-cleaner' )
				);
				?>
			</p>
		</section>

		<div class="htldbc-review">
			<?php foreach ( $htldbc_rows as $htldbc_id => $htldbc_row ) : ?>
				<details class="htldbc-review__item"<?php echo 1 === count( $htldbc_rows ) ? ' open' : ''; ?>>
					<summary>
						<span class="htldbc-review__label"><?php echo esc_html( $htldbc_row['item']->label() ); ?></span>
						<?php if ( 'review' === $htldbc_row['item']->risk() ) : ?>
							<span class="htldbc-badge htldbc-badge--warning"><?php esc_html_e( 'Check first', 'htl-database-cleaner' ); ?></span>
						<?php endif; ?>
						<span class="htldbc-count<?php echo $htldbc_row['count'] > 0 ? ' has-rows' : ''; ?>"><?php echo esc_html( number_format_i18n( $htldbc_row['count'] ) ); ?></span>
					</summary>
					<div class="htldbc-review__body">
						<p class="htldbc-muted"><?php echo esc_html( $htldbc_row['item']->description() ); ?></p>
						<?php
						$admin->render_partial(
							'preview',
							array(
								'item'  => $htldbc_row['item'],
								'count' => $htldbc_row['count'],
								'limit' => 20,
							)
						);
						?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>

		<?php if ( $htldbc_total > 0 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="htldbc-confirm" data-htldbc-confirm-form data-htldbc-busy>
				<input type="hidden" name="action" value="htldbc_clean">
				<?php wp_nonce_field( Actions::NONCE_CLEAN ); ?>
				<?php foreach ( $htldbc_ids as $htldbc_id ) : ?>
					<input type="hidden" name="items[]" value="<?php echo esc_attr( $htldbc_id ); ?>">
				<?php endforeach; ?>

				<?php $htldbc_undo_days = $plugin->restore_points()->keep_days(); ?>
				<?php if ( $htldbc_undo_days > 0 ) : ?>
					<div class="htldbc-confirm__warning htldbc-confirm__warning--safe">
						<span class="dashicons dashicons-backup" aria-hidden="true"></span>
						<div>
							<p class="htldbc-confirm__title">
								<?php
								/* translators: %s: Number of days. */
								echo esc_html( sprintf( _n( 'You can undo this for %s day', 'You can undo this for %s days', $htldbc_undo_days, 'htl-database-cleaner' ), number_format_i18n( $htldbc_undo_days ) ) );
								?>
							</p>
							<p><?php esc_html_e( 'A restore point with an exact copy of every row is saved before anything is deleted. Undo it from the result message or the Activity log. Data that other plugins remove on their own when content is deleted is not part of the restore point, so a regular backup is still a good idea.', 'htl-database-cleaner' ); ?></p>
						</div>
					</div>
				<?php else : ?>
					<div class="htldbc-confirm__warning">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<div>
							<p class="htldbc-confirm__title"><?php esc_html_e( 'Deleted data cannot be restored', 'htl-database-cleaner' ); ?></p>
							<p><?php esc_html_e( 'Restore points are switched off in Settings, so no copy is kept. If you are not sure, make a backup with your host or a backup plugin first.', 'htl-database-cleaner' ); ?></p>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $htldbc_unconfirmed ) : ?>
					<p class="htldbc-field-error" role="alert"><?php esc_html_e( 'Please tick the box below to confirm.', 'htl-database-cleaner' ); ?></p>
				<?php endif; ?>

				<label class="htldbc-confirm__check">
					<input type="checkbox" name="confirm" value="1" required data-htldbc-confirm>
					<?php
					if ( $htldbc_undo_days > 0 ) {
						esc_html_e( 'I understand that the rows listed above will be removed from my database.', 'htl-database-cleaner' );
					} else {
						esc_html_e( 'I understand that this permanently deletes the rows listed above, and I have a recent backup.', 'htl-database-cleaner' );
					}
					?>
				</label>

				<div class="htldbc-confirm__actions">
					<button type="submit" class="button button-primary button-large htldbc-button-danger" data-htldbc-delete>
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
						<?php
						/* translators: %s: Number of rows. */
						echo esc_html( sprintf( _n( 'Permanently delete %s row', 'Permanently delete %s rows', $htldbc_total, 'htl-database-cleaner' ), number_format_i18n( $htldbc_total ) ) );
						?>
					</button>
					<a class="button button-large" href="<?php echo esc_url( $htldbc_back ); ?>"><?php esc_html_e( 'Cancel', 'htl-database-cleaner' ); ?></a>
				</div>
			</form>
		<?php else : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( $htldbc_back ); ?>"><?php esc_html_e( 'Back to the dashboard', 'htl-database-cleaner' ); ?></a></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
