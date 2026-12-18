<?php
/**
 * Overview: all modules with their switches.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Actions;
use HTL_DB_Cleaner\Admin\Admin;
use HTL_DB_Cleaner\Cache_Bridge;
use HTL_DB_Cleaner\Modules;
use HTL_DB_Cleaner\Scanner;

defined( 'ABSPATH' ) || exit;

$htldbc_result  = $admin->pull_result();
$htldbc_modules = Modules::all();
// Only modules that exist are shown; planned ones appear when they are released.
$htldbc_modules = array_filter(
	$htldbc_modules,
	static function ( $module ) {
		return ! empty( $module['available'] );
	}
);
$htldbc_scan    = Modules::is_on( 'cleaner' ) ? $plugin->scanner()->last() : null;
$htldbc_links   = array( 'cleaner' => Admin::PAGE_DASHBOARD );
?>
<div class="wrap htldbc-wrap" data-htldbc-page="overview">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_OVERVIEW ) ); ?>

	<?php $admin->render_partial( 'result', array( 'result' => $htldbc_result ) ); ?>

	<section class="htldbc-hero htldbc-hero--welcome">
		<h2 class="htldbc-hero__title"><?php esc_html_e( 'Keep your database and media library clean — and undo anything', 'htl-database-cleaner' ); ?></h2>
		<p class="htldbc-hero__text">
			<?php
			esc_html_e( 'Remove database clutter, unused images and plugin leftovers. You see every item before it is deleted, and every cleanup can be undone. Switch a module off and it adds no code to your site.', 'htl-database-cleaner' );
			?>
		</p>
		<?php if ( null !== $htldbc_scan && Scanner::total( $htldbc_scan ) > 0 ) : ?>
			<p class="htldbc-hero__cta">
				<a class="button button-primary" href="<?php echo esc_url( $admin->page_url( Admin::PAGE_DASHBOARD ) ); ?>">
					<?php
					/* translators: %s: Number of rows. */
					echo esc_html( sprintf( _n( 'Review %s item of database clutter', 'Review %s items of database clutter', Scanner::total( $htldbc_scan ), 'htl-database-cleaner' ), number_format_i18n( Scanner::total( $htldbc_scan ) ) ) );
					?>
				</a>
			</p>
		<?php endif; ?>
	</section>

	<div class="htldbc-modules">
		<?php foreach ( $htldbc_modules as $htldbc_id => $htldbc_module ) : ?>
			<?php $htldbc_on = Modules::is_on( $htldbc_id ); ?>
			<article class="htldbc-module<?php echo $htldbc_on ? ' is-on' : ''; ?><?php echo $htldbc_module['available'] ? '' : ' is-soon'; ?>">
				<header class="htldbc-module__head">
					<span class="htldbc-module__icon dashicons <?php echo esc_attr( $htldbc_module['icon'] ); ?>" aria-hidden="true"></span>
					<h3 class="htldbc-module__title"><?php echo esc_html( $htldbc_module['label'] ); ?></h3>
					<?php if ( ! $htldbc_module['available'] ) : ?>
						<span class="htldbc-badge htldbc-badge--neutral"><?php esc_html_e( 'Coming soon', 'htl-database-cleaner' ); ?></span>
					<?php elseif ( $htldbc_on ) : ?>
						<span class="htldbc-badge htldbc-badge--success"><?php esc_html_e( 'On', 'htl-database-cleaner' ); ?></span>
					<?php else : ?>
						<span class="htldbc-badge htldbc-badge--neutral"><?php esc_html_e( 'Off', 'htl-database-cleaner' ); ?></span>
					<?php endif; ?>
				</header>
				<p class="htldbc-module__text"><?php echo esc_html( $htldbc_module['description'] ); ?></p>
				<?php if ( $htldbc_module['available'] ) : ?>
					<div class="htldbc-module__actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-htldbc-busy>
							<input type="hidden" name="action" value="htldbc_module">
							<input type="hidden" name="module" value="<?php echo esc_attr( $htldbc_id ); ?>">
							<input type="hidden" name="enable" value="<?php echo $htldbc_on ? '0' : '1'; ?>">
							<?php wp_nonce_field( Actions::NONCE_MODULE ); ?>
							<button type="submit" class="button<?php echo $htldbc_on ? '' : ' button-primary'; ?>">
								<?php
								echo esc_html(
									$htldbc_on
										/* translators: %s: Module name. */
										? sprintf( __( 'Turn off %s', 'htl-database-cleaner' ), $htldbc_module['label'] )
										/* translators: %s: Module name. */
										: sprintf( __( 'Turn on %s', 'htl-database-cleaner' ), $htldbc_module['label'] )
								);
								?>
							</button>
						</form>
						<?php if ( $htldbc_on && isset( $htldbc_links[ $htldbc_id ] ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( $admin->page_url( $htldbc_links[ $htldbc_id ] ) ); ?>"><?php esc_html_e( 'Open', 'htl-database-cleaner' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>

	<section class="htldbc-panel htldbc-panel--tip">
		<h2 class="htldbc-panel__title">
			<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
			<?php esc_html_e( 'Works with HTL Clear All Cache', 'htl-database-cleaner' ); ?>
		</h2>
		<p class="htldbc-panel__text">
			<?php
			if ( Cache_Bridge::is_available() ) {
				esc_html_e( 'Detected and connected. After a cleanup removes data, your site’s cache is cleared automatically so visitors see fresh pages. You can change this in Settings.', 'htl-database-cleaner' );
			} else {
				esc_html_e( 'If you also use Hash Tech Logic’s cache plugin, Database Cleaner clears your cache automatically after each cleanup, so visitors always see fresh pages.', 'htl-database-cleaner' );
			}
			?>
		</p>
	</section>
</div>
