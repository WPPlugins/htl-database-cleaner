<?php
/**
 * Unused images: scan, list, review and delete.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Media_Scan;

defined( 'ABSPATH' ) || exit;

$htldbc_result = $admin->pull_result();
$htldbc_state  = $plugin->media_scan()->state();
$htldbc_unused = isset( $htldbc_state['unused'] ) ? array_map( 'intval', (array) $htldbc_state['unused'] ) : array();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen; the delete form carries its own nonce.
$htldbc_review      = isset( $_GET['view'] ) && 'review' === $_GET['view'];
$htldbc_selected    = $htldbc_review && isset( $_GET['ids'] ) ? $plugin->media_cleaner()->filter_ids( wp_unslash( $_GET['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only if it is an ID from the last scan.
$htldbc_unconfirmed = ! empty( $_GET['unconfirm'] );
// phpcs:enable

$htldbc_scan_form = static function ( string $label, bool $primary, bool $start, bool $auto = false ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy<?php echo $auto ? ' data-htldbc-autosubmit' : ''; ?>>
		<input type="hidden" name="action" value="htldbc_media_scan">
		<input type="hidden" name="start" value="<?php echo $start ? '1' : '0'; ?>">
		<?php wp_nonce_field( Actions::NONCE_MEDIA_SCAN ); ?>
		<button type="submit" class="button<?php echo $primary ? ' button-primary' : ''; ?>">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<?php echo esc_html( $label ); ?>
		</button>
	</form>
	<?php
};
?>
<div class="wrap htldbc-wrap" data-htldbc-page="media">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_MEDIA ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<?php if ( $htldbc_review ) : ?>
		<p class="htldbc-back"><a href="<?php echo esc_url( $admin->page_url( Admin::PAGE_MEDIA ) ); ?>">&larr; <?php esc_html_e( 'Back to unused images', 'htl-database-cleaner' ); ?></a></p>

		<?php if ( empty( $htldbc_selected ) ) : ?>
			<div class="htldbc-panel htldbc-empty">
				<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
				<h2 class="htldbc-panel__title"><?php esc_html_e( 'Nothing selected', 'htl-database-cleaner' ); ?></h2>
				<p class="htldbc-panel__text"><?php esc_html_e( 'Go back and tick the images you want to remove.', 'htl-database-cleaner' ); ?></p>
			</div>
		<?php else : ?>
			<?php
			$htldbc_bytes = 0;
			foreach ( $htldbc_selected as $htldbc_id ) {
				$htldbc_bytes += Media_Scan::bytes( $htldbc_id );
			}
			?>
			<section class="htldbc-hero">
				<h2 class="htldbc-hero__title"><?php esc_html_e( 'Review before deleting', 'htl-database-cleaner' ); ?></h2>
				<p class="htldbc-hero__text">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: Number of images, 2: Size. */
							_n( '%1$s image with all its sizes (%2$s) will be removed from the Media Library and the server. Each image is checked once more right before it is deleted.', '%1$s images with all their sizes (%2$s) will be removed from the Media Library and the server. Each image is checked once more right before it is deleted.', count( $htldbc_selected ), 'htl-database-cleaner' ),
							number_format_i18n( count( $htldbc_selected ) ),
							$admin->bytes( $htldbc_bytes )
						)
					);
					?>
				</p>
			</section>

			<div class="htldbc-media-grid htldbc-media-grid--review">
				<?php foreach ( $htldbc_selected as $htldbc_id ) : ?>
					<?php $admin->render_partial( 'media-card', array( 'id' => $htldbc_id ) ); ?>
				<?php endforeach; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="htldbc-confirm" data-htldbc-confirm-form data-htldbc-busy>
				<input type="hidden" name="action" value="htldbc_media_delete">
				<?php wp_nonce_field( Actions::NONCE_MEDIA_DELETE ); ?>
				<?php foreach ( $htldbc_selected as $htldbc_id ) : ?>
					<input type="hidden" name="ids[]" value="<?php echo esc_attr( (string) $htldbc_id ); ?>">
				<?php endforeach; ?>

				<?php $htldbc_undo_days = $plugin->restore_points()->keep_days(); ?>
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
							<p><?php esc_html_e( 'Copies of the files (all sizes) and their Media Library details are kept in a private folder, so Undo brings everything back. Images that your theme or a plugin uses only inside its own files cannot be detected — if one is missing later, simply undo.', 'htl-database-cleaner' ); ?></p>
						<?php else : ?>
							<p class="htldbc-confirm__title"><?php esc_html_e( 'Deleted images cannot be restored', 'htl-database-cleaner' ); ?></p>
							<p><?php esc_html_e( 'Restore points are switched off in Settings, so no copy is kept. Make a backup of your uploads folder first.', 'htl-database-cleaner' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( $htldbc_unconfirmed ) : ?>
					<p class="htldbc-field-error" role="alert"><?php esc_html_e( 'Please tick the box below to confirm.', 'htl-database-cleaner' ); ?></p>
				<?php endif; ?>

				<label class="htldbc-confirm__check">
					<input type="checkbox" name="confirm" value="1" required data-htldbc-confirm>
					<?php esc_html_e( 'I understand that these images will be removed from my Media Library and server.', 'htl-database-cleaner' ); ?>
				</label>

				<div class="htldbc-confirm__actions">
					<button type="submit" class="button button-primary button-large htldbc-button-danger" data-htldbc-delete>
						<span class="dashicons dashicons-trash" aria-hidden="true"></span>
						<?php
						/* translators: %s: Number of images. */
						echo esc_html( sprintf( _n( 'Delete %s image', 'Delete %s images', count( $htldbc_selected ), 'htl-database-cleaner' ), number_format_i18n( count( $htldbc_selected ) ) ) );
						?>
					</button>
					<a class="button button-large" href="<?php echo esc_url( $admin->page_url( Admin::PAGE_MEDIA ) ); ?>"><?php esc_html_e( 'Cancel', 'htl-database-cleaner' ); ?></a>
				</div>
			</form>
		<?php endif; ?>

	<?php elseif ( 'running' === $htldbc_state['status'] ) : ?>
		<section class="htldbc-panel htldbc-scan-progress">
			<h2 class="htldbc-panel__title"><?php esc_html_e( 'Scanning your site for image use…', 'htl-database-cleaner' ); ?></h2>
			<?php
			$htldbc_phases = array(
				'posts'    => __( 'Reading posts and pages', 'htl-database-cleaner' ),
				'postmeta' => __( 'Reading featured images, galleries and custom fields', 'htl-database-cleaner' ),
				'termmeta' => __( 'Reading category and tag images', 'htl-database-cleaner' ),
				'options'  => __( 'Reading logo, theme and widget settings', 'htl-database-cleaner' ),
				'evaluate' => __( 'Checking every image', 'htl-database-cleaner' ),
			);
			$htldbc_pct    = Media_Scan::progress( $htldbc_state );
			?>
			<p class="htldbc-panel__text"><?php echo esc_html( $htldbc_phases[ $htldbc_state['phase'] ] ?? '' ); ?></p>
			<div class="htldbc-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $htldbc_pct ); ?>">
				<span class="htldbc-meter__bar htldbc-meter__bar--accent" style="width: <?php echo esc_attr( (string) $htldbc_pct ); ?>%"></span>
			</div>
			<p class="htldbc-muted"><?php esc_html_e( 'Large sites are scanned in steps so your server never times out. This page continues by itself; without JavaScript, click the button.', 'htl-database-cleaner' ); ?></p>
			<?php $htldbc_scan_form( __( 'Continue scanning', 'htl-database-cleaner' ), true, false, true ); ?>
		</section>

	<?php elseif ( 'done' !== $htldbc_state['status'] ) : ?>
		<section class="htldbc-hero">
			<h2 class="htldbc-hero__title"><?php esc_html_e( 'Find images you no longer use', 'htl-database-cleaner' ); ?></h2>
			<p class="htldbc-hero__text"><?php esc_html_e( 'Database Cleaner looks through your posts and pages (including blocks, galleries and page builders), featured images, product galleries, custom fields, category images, your logo, site icon, theme and widget settings. An image counts as unused only if it is found nowhere. Images uploaded in the last few days are skipped.', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-hero__cta"><?php $htldbc_scan_form( __( 'Scan media library', 'htl-database-cleaner' ), true, true ); ?></p>
		</section>

	<?php else : ?>
		<div class="htldbc-stats htldbc-stats--3">
			<div class="htldbc-stat">
				<span class="htldbc-stat__icon dashicons dashicons-format-gallery" aria-hidden="true"></span>
				<p class="htldbc-stat__label"><?php esc_html_e( 'Images checked', 'htl-database-cleaner' ); ?></p>
				<p class="htldbc-stat__value"><?php echo esc_html( number_format_i18n( (int) $htldbc_state['checked'] ) ); ?></p>
				<p class="htldbc-stat__note">
					<?php
					/* translators: %s: Relative time. */
					echo esc_html( sprintf( __( 'Scanned %s', 'htl-database-cleaner' ), $admin->time_ago( (int) $htldbc_state['finished'] ) ) );
					?>
				</p>
			</div>
			<div class="htldbc-stat<?php echo $htldbc_unused ? ' htldbc-stat--accent' : ''; ?>">
				<span class="htldbc-stat__icon dashicons dashicons-format-image" aria-hidden="true"></span>
				<p class="htldbc-stat__label"><?php esc_html_e( 'Unused images', 'htl-database-cleaner' ); ?></p>
				<p class="htldbc-stat__value"><?php echo esc_html( number_format_i18n( count( $htldbc_unused ) ) ); ?></p>
			</div>
			<div class="htldbc-stat">
				<span class="htldbc-stat__icon dashicons dashicons-cloud" aria-hidden="true"></span>
				<p class="htldbc-stat__label"><?php esc_html_e( 'Space they use', 'htl-database-cleaner' ); ?></p>
				<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( (int) $htldbc_state['bytes'] ) ); ?></p>
			</div>
		</div>

		<section class="htldbc-panel htldbc-panel--flush">
			<div class="htldbc-panel__head">
				<div>
					<h2 class="htldbc-panel__title"><?php esc_html_e( 'Unused images', 'htl-database-cleaner' ); ?></h2>
					<p class="htldbc-panel__text"><?php esc_html_e( 'Look through the list and tick what you want to remove. “Uploaded to” only means where the image was uploaded — it is not used there.', 'htl-database-cleaner' ); ?></p>
				</div>
				<?php $htldbc_scan_form( __( 'Scan again', 'htl-database-cleaner' ), false, true ); ?>
			</div>

			<?php if ( empty( $htldbc_unused ) ) : ?>
				<div class="htldbc-empty">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<p class="htldbc-panel__text"><?php esc_html_e( 'Every image in your Media Library is in use. Nothing to clean.', 'htl-database-cleaner' ); ?></p>
				</div>
			<?php else : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-htldbc-select-form>
					<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE_MEDIA ); ?>">
					<input type="hidden" name="view" value="review">
					<div class="htldbc-media-grid">
						<?php foreach ( array_slice( $htldbc_unused, 0, 500 ) as $htldbc_id ) : ?>
							<?php
							$admin->render_partial(
								'media-card',
								array(
									'id'       => $htldbc_id,
									'checkbox' => true,
								)
							);
							?>
						<?php endforeach; ?>
					</div>
					<?php if ( count( $htldbc_unused ) > 500 ) : ?>
						<p class="htldbc-footnote htldbc-media-more"><?php esc_html_e( 'Showing the first 500. Remove these first; the rest appear after that.', 'htl-database-cleaner' ); ?></p>
					<?php endif; ?>
					<div class="htldbc-panel__foot">
						<div class="htldbc-select-links htldbc-js-only">
							<button type="button" class="button-link" data-htldbc-select="all"><?php esc_html_e( 'Select all', 'htl-database-cleaner' ); ?></button>
							<span aria-hidden="true">·</span>
							<button type="button" class="button-link" data-htldbc-select="none"><?php esc_html_e( 'Clear selection', 'htl-database-cleaner' ); ?></button>
						</div>
						<button type="submit" class="button button-primary button-large" data-htldbc-submit data-htldbc-label="images"><?php esc_html_e( 'Review & delete selected', 'htl-database-cleaner' ); ?></button>
					</div>
				</form>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
