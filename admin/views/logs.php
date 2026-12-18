<?php
/**
 * Activity log screen.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;

defined( 'ABSPATH' ) || exit;

$htldbc_result  = $admin->pull_result();
$htldbc_entries = $plugin->logger()->all();
?>
<div class="wrap htldbc-wrap" data-htldbc-page="logs">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_LOGS ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<section class="htldbc-panel htldbc-panel--flush">
		<div class="htldbc-panel__head">
			<div>
				<h2 class="htldbc-panel__title"><?php esc_html_e( 'Activity log', 'htl-database-cleaner' ); ?></h2>
				<p class="htldbc-panel__text">
					<?php
					/* translators: %s: Number of entries kept. */
					echo esc_html( sprintf( __( 'Every cleanup and optimization, newest first. The last %s runs are kept.', 'htl-database-cleaner' ), number_format_i18n( $plugin->settings()->get( 'log_limit' ) ) ) );
					?>
				</p>
			</div>
			<?php if ( $htldbc_entries ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy>
					<input type="hidden" name="action" value="htldbc_clear_log">
					<?php wp_nonce_field( Actions::NONCE_LOG ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Clear log', 'htl-database-cleaner' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<?php if ( empty( $htldbc_entries ) ) : ?>
			<div class="htldbc-empty">
				<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
				<p class="htldbc-panel__text"><?php esc_html_e( 'Nothing here yet. Cleanups and table optimizations will be listed here.', 'htl-database-cleaner' ); ?></p>
			</div>
		<?php else : ?>
			<div class="htldbc-table-scroll">
				<table class="widefat striped htldbc-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Task', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Result', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Details', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'By', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Undo', 'htl-database-cleaner' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $htldbc_entries as $htldbc_entry ) : ?>
							<?php
							$htldbc_is_opt     = 'optimize' === ( $htldbc_entry['type'] ?? '' );
							$htldbc_is_restore = 'restore' === ( $htldbc_entry['type'] ?? '' );
							$htldbc_point_id   = isset( $htldbc_entry['restore']['id'] ) ? (string) $htldbc_entry['restore']['id'] : '';
							$htldbc_point      = '' !== $htldbc_point_id ? $plugin->restore_points()->get( $htldbc_point_id ) : null;
							$htldbc_items      = isset( $htldbc_entry['items'] ) && is_array( $htldbc_entry['items'] ) ? $htldbc_entry['items'] : array();
							?>
							<tr>
								<td>
									<?php echo esc_html( $admin->format_time( (int) $htldbc_entry['time'] ) ); ?>
									<span class="htldbc-muted htldbc-block"><?php echo esc_html( $admin->time_ago( (int) $htldbc_entry['time'] ) ); ?></span>
								</td>
								<td>
									<?php
									if ( $htldbc_is_restore ) {
										esc_html_e( 'Undo of a cleanup', 'htl-database-cleaner' );
									} elseif ( 'media' === ( $htldbc_entry['type'] ?? '' ) ) {
										esc_html_e( 'Unused images', 'htl-database-cleaner' );
									} elseif ( 'leftovers' === ( $htldbc_entry['type'] ?? '' ) ) {
										esc_html_e( 'Plugin leftovers', 'htl-database-cleaner' );
									} else {
										echo esc_html( $htldbc_is_opt ? __( 'Table optimization', 'htl-database-cleaner' ) : __( 'Cleanup', 'htl-database-cleaner' ) );
									}
									?>
								</td>
								<td>
									<span class="htldbc-badge htldbc-badge--<?php echo esc_attr( $admin->status_tone( (string) $htldbc_entry['status'] ) ); ?>"><?php echo esc_html( $admin->status_label( (string) $htldbc_entry['status'] ) ); ?></span>
								</td>
								<td>
									<details class="htldbc-log__details">
										<summary>
											<?php
											if ( $htldbc_is_restore ) {
												/* translators: %s: Number of rows. */
												echo esc_html( sprintf( _n( '%s row put back', '%s rows put back', (int) $htldbc_entry['restored'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['restored'] ) ) );
											} elseif ( 'leftovers' === ( $htldbc_entry['type'] ?? '' ) ) {
												/* translators: %s: Number of items. */
												echo esc_html( sprintf( _n( '%s leftover removed', '%s leftovers removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
											} elseif ( 'media' === ( $htldbc_entry['type'] ?? '' ) ) {
												/* translators: %s: Number of images. */
												echo esc_html( sprintf( _n( '%s image removed', '%s images removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
											} elseif ( $htldbc_is_opt ) {
												/* translators: %s: Number of tables. */
												echo esc_html( sprintf( _n( '%s table', '%s tables', count( $htldbc_items ), 'htl-database-cleaner' ), number_format_i18n( count( $htldbc_items ) ) ) );
											} else {
												/* translators: %s: Number of rows. */
												echo esc_html( sprintf( _n( '%s row removed', '%s rows removed', (int) $htldbc_entry['deleted'], 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['deleted'] ) ) );
											}
											echo ' · ';
											/* translators: %s: Duration in seconds. */
											echo esc_html( sprintf( __( '%s s', 'htl-database-cleaner' ), number_format_i18n( (float) $htldbc_entry['duration'], 2 ) ) );
											?>
										</summary>
										<ul>
											<?php if ( $htldbc_is_restore ) : ?>
												<li>
													<?php
													/* translators: %s: Number of rows. */
													echo esc_html( sprintf( __( 'Skipped because they exist again: %s', 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_entry['skipped'] ) ) );
													if ( '' !== (string) $htldbc_entry['message'] ) {
														echo ' — ' . esc_html( (string) $htldbc_entry['message'] );
													}
													?>
												</li>
											<?php endif; ?>
											<?php foreach ( $htldbc_items as $htldbc_row ) : ?>
												<li>
													<span class="htldbc-dot htldbc-dot--<?php echo esc_attr( $admin->status_tone( (string) $htldbc_row['status'] ) ); ?>" aria-hidden="true"></span>
													<strong><?php echo esc_html( (string) $htldbc_row['label'] ); ?>:</strong>
													<?php echo esc_html( (string) $htldbc_row['message'] ); ?>
												</li>
											<?php endforeach; ?>
										</ul>
									</details>
								</td>
								<td><?php echo esc_html( 'schedule' === ( $htldbc_entry['trigger'] ?? '' ) ? __( 'Automatic cleanup', 'htl-database-cleaner' ) : $admin->user_name( (int) ( $htldbc_entry['user_id'] ?? 0 ) ) ); ?></td>
								<td class="htldbc-log__undo">
									<?php if ( null !== $htldbc_point && 'available' === $htldbc_point['status'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy>
											<input type="hidden" name="action" value="htldbc_restore">
											<input type="hidden" name="point" value="<?php echo esc_attr( $htldbc_point_id ); ?>">
											<input type="hidden" name="back" value="<?php echo esc_attr( Admin::PAGE_LOGS ); ?>">
											<?php wp_nonce_field( Actions::NONCE_RESTORE ); ?>
											<button type="submit" class="button button-small">
												<?php
												/* translators: %s: Number of rows. */
												echo esc_html( sprintf( __( 'Undo (%s rows)', 'htl-database-cleaner' ), number_format_i18n( (int) $htldbc_point['rows'] - (int) $htldbc_point['restored'] - (int) $htldbc_point['skipped'] ) ) );
												?>
											</button>
										</form>
									<?php elseif ( null !== $htldbc_point && 'restored' === $htldbc_point['status'] ) : ?>
										<span class="htldbc-badge htldbc-badge--info"><?php esc_html_e( 'Undone', 'htl-database-cleaner' ); ?></span>
									<?php elseif ( null !== $htldbc_point && 'expired' === $htldbc_point['status'] ) : ?>
										<span class="htldbc-badge htldbc-badge--neutral"><?php esc_html_e( 'Expired', 'htl-database-cleaner' ); ?></span>
									<?php else : ?>
										<span class="htldbc-muted">—</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
</div>
