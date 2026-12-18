<?php
/**
 * One image card.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var array<string, mixed>      $args
 */

use HTL_DB_Cleaner\Media_Scan;

defined( 'ABSPATH' ) || exit;

$htldbc_id   = (int) $args['id'];
$htldbc_post = get_post( $htldbc_id );

if ( ! $htldbc_post || 'attachment' !== $htldbc_post->post_type ) {
	return;
}

$htldbc_thumb  = wp_get_attachment_image_src( $htldbc_id, 'thumbnail' );
$htldbc_file   = (string) get_post_meta( $htldbc_id, '_wp_attached_file', true );
$htldbc_parent = $htldbc_post->post_parent ? get_post( $htldbc_post->post_parent ) : null;
$htldbc_field  = 'htldbc-media-' . $htldbc_id;
$htldbc_title  = '' !== trim( $htldbc_post->post_title ) ? $htldbc_post->post_title : basename( $htldbc_file );
?>
<div class="htldbc-media-card">
	<?php if ( ! empty( $args['checkbox'] ) ) : ?>
		<input type="checkbox" class="htldbc-media-card__check" id="<?php echo esc_attr( $htldbc_field ); ?>" name="ids[]" value="<?php echo esc_attr( (string) $htldbc_id ); ?>" data-risk="safe">
	<?php endif; ?>
	<label for="<?php echo esc_attr( $htldbc_field ); ?>" class="htldbc-media-card__thumb">
		<?php if ( $htldbc_thumb ) : ?>
			<img src="<?php echo esc_url( $htldbc_thumb[0] ); ?>" alt="" loading="lazy">
		<?php else : ?>
			<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
		<?php endif; ?>
	</label>
	<div class="htldbc-media-card__body">
		<p class="htldbc-media-card__title" title="<?php echo esc_attr( $htldbc_file ); ?>"><?php echo esc_html( $htldbc_title ); ?></p>
		<p class="htldbc-media-card__meta">
			<?php echo esc_html( $admin->bytes( Media_Scan::bytes( $htldbc_id ) ) . ' · ' . $admin->format_mysql_date( $htldbc_post->post_date ) ); ?>
		</p>
		<?php if ( $htldbc_parent ) : ?>
			<p class="htldbc-media-card__meta">
				<?php
				/* translators: %s: Post title. */
				echo esc_html( sprintf( __( 'Uploaded to: %s', 'htl-database-cleaner' ), '' !== trim( $htldbc_parent->post_title ) ? $htldbc_parent->post_title : __( '(no title)', 'htl-database-cleaner' ) ) );
				?>
			</p>
		<?php endif; ?>
		<a class="htldbc-media-card__link" href="<?php echo esc_url( (string) get_edit_post_link( $htldbc_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View in Media Library', 'htl-database-cleaner' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'htl-database-cleaner' ); ?></span></a>
	</div>
</div>
