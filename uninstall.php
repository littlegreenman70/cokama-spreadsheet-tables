<?php
/**
 * Uninstall: removes tables and data only when the site owner asked for it.
 *
 * @package Cokama\SpreadsheetTables
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cokama_st_settings = get_option( 'cokama_st_settings', array() );
$cokama_st_remove   = is_array( $cokama_st_settings ) && ! empty( $cokama_st_settings['remove_on_uninstall'] );

if ( ! $cokama_st_remove ) {
	return;
}

$cokama_st_dir      = plugin_dir_path( __FILE__ );
$cokama_st_autoload = $cokama_st_dir . 'vendor-prefixed/autoload.php';
if ( is_readable( $cokama_st_autoload ) ) {
	require_once $cokama_st_autoload;
	require_once $cokama_st_dir . 'src/Support/Autoload.php';
	\Cokama\SpreadsheetTables\Support\Autoload::register();
} else {
	require_once $cokama_st_dir . 'vendor/autoload.php';
}

if ( class_exists( '\Cokama\SpreadsheetTables\Storage\Tables' ) ) {
	$cokama_st_tables = new \Cokama\SpreadsheetTables\Storage\Tables();
	$cokama_st_tables->uninstall();
}

delete_option( 'cokama_st_settings' );
delete_option( 'cokama_st_table_version' );
delete_transient( 'cokama_st_usage_map' );

global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own caches.
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_cokama_st_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cokama_st_' ) . '%'
	)
);
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of this plugin's own user meta.
	$wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'cokama_st_pro_dismissed' )
);

$cokama_st_uploads = wp_upload_dir();
$cokama_st_folder  = trailingslashit( $cokama_st_uploads['basedir'] ) . 'cokama-spreadsheet-tables';
if ( is_dir( $cokama_st_folder ) ) {
	$cokama_st_items = glob( $cokama_st_folder . '/*' );
	foreach ( (array) $cokama_st_items as $cokama_st_item ) {
		if ( is_file( $cokama_st_item ) ) {
			wp_delete_file( $cokama_st_item );
		}
	}
	// Remove the (now empty) folder without touching anything above it.
	@rmdir( $cokama_st_folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing our own empty folder during uninstall.
}
