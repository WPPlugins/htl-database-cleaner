<?php
/**
 * Page header with navigation tabs.
 *
 * @package HTL_DB_Cleaner
 *
 * @var \HTL_DB_Cleaner\Admin\Admin $admin
 * @var array<string, mixed>              $args
 */

use HTL_DB_Cleaner\Admin\Admin;

defined( 'ABSPATH' ) || exit;

$htldbc_current = isset( $args['current'] ) ? (string) $args['current'] : Admin::PAGE_DASHBOARD;
?>
<header class="htldbc-header">
	<div class="htldbc-header__brand">
		<span class="htldbc-header__logo" aria-hidden="true"><span class="dashicons dashicons-admin-site-alt3"></span></span>
		<div>
			<h1 class="htldbc-header__title"><?php esc_html_e( 'HTL Database & Media Cleaner', 'htl-database-cleaner' ); ?></h1>
			<p class="htldbc-header__tagline"><?php esc_html_e( 'Clean. Fast. Beautiful.', 'htl-database-cleaner' ); ?></p>
		</div>
	</div>
	<span class="htldbc-header__version">
		<?php
		/* translators: %s: Plugin version. */
		echo esc_html( sprintf( __( 'Version %s', 'htl-database-cleaner' ), HTLDBC_VERSION ) );
		?>
	</span>
</header>

<nav class="nav-tab-wrapper htldbc-tabs" aria-label="<?php esc_attr_e( 'HTL Database & Media Cleaner pages', 'htl-database-cleaner' ); ?>">
	<?php foreach ( Admin::pages() as $htldbc_slug => $htldbc_label ) : ?>
		<a href="<?php echo esc_url( $admin->page_url( $htldbc_slug ) ); ?>" class="nav-tab<?php echo $htldbc_slug === $htldbc_current ? ' nav-tab-active' : ''; ?>"<?php echo $htldbc_slug === $htldbc_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $htldbc_label ); ?></a>
	<?php endforeach; ?>
</nav>

<hr class="wp-header-end">
