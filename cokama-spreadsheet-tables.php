<?php
/**
 * Plugin Name:       Cokama Spreadsheet Tables
 * Plugin URI:        https://cokama.com/plugins/cokama-spreadsheet-tables/
 * Description:       Turn Excel, ODS or CSV spreadsheets into responsive, searchable tables that keep the sheet's colours, fonts and borders.
 * Version:           1.2.22
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            iWorks Ireland
 * Author URI:        https://cokama.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cokama-spreadsheet-tables
 * Domain Path: /languages
 *
 * @package Cokama\SpreadsheetTables
 */

defined( 'ABSPATH' ) || exit;

define( 'COKAMA_ST_VERSION', '1.2.22' );
define( 'COKAMA_ST_FILE', __FILE__ );
define( 'COKAMA_ST_DIR', plugin_dir_path( __FILE__ ) );
define( 'COKAMA_ST_URL', plugin_dir_url( __FILE__ ) );
define( 'COKAMA_ST_SLUG', 'cokama-spreadsheet-tables' );
define( 'COKAMA_ST_PREFIX', 'cokama_st_' );

$cokama_st_autoload = COKAMA_ST_DIR . 'vendor-prefixed/autoload.php';
if ( is_readable( $cokama_st_autoload ) ) {
	require_once $cokama_st_autoload;
	require_once COKAMA_ST_DIR . 'src/Support/Autoload.php';
	Cokama\SpreadsheetTables\Support\Autoload::register();
} else {
	require_once COKAMA_ST_DIR . 'vendor/autoload.php';
}

register_activation_hook( __FILE__, array( 'Cokama\\SpreadsheetTables\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Cokama\\SpreadsheetTables\\Plugin', 'deactivate' ) );

add_action( 'init', array( 'Cokama\\SpreadsheetTables\\Plugin', 'boot' ), -1 );
