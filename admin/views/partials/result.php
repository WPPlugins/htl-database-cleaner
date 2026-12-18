<?php
/**
 * Result of the last action, shown once after the redirect.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var array<string, mixed>              $args
 */

use HTL_DB_Cleaner\Admin\Actions;

defined( 'ABSPATH' ) || exit;

$htldbc_result = isset( $args['result'] ) && is_array( $args['result'] ) ? $args['result'] : null;

if ( null === $htldbc_result ) {
	return;
}

$htldbc_type   = isset( $htldbc_result['type'] ) ? (string) $htldbc_result['type'] : '';
$htldbc_status = isset( $htldbc_result['status'] ) ? (string) $htldbc_result['status'] : 'failed';
$htldbc_tone   = $admin->status_tone( $htldbc_status );
$htldbc_items  = isset( $htldbc_result['items'] ) && is_array( $htldbc_result['items'] ) ? $htldbc_result['items'] : array();
$htldbc_title  = '';
$htldbc_text   = '';

switch ( $htldbc_type ) {
	case 'scan':
		$htldbc_title = __( 'Scan complete', 'htl-database-cleaner' );
		/* translators: %s: Duration in seconds. */
		$htldbc_text = sprintf( __( 'All counts are up to date (took %s seconds).', 'htl-database-cleaner' ), number_format_i18n( (float) $htldbc_result['duration'], 2 ) );
		if ( ! empty( $htldbc_result['errors'] ) ) {
			$htldbc_title = __( 'Scan finished with problems', 'htl-database-cleaner' );
			$htldbc_text  = __( 'Some items could not be counted. The database reported:', 'htl-database-cleaner' ) . ' ' . implode( ' ', array_map( 'strval', (array) $htldbc_result['errors'] ) );
		}
		break;

	case 'log_cleared':
		$htldbc_title = __( 'Activity log cleared', 'htl-database-cleaner' );
		break;

	case 'restore':
		$htldbc_titles = array(
			'success' => __( 'Cleanup undone', 'htl-database-cleaner' ),
			'partial' => __( 'Undo partly done', 'htl-database-cleaner' ),
			'busy'    => __( 'Another task is already running', 'htl-database-cleaner' ),
			'failed'  => __( 'Undo failed', 'htl-database-cleaner' ),
		);
		$htldbc_title  = isset( $htldbc_titles[ $htldbc_status ] ) ? $htldbc_titles[ $htldbc_status ] : $htldbc_titles['failed'];
		$htldbc_text   = sprintf(
			/* translators: 1: Rows restored, 2: Seconds. */
			_n( '%1$s row was put back in %2$s seconds.', '%1$s rows were put back in %2$s seconds.', (int) $htldbc_result['restored'], 'htl-database-cleaner' ),
			number_format_i18n( (int) $htldbc_result['restored'] ),
			number_format_i18n( (float) $htldbc_result['duration'], 2 )
		);
		if ( (int) $htldbc_result['skipped'] > 0 ) {
			$htldbc_text .= ' ' . sprintf(
				/* translators: %s: Number of rows. */
				_n( '%s row was skipped because something with the same ID or name exists again — it was not overwritten.', '%s rows were skipped because something with the same ID or name exists again — they were not overwritten.', (int) $htldbc_result['skipped'], 'htl-database-cleaner' ),
				number_format_i18n( (int) $htldbc_result['skipped'] )
			);
		}
		if ( '' !== (string) $htldbc_result['message'] ) {
			$htldbc_text .= ' ' . (string) $htldbc_result['message'];
		}
		break;

	case 'module':
		$htldbc_title = 'success' !== $htldbc_status
			? __( 'That module could not be changed', 'htl-database-cleaner' )
			: sprintf(
				/* translators: %s: Module name. */
				! empty( $htldbc_result['on'] ) ? __( '%s is now on', 'htl-database-cleaner' ) : __( '%s is now off', 'htl-database-cleaner' ),
				(string) $htldbc_result['label']
			);
		break;

	case 'cleanup':
	case 'media':
	case 'leftovers':
	case 'optimize':
		$htldbc_is_cleanup = 'optimize' !== $htldbc_type;
		$htldbc_titles     = array(
			'success' => $htldbc_is_cleanup ? __( 'Cleanup completed', 'htl-database-cleaner' ) : __( 'Optimization completed', 'htl-database-cleaner' ),
			'partial' => $htldbc_is_cleanup ? __( 'Cleanup partly done', 'htl-database-cleaner' ) : __( 'Optimization partly done', 'htl-database-cleaner' ),
			'failed'  => $htldbc_is_cleanup ? __( 'Cleanup failed', 'htl-database-cleaner' ) : __( 'Optimization failed', 'htl-database-cleaner' ),
			'busy'    => __( 'Another task is already running', 'htl-database-cleaner' ),
			'nothing' => __( 'Nothing was selected', 'htl-database-cleaner' ),
		);
		$htldbc_title      = isset( $htldbc_titles[ $htldbc_status ] ) ? $htldbc_titles[ $htldbc_status ] : $htldbc_titles['failed'];

		if ( 'busy' === $htldbc_status ) {
			$htldbc_text = __( 'A cleanup or optimization started by you or another administrator is still running. Nothing was changed. Please wait a minute and try again.', 'htl-database-cleaner' );
		} elseif ( 'nothing' === $htldbc_status ) {
			$htldbc_text = __( 'Nothing was changed. Select at least one item first.', 'htl-database-cleaner' );
		} elseif ( 'media' === $htldbc_type ) {
			$htldbc_text = sprintf(
				/* translators: 1: Number of images, 2: Size, 3: Seconds. */
				_n( '%1$s image removed (%2$s freed) in %3$s seconds.', '%1$s images removed (%2$s freed) in %3$s seconds.', (int) $htldbc_result['deleted'], 'htl-database-cleaner' ),
				number_format_i18n( (int) $htldbc_result['deleted'] ),
				$admin->bytes( (int) $htldbc_result['bytes'] ),
				number_format_i18n( (float) $htldbc_result['duration'], 2 )
			);
		} elseif ( $htldbc_is_cleanup ) {
			$htldbc_text = sprintf(
				/* translators: 1: Number of rows removed, 2: Duration in seconds. */
				_n( '%1$s row removed in %2$s seconds. Each line below was checked again after cleaning.', '%1$s rows removed in %2$s seconds. Each line below was checked again after cleaning.', (int) $htldbc_result['deleted'], 'htl-database-cleaner' ),
				number_format_i18n( (int) $htldbc_result['deleted'] ),
				number_format_i18n( (float) $htldbc_result['duration'], 2 )
			);
		} else {
			/* translators: %s: Duration in seconds. */
			$htldbc_text = sprintf( __( 'Finished in %s seconds. Table sizes reported by the database may take a few minutes to update.', 'htl-database-cleaner' ), number_format_i18n( (float) $htldbc_result['duration'], 2 ) );
		}
		break;

	default:
		return;
}

$htldbc_continue = array();
if ( 'cleanup' === $htldbc_type ) {
	foreach ( $htldbc_items as $htldbc_row ) {
		if ( in_array( $htldbc_row['status'], array( 'partial', 'skipped' ), true ) && (int) $htldbc_row['remaining'] > 0 && (int) $htldbc_row['failed'] < (int) $htldbc_row['remaining'] ) {
			$htldbc_continue[] = (string) $htldbc_row['id'];
		}
	}
}
?>
<div class="htldbc-result htldbc-result--<?php echo esc_attr( $htldbc_tone ); ?>" role="status" tabindex="-1" id="htldbc-result">
	<div class="htldbc-result__head">
		<span class="htldbc-result__icon dashicons <?php echo esc_attr( 'success' === $htldbc_tone ? 'dashicons-yes-alt' : ( 'error' === $htldbc_tone ? 'dashicons-dismiss' : 'dashicons-warning' ) ); ?>" aria-hidden="true"></span>
		<div>
			<p class="htldbc-result__title"><?php echo esc_html( $htldbc_title ); ?></p>
			<?php if ( '' !== $htldbc_text ) : ?>
				<p class="htldbc-result__text"><?php echo esc_html( $htldbc_text ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<?php
	$htldbc_cache_notes = array(
		'cleared' => __( 'Your site’s cache was cleared with HTL Clear All Cache, so visitors see fresh pages.', 'htl-database-cleaner' ),
		'partial' => __( 'HTL Clear All Cache cleared part of your cache. Open it to see details.', 'htl-database-cleaner' ),
		'busy'    => __( 'HTL Clear All Cache was busy, so the cache was not cleared. Clear it from the Admin Bar in a minute.', 'htl-database-cleaner' ),
		'failed'  => __( 'HTL Clear All Cache could not clear the cache. Open it to see details.', 'htl-database-cleaner' ),
	);
	$htldbc_cache       = isset( $htldbc_result['cache'] ) ? (string) $htldbc_result['cache'] : '';
	?>
	<?php if ( isset( $htldbc_cache_notes[ $htldbc_cache ] ) ) : ?>
		<p class="htldbc-result__cache">
			<span class="dashicons <?php echo esc_attr( 'cleared' === $htldbc_cache ? 'dashicons-yes' : 'dashicons-info' ); ?>" aria-hidden="true"></span>
			<?php echo esc_html( $htldbc_cache_notes[ $htldbc_cache ] ); ?>
		</p>
	<?php endif; ?>

	<?php $htldbc_restore = isset( $htldbc_result['restore'] ) && is_array( $htldbc_result['restore'] ) ? $htldbc_result['restore'] : null; ?>
	<?php if ( in_array( $htldbc_type, array( 'cleanup', 'media', 'leftovers' ), true ) && null !== $htldbc_restore && '' !== $htldbc_restore['id'] ) : ?>
		<div class="htldbc-result__restore">
			<span class="dashicons dashicons-backup" aria-hidden="true"></span>
			<span>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Number of rows, 2: Size, 3: Days. */
						__( 'Restore point saved (%1$s rows, %2$s). You can undo this cleanup for %3$s days, here or from the Activity log.', 'htl-database-cleaner' ),
						number_format_i18n( (int) $htldbc_restore['rows'] ),
						$admin->bytes( (int) $htldbc_restore['bytes'] ),
						number_format_i18n( $plugin->restore_points()->keep_days() )
					)
				);
				?>
			</span>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy>
				<input type="hidden" name="action" value="htldbc_restore">
				<input type="hidden" name="point" value="<?php echo esc_attr( (string) $htldbc_restore['id'] ); ?>">
				<?php if ( in_array( $htldbc_type, array( 'media', 'leftovers' ), true ) ) : ?>
					<input type="hidden" name="back" value="<?php echo esc_attr( 'media' === $htldbc_type ? 'htldbc-media' : 'htldbc-leftovers' ); ?>">
				<?php endif; ?>
				<?php wp_nonce_field( Actions::NONCE_RESTORE ); ?>
				<button type="submit" class="button"><span class="dashicons dashicons-undo" aria-hidden="true"></span><?php esc_html_e( 'Undo this cleanup', 'htl-database-cleaner' ); ?></button>
			</form>
		</div>
	<?php elseif ( in_array( $htldbc_type, array( 'cleanup', 'media', 'leftovers' ), true ) && null !== $htldbc_restore && '' !== (string) $htldbc_restore['error'] ) : ?>
		<p class="htldbc-result__cache htldbc-result__cache--warning">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<?php echo esc_html( (string) $htldbc_restore['error'] ); ?>
		</p>
	<?php endif; ?>

	<?php if ( 'restore' === $htldbc_type && (int) $htldbc_result['left'] > 0 ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="htldbc-result__actions" data-htldbc-busy>
			<input type="hidden" name="action" value="htldbc_restore">
			<input type="hidden" name="point" value="<?php echo esc_attr( (string) $htldbc_result['point'] ); ?>">
			<?php wp_nonce_field( Actions::NONCE_RESTORE ); ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue restoring', 'htl-database-cleaner' ); ?></button>
		</form>
	<?php endif; ?>

	<?php if ( $htldbc_items ) : ?>
		<ul class="htldbc-result__list">
			<?php foreach ( $htldbc_items as $htldbc_row ) : ?>
				<li class="htldbc-result__item">
					<span class="htldbc-badge htldbc-badge--<?php echo esc_attr( $admin->status_tone( (string) $htldbc_row['status'] ) ); ?>"><?php echo esc_html( $admin->status_label( (string) $htldbc_row['status'] ) ); ?></span>
					<strong><?php echo esc_html( (string) $htldbc_row['label'] ); ?></strong>
					<span class="htldbc-muted"><?php echo esc_html( (string) $htldbc_row['message'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $htldbc_continue ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="htldbc-result__actions" data-htldbc-busy>
			<input type="hidden" name="action" value="htldbc_clean">
			<input type="hidden" name="confirm" value="1">
			<?php wp_nonce_field( Actions::NONCE_CLEAN ); ?>
			<?php foreach ( $htldbc_continue as $htldbc_id ) : ?>
				<input type="hidden" name="items[]" value="<?php echo esc_attr( $htldbc_id ); ?>">
			<?php endforeach; ?>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue cleaning the remaining rows', 'htl-database-cleaner' ); ?></button>
		</form>
	<?php endif; ?>
</div>
