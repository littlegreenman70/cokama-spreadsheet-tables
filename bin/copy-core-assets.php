<?php
/**
 * Copy the Cokama Tools core CSS and JS into vendor-prefixed/assets.
 *
 * Strauss moves the PHP classes; the core admin styles stay plain files.
 *
 * Usage: php bin/copy-core-assets.php vendor-prefixed
 *
 * @package Cokama\SpreadsheetTables
 */

$target = isset( $argv[1] ) ? $argv[1] : 'vendor-prefixed';
$cwd    = (string) getcwd();
$src    = $cwd . '/vendor/cokama/tools-core/assets';
$dst    = $cwd . '/' . $target . '/assets';

if ( ! is_dir( $src ) ) {
	fwrite( STDERR, "Assets source missing: {$src}\n" );
	exit( 1 );
}

foreach ( array( 'css', 'js' ) as $type ) {
	$dir = $dst . '/' . $type;
	if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
		fwrite( STDERR, "Could not create {$dir}\n" );
		exit( 1 );
	}
	foreach ( glob( $src . '/' . $type . '/*' ) as $file ) {
		copy( $file, $dir . '/' . basename( $file ) );
	}
}

echo "Copied core assets to {$dst}\n";
