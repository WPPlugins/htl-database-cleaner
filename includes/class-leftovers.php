<?php
/**
 * Plugin leftovers.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and removes what plugins leave behind: settings, scheduled tasks
 * and database tables.
 *
 * Only items that can be attributed to a plugin that is not active are
 * offered. Items of plugins that are still installed (but switched off) are
 * listed but never pre-selected. Unknown items are never offered. Every
 * removal is saved to a restore point first — tables with their structure
 * and all rows — so it can be undone.
 */
final class Leftovers {

	/**
	 * Prefixes of shared libraries bundled by many plugins.
	 */
	const SHARED_PREFIXES = array( 'action_scheduler', 'actionscheduler', 'as_', 'fs_', 'freemius', 'tgmpa', 'tgm_', 'redux', 'cmb2', 'carbon_fields', 'wp_', 'widget_', 'theme_mods_', 'transient_', 'site_transient_' );

	/**
	 * Cached name keys of active plugins.
	 *
	 * @var string[]|null
	 */
	private $active_keys = null;

	/**
	 * Autoload report (source detection).
	 *
	 * @var Autoload_Report
	 */
	private $report;

	/**
	 * Restore points.
	 *
	 * @var Restore_Points
	 */
	private $restore;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Tables service.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Constructor.
	 *
	 * @param Autoload_Report $report  Source detection.
	 * @param Restore_Points  $restore Restore points.
	 * @param Logger          $logger  Logger.
	 * @param Tables          $tables  Tables service.
	 */
	public function __construct( Autoload_Report $report, Restore_Points $restore, Logger $logger, Tables $tables ) {
		$this->report  = $report;
		$this->restore = $restore;
		$this->logger  = $logger;
		$this->tables  = $tables;
	}

	/**
	 * Source of a name, when it is a plugin that is not active.
	 *
	 * @param string $name Option name, hook or table name without prefix.
	 * @return array{name:string, installed:bool}|null
	 */
	private function inactive_plugin( string $name ): ?array {
		$lower = strtolower( ltrim( $name, '_' ) );

		// Names used by shared libraries that many plugins bundle (Action Scheduler,
		// Freemius, TGM, Redux, CMB2…) are never attributed to a single plugin.
		foreach ( self::SHARED_PREFIXES as $prefix ) {
			if ( 0 === strpos( $lower, $prefix ) ) {
				return null;
			}
		}

		// Never offer this plugin's own data, or Hash Tech Logic's cache plugin data, as leftovers.
		if ( 0 === strpos( $lower, 'htldbc_' ) || 0 === strpos( $lower, 'cache_clearing' ) ) {
			return null;
		}

		$source = $this->report->source( $name );

		if ( 'plugin' !== $source['type'] || ! empty( $source['active'] ) ) {
			return null;
		}

		// If an active plugin has a similar name (for example "jetpack-boost" next to an
		// inactive "jetpack"), the data may still be in use: never offer it.
		$folder = isset( $source['folder'] ) ? strtolower( (string) $source['folder'] ) : '';
		foreach ( $this->active_keys() as $key ) {
			if ( 0 === strpos( $lower, $key ) ) {
				return null;
			}

			$folder_key = str_replace( '-', '_', $folder );
			if ( '' !== $folder_key && ( 0 === strpos( $key, $folder_key ) || 0 === strpos( $folder_key, $key ) ) ) {
				return null;
			}
		}

		return array(
			'name'      => (string) $source['name'],
			'installed' => ! empty( $source['installed'] ),
		);
	}

	/**
	 * Name keys of every active plugin (folder name and text domain variants).
	 *
	 * @return string[]
	 */
	private function active_keys(): array {
		if ( null !== $this->active_keys ) {
			return $this->active_keys;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$plugins = get_plugins();
		$keys    = array();

		foreach ( array_unique( array_map( 'strval', $active ) ) as $file ) {
			$slug = strtolower( '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file ) );
			$keys = array_merge(
				$keys,
				array(
					str_replace( '-', '_', $slug ),
					str_replace( array( '-', '_' ), '', $slug ),
					isset( $plugins[ $file ]['TextDomain'] ) ? str_replace( '-', '_', strtolower( (string) $plugins[ $file ]['TextDomain'] ) ) : '',
				)
			);
		}

		$this->active_keys = array_values(
			array_filter(
				array_unique( $keys ),
				static function ( $key ) {
					return strlen( $key ) >= 3;
				}
			)
		);

		return $this->active_keys;
	}

	/**
	 * Everything found, grouped by kind.
	 *
	 * @return array{options:array, cron:array, tables:array}
	 */
	public function find(): array {
		global $wpdb;

		$found = array(
			'options' => array(),
			'cron'    => array(),
			'tables'  => array(),
		);

		// Settings.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name", $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live list.
		foreach ( (array) $rows as $row ) {
			$plugin = $this->inactive_plugin( (string) $row->option_name );
			if ( null !== $plugin ) {
				$found['options'][ (string) $row->option_name ] = array(
					'key'       => (string) $row->option_name,
					'label'     => (string) $row->option_name,
					'size'      => (int) $row->size,
					'plugin'    => $plugin['name'],
					'installed' => $plugin['installed'],
				);
			}
		}

		// Scheduled tasks no plugin handles any more.
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				// WordPress's own tasks may only be registered on some screens; never offer them.
				if ( has_action( $hook ) || self::is_core_hook( (string) $hook ) ) {
					continue;
				}

				$plugin = $this->inactive_plugin( (string) $hook );

				foreach ( (array) $events as $event ) {
					$args = isset( $event['args'] ) ? (array) $event['args'] : array();
					$key  = self::cron_key( (int) $timestamp, (string) $hook, $args );

					$found['cron'][ $key ] = array(
						'key'       => $key,
						'label'     => (string) $hook,
						'time'      => (int) $timestamp,
						'schedule'  => isset( $event['schedule'] ) && $event['schedule'] ? (string) $event['schedule'] : '',
						'interval'  => isset( $event['interval'] ) ? (int) $event['interval'] : 0,
						'args'      => $args,
						'plugin'    => null !== $plugin ? $plugin['name'] : '',
						'installed' => null !== $plugin && $plugin['installed'],
					);
				}
			}
		}

		// Tables.
		$core   = array_map( 'strval', array_values( $wpdb->tables( 'all' ) ) );
		$prefix = $wpdb->get_blog_prefix();

		foreach ( $this->tables->all() as $name => $table ) {
			if ( in_array( $name, $core, true ) || Restore_Points::table() === $name ) {
				continue;
			}

			$plugin = $this->inactive_plugin( substr( $name, strlen( $prefix ) ) );
			if ( null === $plugin ) {
				continue;
			}

			$found['tables'][ $name ] = array(
				'key'       => $name,
				'label'     => $name,
				'size'      => (int) $table['size'],
				'rows'      => (int) $table['rows'],
				'plugin'    => $plugin['name'],
				'installed' => $plugin['installed'],
			);
		}

		return $found;
	}

	/**
	 * Whether a scheduled hook belongs to WordPress itself.
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	private static function is_core_hook( string $hook ): bool {
		$core = array( 'delete_expired_transients', 'recovery_mode_clean_expired_keys', 'update_network_counts', 'importer_scheduled_cleanup', 'upgrader_scheduled_cleanup', 'do_pings', 'publish_future_post' );

		return 0 === strpos( $hook, 'wp_' ) || 0 === strpos( $hook, 'wp-' ) || in_array( $hook, $core, true );
	}

	/**
	 * Stable key of a scheduled event.
	 *
	 * @param int               $timestamp Time.
	 * @param string            $hook      Hook.
	 * @param array<int, mixed> $args      Arguments.
	 * @return string
	 */
	public static function cron_key( int $timestamp, string $hook, array $args ): string {
		return substr( md5( $timestamp . '|' . $hook . '|' . maybe_serialize( $args ) ), 0, 16 );
	}

	/**
	 * Keeps only selected keys that exist in the current list (and can be removed).
	 *
	 * @param mixed $selection Raw selection: array( 'options' => [], 'cron' => [], 'tables' => [] ).
	 * @return array{options:array, cron:array, tables:array} Matching items.
	 */
	public function filter( $selection ): array {
		$found     = $this->find();
		$selection = is_array( $selection ) ? $selection : array();
		$out       = array(
			'options' => array(),
			'cron'    => array(),
			'tables'  => array(),
		);

		// Tables of other plugins are only listed, never removed here.
		foreach ( array( 'options', 'cron' ) as $kind ) {
			$keys = isset( $selection[ $kind ] ) && is_array( $selection[ $kind ] ) ? array_map( 'strval', array_filter( $selection[ $kind ], 'is_scalar' ) ) : array();

			foreach ( $keys as $key ) {
				if ( isset( $found[ $kind ][ $key ] ) ) {
					$out[ $kind ][ $key ] = $found[ $kind ][ $key ];
				}
			}
		}

		return $out;
	}

	/**
	 * Removes the selected leftovers.
	 *
	 * @param mixed $selection Raw selection.
	 * @return array<string, mixed> Result.
	 */
	public function remove( $selection ): array {
		global $wpdb;

		$items  = $this->filter( $selection );
		$start  = microtime( true );
		$result = array(
			'type'     => 'leftovers',
			'trigger'  => 'manual',
			'time'     => time(),
			'status'   => 'nothing',
			'duration' => 0.0,
			'deleted'  => 0,
			'items'    => array(),
		);
		$total  = count( $items['options'] ) + count( $items['cron'] );

		if ( 0 === $total ) {
			return $result;
		}

		if ( ! Lock::acquire() ) {
			$result['status'] = 'busy';
			return $result;
		}

		$point = $this->restore->begin();

		if ( $this->restore->enabled() && '' === $point ) {
			Lock::release();
			$result['status']  = 'failed';
			$result['items'][] = self::row( 'restore_point', __( 'Restore point', 'htl-database-cleaner' ), 'failed', 0, 0, $total, $this->restore->error() . ' ' . __( 'Nothing was removed.', 'htl-database-cleaner' ) );
			$this->logger->add( $result );

			return $result;
		}

		$suppressed = $wpdb->suppress_errors( true );
		$counts     = array(
			'options' => array( 0, 0 ),
			'cron'    => array( 0, 0 ),
		);
		$error      = '';

		try {
			foreach ( $items['options'] as $name => $item ) {
				$kept = $this->restore->store( Snapshot::options( array( $name ) ) );
				if ( null === $kept ) {
					$error = $this->restore->error();
					break;
				}

				if ( delete_option( $name ) ) {
					++$counts['options'][0];
				} else {
					$this->restore->discard( $kept );
					++$counts['options'][1];
				}
			}

			if ( '' === $error ) {
				foreach ( $items['cron'] as $item ) {
					$kept = $this->restore->store(
						array(
							array(
								'cron',
								array(
									'time'     => $item['time'],
									'hook'     => $item['label'],
									'schedule' => $item['schedule'],
									'args'     => $item['args'],
								),
							),
						)
					);
					if ( null === $kept ) {
						$error = $this->restore->error();
						break;
					}

					if ( true === wp_unschedule_event( $item['time'], $item['label'], $item['args'], true ) ) {
						++$counts['cron'][0];
					} else {
						$this->restore->discard( $kept );
						++$counts['cron'][1];
					}
				}
			}
		} finally {
			$wpdb->suppress_errors( $suppressed );
			Lock::release();
		}

		$labels = array(
			'options' => __( 'Plugin settings', 'htl-database-cleaner' ),
			'cron'    => __( 'Scheduled tasks', 'htl-database-cleaner' ),
		);

		foreach ( $counts as $kind => $count ) {
			$wanted = count( $items[ $kind ] );
			if ( 0 === $wanted ) {
				continue;
			}

			list( $done, $failed ) = $count;
			$left                  = $wanted - $done - $failed;

			if ( '' !== $error && $left > 0 ) {
				$status = $done > 0 ? 'partial' : 'failed';
				/* translators: 1: Number removed, 2: Error message. */
				$message = sprintf( __( 'Removed %1$s, then stopped: %2$s', 'htl-database-cleaner' ), number_format_i18n( $done ), $error );
			} elseif ( $failed > 0 ) {
				$status = $done > 0 ? 'partial' : 'failed';
				/* translators: 1: Number removed, 2: Number that could not be removed. */
				$message = sprintf( __( 'Removed %1$s. %2$s could not be removed.', 'htl-database-cleaner' ), number_format_i18n( $done ), number_format_i18n( $failed ) );
			} else {
				$status = 'done';
				/* translators: %s: Number removed. */
				$message = sprintf( __( 'Removed %s.', 'htl-database-cleaner' ), number_format_i18n( $done ) );
			}

			$result['deleted'] += $done;
			$result['items'][]  = self::row( $kind, $labels[ $kind ], $status, $done, $failed, $left, $message );
		}

		$result['status']   = Cleaner::overall( $result['items'] );
		$result['duration'] = round( microtime( true ) - $start, 2 );

		if ( '' !== $point ) {
			$result['restore'] = $this->restore->finish( $result );
		}
		$this->restore->prune();
		$this->logger->add( $result );

		return $result;
	}

	/**
	 * Result row.
	 *
	 * @param string $id        ID.
	 * @param string $label     Label.
	 * @param string $status    Status.
	 * @param int    $deleted   Removed.
	 * @param int    $failed    Failed.
	 * @param int    $remaining Not processed.
	 * @param string $message   Message.
	 * @return array<string, mixed>
	 */
	private static function row( string $id, string $label, string $status, int $deleted, int $failed, int $remaining, string $message ): array {
		return array(
			'id'        => $id,
			'label'     => $label,
			'before'    => $deleted + $failed + $remaining,
			'deleted'   => $deleted,
			'failed'    => $failed,
			'remaining' => $remaining,
			'status'    => $status,
			'message'   => trim( $message ),
		);
	}
}
