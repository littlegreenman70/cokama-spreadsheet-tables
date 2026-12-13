<?php
/**
 * PHPUnit bootstrap for unit and integration runs.
 *
 * @package Cokama\SpreadsheetTables\Tests
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
$cokama_st_suite = getenv( 'COKAMA_ST_TESTSUITE' );
if ( ! $cokama_st_suite ) {
	$cokama_st_suite = 'unit';
}

if ( 'integration' !== $cokama_st_suite ) {
	defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/tests/wordpress/wordpress/' );
	define( 'COKAMA_ST_VERSION', '1.2.21' );
	define( 'COKAMA_ST_FILE', dirname( __DIR__ ) . '/cokama-spreadsheet-tables.php' );
	define( 'COKAMA_ST_DIR', dirname( __DIR__ ) . '/' );
	define( 'COKAMA_ST_URL', 'https://example.test/wp-content/plugins/cokama-spreadsheet-tables/' );
	define( 'COKAMA_ST_SLUG', 'cokama-spreadsheet-tables' );
	define( 'COKAMA_ST_PREFIX', 'cokama_st_' );
}

if ( 'integration' === $cokama_st_suite ) {
	$cokama_st_wp_tests = getenv( 'WP_TESTS_DIR' );
	if ( ! $cokama_st_wp_tests ) {
		$cokama_st_wp_tests = dirname( __DIR__ ) . '/tests/wordpress/wordpress-tests-lib';
	}
	if ( ! is_readable( $cokama_st_wp_tests . '/includes/functions.php' ) ) {
		fwrite( STDERR, "WP test suite not found at {$cokama_st_wp_tests}.\n" );
		exit( 1 );
	}

	if ( ! defined( 'DOING_AJAX' ) ) {
		define( 'DOING_AJAX', true );
	}

	require_once $cokama_st_wp_tests . '/includes/functions.php';

	tests_add_filter(
		'muplugins_loaded',
		static function () {
			require_once dirname( __DIR__ ) . '/cokama-spreadsheet-tables.php';
		}
	);

	require_once $cokama_st_wp_tests . '/includes/bootstrap.php';
}
