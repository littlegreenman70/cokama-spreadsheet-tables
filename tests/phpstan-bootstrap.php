<?php
/**
 * PHPStan bootstrap: the plugin's constants and the prefixed engine autoloader.
 *
 * @package Cokama\SpreadsheetTables
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/wordpress-stub/' );
define( 'COKAMA_ST_VERSION', '1.2.22' );
define( 'COKAMA_ST_FILE', dirname( __DIR__ ) . '/cokama-spreadsheet-tables.php' );
define( 'COKAMA_ST_DIR', dirname( __DIR__ ) . '/' );
define( 'COKAMA_ST_URL', 'https://example.test/wp-content/plugins/cokama-spreadsheet-tables/' );
define( 'COKAMA_ST_SLUG', 'cokama-spreadsheet-tables' );
define( 'COKAMA_ST_PREFIX', 'cokama_st_' );

require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
require_once dirname( __DIR__ ) . '/src/Support/Autoload.php';

\Cokama\SpreadsheetTables\Support\Autoload::register();
