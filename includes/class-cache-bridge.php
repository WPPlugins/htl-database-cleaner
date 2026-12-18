<?php
/**
 * Works together with HTL Clear All Cache.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * After a cleanup removes rows, visitors may still see cached pages built
 * from the old data. When Hash Tech Logic's cache plugin is active (and the
 * setting is on), its public "clear all" function is called.
 */
final class Cache_Bridge {

	/**
	 * Whether the cache plugin's public API is available.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return function_exists( 'cache_clearing_clear_all' );
	}

	/**
	 * Clears all caches through the cache plugin.
	 *
	 * @return string "cleared", "partial", "busy", "failed" or "" when not available.
	 */
	public static function clear(): string {
		if ( ! self::is_available() ) {
			return '';
		}

		try {
			$result = \cache_clearing_clear_all();
			$status = is_object( $result ) && method_exists( $result, 'status' ) ? (string) $result->status() : '';
		} catch ( \Throwable $e ) {
			return 'failed';
		}

		if ( 'success' === $status ) {
			return 'cleared';
		}

		if ( 'busy' === $status ) {
			return 'busy';
		}

		return 'partial' === $status ? 'partial' : 'failed';
	}
}
