<?php
/**
 * Tables screen.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Tables;

defined( 'ABSPATH' ) || exit;

$htldbc_result = $admin->pull_result();
$htldbc_tables = $plugin->tables()->all();
$htldbc_totals = Tables::totals( $htldbc_tables );
$htldbc_recom  = count( array_filter( $htldbc_tables, array( Tables::class, 'is_recommended' ) ) );
?>
<div class="wrap htldbc-wrap" data-htldbc-page="tables">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_TABLES ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<div class="htldbc-stats htldbc-stats--3">
		<div class="htldbc-stat">
			<span class="htldbc-stat__icon dashicons dashicons-list-view" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Tables', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( number_format_i18n( $htldbc_totals['count'] ) ); ?></p>
		</div>
		<div class="htldbc-stat">
			<span class="htldbc-stat__icon dashicons dashicons-database" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Total size', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( $htldbc_totals['size'] ) ); ?></p>
		</div>
		<div class="htldbc-stat<?php echo $htldbc_recom > 0 ? ' htldbc-stat--accent' : ''; ?>">
			<span class="htldbc-stat__icon dashicons dashicons-performance" aria-hidden="true"></span>
			<p class="htldbc-stat__label"><?php esc_html_e( 'Free space', 'htl-database-cleaner' ); ?></p>
			<p class="htldbc-stat__value"><?php echo esc_html( $admin->bytes( $htldbc_totals['free'] ) ); ?></p>
			<p class="htldbc-stat__note">
				<?php
				/* translators: %s: Number of tables. */
				echo esc_html( sprintf( _n( '%s table worth optimizing', '%s tables worth optimizing', $htldbc_recom, 'htl-database-cleaner' ), number_format_i18n( $htldbc_recom ) ) );
				?>
			</p>
		</div>
	</div>

	<section class="htldbc-panel htldbc-panel--flush">
		<div class="htldbc-panel__head">
			<div>
				<h2 class="htldbc-panel__title"><?php esc_html_e( 'Optimize tables', 'htl-database-cleaner' ); ?></h2>
				<p class="htldbc-panel__text"><?php esc_html_e( 'Optimizing rebuilds a table so the space left behind by deleted rows can be reused. No data is removed. Large tables can be locked for a few seconds while this runs, so pick a quiet time for big sites.', 'htl-database-cleaner' ); ?></p>
			</div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-select-form data-htldbc-busy>
			<input type="hidden" name="action" value="htldbc_optimize">
			<?php wp_nonce_field( Actions::NONCE_OPTIMIZE ); ?>

			<div class="htldbc-table-scroll">
				<table class="widefat striped htldbc-tables">
					<thead>
						<tr>
							<td class="check-column htldbc-tables__check"><input type="checkbox" data-htldbc-toggle-all aria-label="<?php esc_attr_e( 'Select all tables', 'htl-database-cleaner' ); ?>"></td>
							<th scope="col"><?php esc_html_e( 'Table', 'htl-database-cleaner' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Engine', 'htl-database-cleaner' ); ?></th>
							<th scope="col" class="htldbc-num"><?php esc_html_e( 'Rows (approx.)', 'htl-database-cleaner' ); ?></th>
							<th scope="col" class="htldbc-num"><?php esc_html_e( 'Size', 'htl-database-cleaner' ); ?></th>
							<th scope="col" class="htldbc-num"><?php esc_html_e( 'Free space', 'htl-database-cleaner' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $htldbc_tables ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No tables were found for this site.', 'htl-database-cleaner' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $htldbc_tables as $htldbc_name => $htldbc_table ) : ?>
							<?php $htldbc_is_rec = Tables::is_recommended( $htldbc_table ); ?>
							<tr>
								<th scope="row" class="check-column htldbc-tables__check">
									<input type="checkbox" name="tables[]" id="htldbc-t-<?php echo esc_attr( md5( $htldbc_name ) ); ?>" value="<?php echo esc_attr( $htldbc_name ); ?>" data-risk="<?php echo esc_attr( $htldbc_is_rec ? 'safe' : 'review' ); ?>">
								</th>
								<td><label for="htldbc-t-<?php echo esc_attr( md5( $htldbc_name ) ); ?>"><code><?php echo esc_html( $htldbc_name ); ?></code></label></td>
								<td><?php echo esc_html( '' !== $htldbc_table['engine'] ? $htldbc_table['engine'] : '—' ); ?></td>
								<td class="htldbc-num"><?php echo esc_html( number_format_i18n( $htldbc_table['rows'] ) ); ?></td>
								<td class="htldbc-num"><?php echo esc_html( $admin->bytes( $htldbc_table['size'] ) ); ?></td>
								<td class="htldbc-num">
									<?php if ( $htldbc_is_rec ) : ?>
										<span class="htldbc-badge htldbc-badge--warning"><?php echo esc_html( $admin->bytes( $htldbc_table['free'] ) ); ?></span>
									<?php else : ?>
										<?php echo esc_html( $admin->bytes( $htldbc_table['free'] ) ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="htldbc-panel__foot">
				<div class="htldbc-select-links htldbc-js-only">
					<button type="button" class="button-link" data-htldbc-select="safe"><?php esc_html_e( 'Select tables worth optimizing', 'htl-database-cleaner' ); ?></button>
					<span aria-hidden="true">·</span>
					<button type="button" class="button-link" data-htldbc-select="none"><?php esc_html_e( 'Clear selection', 'htl-database-cleaner' ); ?></button>
				</div>
				<button type="submit" class="button button-primary button-large" data-htldbc-submit data-htldbc-label="tables"><?php esc_html_e( 'Optimize selected', 'htl-database-cleaner' ); ?></button>
			</div>
		</form>
	</section>

	<p class="htldbc-footnote"><?php esc_html_e( 'Free space is reported by the database server. For InnoDB tables it is an estimate and can include space shared with other tables, so the amount actually reclaimed may be smaller.', 'htl-database-cleaner' ); ?></p>
</div>
