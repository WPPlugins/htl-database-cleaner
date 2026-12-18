<?php
/**
 * Autoload report.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Measures autoloaded options — the settings WordPress loads on every page
 * view — and guesses which plugin or theme each large one belongs to.
 *
 * This report is read-only: it never changes or deletes an option.
 */
final class Autoload_Report {

	/**
	 * Option names created by WordPress itself (the most common ones).
	 */
	const CORE_OPTIONS = array(
		'siteurl',
		'home',
		'blogname',
		'blogdescription',
		'users_can_register',
		'admin_email',
		'start_of_week',
		'use_balanceTags',
		'use_smilies',
		'require_name_email',
		'comments_notify',
		'posts_per_rss',
		'rss_use_excerpt',
		'mailserver_url',
		'mailserver_login',
		'mailserver_pass',
		'mailserver_port',
		'default_category',
		'default_comment_status',
		'default_ping_status',
		'default_pingback_flag',
		'posts_per_page',
		'date_format',
		'time_format',
		'links_updated_date_format',
		'comment_moderation',
		'moderation_notify',
		'permalink_structure',
		'rewrite_rules',
		'hack_file',
		'blog_charset',
		'moderation_keys',
		'active_plugins',
		'category_base',
		'ping_sites',
		'comment_max_links',
		'gmt_offset',
		'default_email_category',
		'recently_edited',
		'template',
		'stylesheet',
		'comment_registration',
		'html_type',
		'use_trackback',
		'default_role',
		'db_version',
		'uploads_use_yearmonth_folders',
		'upload_path',
		'blog_public',
		'default_link_category',
		'show_on_front',
		'tag_base',
		'show_avatars',
		'avatar_rating',
		'upload_url_path',
		'thumbnail_size_w',
		'thumbnail_size_h',
		'thumbnail_crop',
		'medium_size_w',
		'medium_size_h',
		'avatar_default',
		'large_size_w',
		'large_size_h',
		'image_default_link_type',
		'image_default_size',
		'image_default_align',
		'close_comments_for_old_posts',
		'close_comments_days_old',
		'thread_comments',
		'thread_comments_depth',
		'page_comments',
		'comments_per_page',
		'default_comments_page',
		'comment_order',
		'sticky_posts',
		'widget_categories',
		'widget_text',
		'widget_rss',
		'uninstall_plugins',
		'timezone_string',
		'page_for_posts',
		'page_on_front',
		'default_post_format',
		'link_manager_enabled',
		'finished_splitting_shared_terms',
		'site_icon',
		'medium_large_size_w',
		'medium_large_size_h',
		'wp_page_for_privacy_policy',
		'show_comments_cookies_opt_in',
		'admin_email_lifespan',
		'disallowed_keys',
		'comment_previously_approved',
		'auto_plugin_theme_update_emails',
		'auto_update_core_dev',
		'auto_update_core_minor',
		'auto_update_core_major',
		'wp_force_deactivated_plugins',
		'wp_attachment_pages_enabled',
		'initial_db_version',
		'cron',
		'recently_activated',
		'sidebars_widgets',
		'nav_menu_options',
		'can_compress_scripts',
		'fresh_site',
		'user_count',
		'db_upgraded',
		'recovery_keys',
		'recovery_mode_email_last_sent',
		'https_detection_errors',
		'auto_core_update_notified',
		'theme_switched',
		'current_theme',
		'WPLANG',
		'new_admin_email',
		'site_logo',
		'category_children',
		'wp_user_roles',
		'auth_key',
		'auth_salt',
		'logged_in_key',
		'logged_in_salt',
		'nonce_key',
		'nonce_salt',
		'secure_auth_key',
		'secure_auth_salt',
		'active_sitewide_plugins',
		'wp_calendar_block_has_published_posts',
		'wp_notes_notify',
	);

	/**
	 * Well-known option prefixes that differ from the plugin's folder name.
	 * Prefix => array( folder, plugin name ).
	 */
	const KNOWN_PREFIXES = array(
		'htldbc_'         => array( 'htl-database-cleaner', 'HTL Database & Media Cleaner' ),
		'wpseo'           => array( 'wordpress-seo', 'Yoast SEO' ),
		'rank_math'       => array( 'seo-by-rank-math', 'Rank Math SEO' ),
		'aioseo'          => array( 'all-in-one-seo-pack', 'All in One SEO' ),
		'wpforms'         => array( 'wpforms-lite', 'WPForms' ),
		'wpcf7'           => array( 'contact-form-7', 'Contact Form 7' ),
		'litespeed'       => array( 'litespeed-cache', 'LiteSpeed Cache' ),
		'updraft'         => array( 'updraftplus', 'UpdraftPlus' ),
		'itsec'           => array( 'better-wp-security', 'Solid Security' ),
		'wordfence'       => array( 'wordfence', 'Wordfence Security' ),
		'rocket_'         => array( 'wp-rocket', 'WP Rocket' ),
		'wp_rocket'       => array( 'wp-rocket', 'WP Rocket' ),
		'_elementor'      => array( 'elementor', 'Elementor' ),
		'jetpack'         => array( 'jetpack', 'Jetpack' ),
		'monsterinsights' => array( 'google-analytics-for-wordpress', 'MonsterInsights' ),
	);

	/**
	 * Option values that mean "autoload" (WordPress 6.6 added new ones).
	 *
	 * @return string[]
	 */
	public static function autoload_values(): array {
		if ( function_exists( 'wp_autoload_values_to_autoload' ) ) {
			return (array) wp_autoload_values_to_autoload();
		}

		return array( 'yes', 'on', 'auto-on', 'auto' );
	}

	/**
	 * Size at which WordPress Site Health warns (800 KB by default).
	 *
	 * @return int Bytes.
	 */
	public static function limit(): int {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reads the WordPress core Site Health filter so both show the same limit.
		return (int) apply_filters( 'site_status_autoloaded_options_size_limit', 800000 );
	}

	/**
	 * Total autoloaded size and count.
	 *
	 * @return array{size:int, count:int, limit:int}
	 */
	public function totals(): array {
		global $wpdb;

		$values = self::autoload_values();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live report; one placeholder per value.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total_count, COALESCE(SUM(LENGTH(option_value)), 0) AS total_size FROM {$wpdb->options} WHERE autoload IN (" . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ')', $values ) );

		return array(
			'size'  => $row ? (int) $row->total_size : 0,
			'count' => $row ? (int) $row->total_count : 0,
			'limit' => self::limit(),
		);
	}

	/**
	 * Largest autoloaded options.
	 *
	 * @param int $limit Number of options.
	 * @return array<int, array{name:string, size:int, source:array{type:string, name:string, active:bool}}>
	 */
	public function largest( int $limit = 25 ): array {
		global $wpdb;

		$values = self::autoload_values();
		$args   = array_merge( $values, array( $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live report; one placeholder per value.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS option_size FROM {$wpdb->options} WHERE autoload IN (" . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ') ORDER BY option_size DESC LIMIT %d', $args ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'name'   => (string) $row->option_name,
				'size'   => (int) $row->option_size,
				'source' => $this->source( (string) $row->option_name ),
			);
		}

		return $out;
	}

	/**
	 * Best guess of who created an option.
	 *
	 * @param string $name Option name.
	 * @return array{type:string, name:string, active:bool}
	 */
	public function source( string $name ): array {
		if ( in_array( $name, self::CORE_OPTIONS, true ) || 0 === strpos( $name, 'widget_' ) || preg_match( '/^(_site)?_transient_(timeout_)?(update_|dirsize_|health-check|wp_|doing_cron|theme_roots|feed_)/', $name ) ) {
			return array(
				'type'   => 'core',
				'name'   => 'WordPress',
				'active' => true,
			);
		}

		if ( 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
			return array(
				'type'   => 'transient',
				'name'   => __( 'Temporary data (transient)', 'htl-database-cleaner' ),
				'active' => true,
			);
		}

		if ( 0 === strpos( $name, 'theme_mods_' ) ) {
			$slug  = substr( $name, strlen( 'theme_mods_' ) );
			$theme = wp_get_theme( $slug );

			return array(
				'type'   => 'theme',
				'name'   => $theme->exists() ? $theme->get( 'Name' ) : $slug,
				'active' => get_stylesheet() === $slug || get_template() === $slug,
			);
		}

		$match = $this->match_known( $name );
		if ( null === $match ) {
			$match = $this->match_plugin( $name );
		}
		if ( null !== $match ) {
			return $match;
		}

		return array(
			'type'   => 'unknown',
			'name'   => __( 'Unknown', 'htl-database-cleaner' ),
			'active' => false,
		);
	}

	/**
	 * Matches well-known prefixes.
	 *
	 * @param string $name Option name.
	 * @return array{type:string, name:string, active:bool}|null
	 */
	private function match_known( string $name ): ?array {
		foreach ( self::KNOWN_PREFIXES as $prefix => $plugin ) {
			// Short prefixes such as "wf" must be followed by a separator or capital letter.
			if ( 0 !== strpos( $name, $prefix ) ) {
				continue;
			}

			if ( strlen( $prefix ) < 4 && ! preg_match( '/^' . preg_quote( $prefix, '/' ) . '[_A-Z]/', $name ) ) {
				continue;
			}

			$active = false;
			foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
				if ( 0 === strpos( (string) $file, $plugin[0] . '/' ) ) {
					$active = true;
					break;
				}
			}

			if ( ! $active && is_multisite() ) {
				foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $file ) {
					if ( 0 === strpos( (string) $file, $plugin[0] . '/' ) ) {
						$active = true;
						break;
					}
				}
			}

			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$installed = false;
			foreach ( array_keys( get_plugins() ) as $file ) {
				if ( 0 === strpos( (string) $file, $plugin[0] . '/' ) ) {
					$installed = true;
					break;
				}
			}

			return array(
				'type'      => 'plugin',
				'name'      => $plugin[1],
				'active'    => $active,
				'installed' => $installed,
				'folder'    => $plugin[0],
			);
		}

		return null;
	}

	/**
	 * Matches an option name to an installed plugin by its folder name.
	 *
	 * @param string $name Option name.
	 * @return array{type:string, name:string, active:bool}|null
	 */
	private function match_plugin( string $name ): ?array {
		static $plugins = null;

		if ( null === $plugins ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$plugins = array();
			foreach ( get_plugins() as $file => $data ) {
				$slug = strtolower( dirname( $file ) );
				if ( '.' === $slug ) {
					$slug = strtolower( basename( $file, '.php' ) );
				}

				$keys = array_unique(
					array(
						str_replace( '-', '_', $slug ),
						str_replace( array( '-', '_' ), '', $slug ),
						str_replace( '-', '_', strtolower( (string) $data['TextDomain'] ) ),
					)
				);

				foreach ( $keys as $key ) {
					if ( strlen( $key ) >= 4 ) {
						$plugins[ $key ] = array(
							'name' => (string) $data['Name'],
							'file' => (string) $file,
						);
					}
				}
			}

			// Longest keys first, so "woocommerce_payments" wins over "woocommerce".
			uksort(
				$plugins,
				static function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
		}

		$lower = strtolower( ltrim( $name, '_' ) );
		foreach ( $plugins as $key => $plugin ) {
			if ( 0 === strpos( $lower, $key ) ) {
				return array(
					'type'      => 'plugin',
					'name'      => $plugin['name'],
					'active'    => is_plugin_active( $plugin['file'] ) || is_plugin_active_for_network( $plugin['file'] ),
					'installed' => true,
					'folder'    => dirname( $plugin['file'] ),
				);
			}
		}

		return null;
	}
}
