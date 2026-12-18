<?php
/**
 * Preview of the rows an item would remove.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var array<string, mixed>              $args
 */

defined( 'ABSPATH' ) || exit;

// Item_Interface instance passed in by the caller.
$htldbc_item  = $args['item'];
$htldbc_limit = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 50;
$htldbc_count = isset( $args['count'] ) ? (int) $args['count'] : $htldbc_item->count();
$htldbc_rows  = $htldbc_count > 0 ? $htldbc_item->preview( $htldbc_limit ) : array();
$htldbc_dates = array_filter( wp_list_pluck( $htldbc_rows, 'date' ) );
?>
<?php if ( 0 === $htldbc_count ) : ?>
	<p class="htldbc-preview__empty"><?php esc_html_e( 'Nothing to remove right now.', 'htl-database-cleaner' ); ?></p>
<?php else : ?>
	<p class="htldbc-preview__meta">
		<?php
		if ( $htldbc_count > count( $htldbc_rows ) ) {
			echo esc_html(
				sprintf(
					/* translators: 1: Rows shown, 2: Total rows. */
					__( 'Showing %1$s of %2$s rows that would be removed.', 'htl-database-cleaner' ),
					number_format_i18n( count( $htldbc_rows ) ),
					number_format_i18n( $htldbc_count )
				)
			);
		} else {
			echo esc_html(
				sprintf(
					/* translators: %s: Total rows. */
					_n( '%s row would be removed:', '%s rows would be removed:', $htldbc_count, 'htl-database-cleaner' ),
					number_format_i18n( $htldbc_count )
				)
			);
		}
		?>
	</p>
	<div class="htldbc-table-scroll">
		<table class="widefat striped htldbc-preview-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Item', 'htl-database-cleaner' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'htl-database-cleaner' ); ?></th>
					<?php if ( $htldbc_dates ) : ?>
						<th scope="col" class="htldbc-col-date"><?php echo esc_html( 'expired_transients' === $htldbc_item->id() ? __( 'Expired on', 'htl-database-cleaner' ) : __( 'Date', 'htl-database-cleaner' ) ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $htldbc_rows as $htldbc_row ) : ?>
					<tr>
						<td class="htldbc-preview-table__label"><?php echo esc_html( '' !== $htldbc_row['label'] ? $htldbc_row['label'] : '—' ); ?></td>
						<td class="htldbc-muted"><?php echo esc_html( $htldbc_row['detail'] ); ?></td>
						<?php if ( $htldbc_dates ) : ?>
							<td class="htldbc-col-date"><?php echo esc_html( $admin->format_mysql_date( $htldbc_row['date'] ) ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
