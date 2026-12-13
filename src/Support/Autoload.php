<?php
/**
 * Autoloading for the plugin's own classes and the prefixed engine.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's own autoloader for `Cokama\SpreadsheetTables\`.
 *
 * The bundled engine lives under `Cokama\SpreadsheetTables\Vendor\...` and is
 * loaded by Strauss's autoloader; this loader skips that prefix.
 */
final class Autoload {

	/**
	 * Register both loaders. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		spl_autoload_register( array( __CLASS__, 'plugin' ) );
	}

	/**
	 * Load a plugin class from src/.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function plugin( $class_name ) {
		$prefix = 'Cokama\\SpreadsheetTables\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		if ( 0 === strpos( $relative, 'Vendor\\' ) || '' === $relative ) {
			return;
		}

		$file = COKAMA_ST_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
