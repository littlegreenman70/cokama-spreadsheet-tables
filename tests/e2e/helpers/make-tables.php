<?php
/**
 * Create tables from fixture files for the screenshot capture.
 *
 * Usage:
 *   COKAMA_CAPTURE_TABLES='[{"title":"Opening hours","file":"/abs/opening-hours.csv","settings":{}}]' \
 *     wp --path=/path/to/site eval-file tests/e2e/helpers/make-tables.php
 *
 * Prints a JSON array of created post ids.
 *
 * @package Cokama\SpreadsheetTables
 */

use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Tables;

$spec = json_decode( (string) getenv( 'COKAMA_CAPTURE_TABLES' ), true );
if ( ! is_array( $spec ) ) {
	echo '[]';
	return;
}

$importer = new Importer();
$tables   = new Tables();
$ids      = array();

foreach ( $spec as $item ) {
	$file = isset( $item['file'] ) ? (string) $item['file'] : '';
	if ( ! is_readable( $file ) ) {
		$ids[] = 0;
		continue;
	}

	$table    = $importer->read_file( $file, basename( $file ) );
	$settings = array_merge(
		array(
			'columns'     => $importer->column_settings( $table ),
			'header_rows' => $table->header_rows(),
		),
		isset( $item['settings'] ) && is_array( $item['settings'] ) ? $item['settings'] : array()
	);

	$ids[] = (int) $tables->save( 0, isset( $item['title'] ) ? (string) $item['title'] : 'Table', $table, $settings );
}

echo wp_json_encode( $ids );
