<?php
/**
 * Class autoloader.
 *
 * @package HTL_DB_Cleaner
 */

namespace HTL_DB_Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Loads plugin classes from WordPress-style file names.
 *
 * HTL_DB_Cleaner\Items\Orphan_Postmeta -> includes/items/class-orphan-postmeta.php
 * HTL_DB_Cleaner\Admin\Admin            -> admin/class-admin.php
 * HTL_DB_Cleaner\Items\Item_Interface   -> includes/items/interface-item.php
 */
final class Autoloader {

	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Loads a class file if the class belongs to this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$name  = strtolower( str_replace( '_', '-', (string) array_pop( $parts ) ) );
		$dirs  = array_map(
			static function ( $part ) {
				return strtolower( str_replace( '_', '-', $part ) );
			},
			$parts
		);

		if ( isset( $dirs[0] ) && 'admin' === $dirs[0] ) {
			$base = HTLDBC_DIR . implode( '/', $dirs ) . '/';
		} else {
			$base = HTLDBC_DIR . 'includes/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' );
		}

		$type = '-interface' === substr( $name, -10 ) ? 'interface' : 'class';
		if ( 'interface' === $type ) {
			$name = substr( $name, 0, -10 );
		}

		$file = $base . $type . '-' . $name . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
