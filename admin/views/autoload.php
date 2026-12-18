<?php
/**
 * Autoload report screen.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var \HTL_DB_Cleaner\Plugin      $plugin
 */

use HTL_DB_Cleaner\Admin\Admin;

defined( 'ABSPATH' ) || exit;

$htldbc_totals  = $plugin->autoload()->totals();
$htldbc_largest = $plugin->autoload()->largest( 25 );
$htldbc_ratio   = $htldbc_totals['limit'] > 0 ? $htldbc_totals['size'] / $htldbc_totals['limit'] : 0;
$htldbc_percent = (int) min( 100, round( $htldbc_ratio * 100 ) );

if ( $htldbc_ratio >= 1 ) {
	$htldbc_tone  = 'error';
	$htldbc_state = __( 'Too large', 'htl-database-cleaner' );
	$htldbc_help  = __( 'WordPress Site Health warns at this size. Every page view loads all of this data, which can slow down your site. Look at the largest options below, especially ones from plugins you no longer use.', 'htl-database-cleaner' );
} elseif ( $htldbc_ratio >= 0.7 ) {
	$htldbc_tone  = 'warning';
	$htldbc_state = __( 'Getting large', 'htl-database-cleaner' );
	$htldbc_help  = __( 'Still below the Site Health limit, but worth keeping an eye on.', 'htl-database-cleaner' );
} else {
	$htldbc_tone  = 'success';
	$htldbc_state = __( 'Healthy', 'htl-database-cleaner' );
	$htldbc_help  = __( 'Your autoloaded options are well below the size WordPress Site Health warns about.', 'htl-database-cleaner' );
}

$htldbc_types = array(
	'core'      => __( 'WordPress', 'htl-database-cleaner' ),
	'plugin'    => __( 'Plugin', 'htl-database-cleaner' ),
	'theme'     => __( 'Theme', 'htl-database-cleaner' ),
	'transient' => __( 'Transient', 'htl-database-cleaner' ),
	'unknown'   => __( 'Unknown', 'htl-database-cleaner' ),
);
?>
<div class="wrap htldbc-wrap" data-htldbc-page="autoload">
	<?php $admin->render_partial( 'header', array( 'current' => Admin::PAGE_AUTOLOAD ) ); ?>

	<section class="htldbc-panel htldbc-gauge htldbc-gauge--<?php echo esc_attr( $htldbc_tone ); ?>">
		<div class="htldbc-gauge__top">
			<div>
				<p class="htldbc-stat__label"><?php esc_html_e( 'Autoloaded options', 'htl-database-cleaner' ); ?></p>
				<p class="htldbc-gauge__value">
					<?php echo esc_html( $admin->bytes( $htldbc_totals['size'] ) ); ?>
					<span class="htldbc-badge htldbc-badge--<?php echo esc_attr( $htldbc_tone ); ?>"><?php echo esc_html( $htldbc_state ); ?></span>
				</p>
				<p class="htldbc-muted">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: Number of options, 2: Size limit. */
							__( '%1$s options are loaded on every page view. Site Health warns at %2$s.', 'htl-database-cleaner' ),
							number_format_i18n( $htldbc_totals['count'] ),
							/* translators: %s: Size in kilobytes. */
							sprintf( __( '%s KB', 'htl-database-cleaner' ), number_format_i18n( $htldbc_totals['limit'] / 1000 ) )
						)
					);
					?>
				</p>
			</div>
		</div>
		<div class="htldbc-meter" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Percentage. */ __( '%s%% of the Site Health limit', 'htl-database-cleaner' ), number_format_i18n( $htldbc_percent ) ) ); ?>">
			<span class="htldbc-meter__bar" style="width: <?php echo esc_attr( (string) $htldbc_percent ); ?>%"></span>
		</div>
		<p class="htldbc-gauge__help"><?php echo esc_html( $htldbc_help ); ?></p>
	</section>

	<section class="htldbc-panel htldbc-panel--flush">
		<div class="htldbc-panel__head">
			<div>
				<h2 class="htldbc-panel__title"><?php esc_html_e( 'Largest autoloaded options', 'htl-database-cleaner' ); ?></h2>
				<p class="htldbc-panel__text"><?php esc_html_e( 'The source is a best guess based on the option name. This report only reads data — nothing here is changed or deleted.', 'htl-database-cleaner' ); ?></p>
			</div>
		</div>
		<div class="htldbc-table-scroll">
			<table class="widefat striped htldbc-autoload">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Option name', 'htl-database-cleaner' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Probably from', 'htl-database-cleaner' ); ?></th>
						<th scope="col" class="htldbc-num"><?php esc_html_e( 'Size', 'htl-database-cleaner' ); ?></th>
						<th scope="col" class="htldbc-autoload__share"><?php esc_html_e( 'Share', 'htl-database-cleaner' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $htldbc_largest as $htldbc_option ) : ?>
						<?php
						$htldbc_share  = $htldbc_totals['size'] > 0 ? $htldbc_option['size'] / $htldbc_totals['size'] : 0;
						$htldbc_source = $htldbc_option['source'];
						?>
						<tr>
							<td><code><?php echo esc_html( $htldbc_option['name'] ); ?></code></td>
							<td>
								<span class="htldbc-badge htldbc-badge--<?php echo esc_attr( 'unknown' === $htldbc_source['type'] ? 'neutral' : 'info' ); ?>"><?php echo esc_html( $htldbc_types[ $htldbc_source['type'] ] ); ?></span>
								<?php if ( ! in_array( $htldbc_source['type'], array( 'core', 'unknown', 'transient' ), true ) ) : ?>
									<?php echo esc_html( $htldbc_source['name'] ); ?>
									<?php if ( ! $htldbc_source['active'] ) : ?>
										<span class="htldbc-badge htldbc-badge--warning"><?php esc_html_e( 'Not active', 'htl-database-cleaner' ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td class="htldbc-num"><?php echo esc_html( $admin->bytes( $htldbc_option['size'] ) ); ?></td>
							<td class="htldbc-autoload__share">
								<span class="htldbc-share"><span style="width: <?php echo esc_attr( (string) max( 1, (int) round( $htldbc_share * 100 ) ) ); ?>%"></span></span>
								<span class="htldbc-muted"><?php echo esc_html( number_format_i18n( $htldbc_share * 100, 1 ) ); ?>%</span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<p class="htldbc-footnote"><?php esc_html_e( 'Tip: options from plugins that are “Not active” are usually left behind after a plugin was removed. Deleting a plugin from the Plugins screen (instead of only deactivating it) often removes its data.', 'htl-database-cleaner' ); ?></p>
</div>
