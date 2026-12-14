<?php
/**
 * Prefix Composer's generated loader class so every class under
 * vendor-prefixed/ carries the plugin's Strauss prefix.
 *
 * Usage: php bin/prefix-composer-loader.php vendor-prefixed <class-prefix>
 *
 * @package Cokama\Import\Tools
 */

$target = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : 'vendor-prefixed';
$prefix = isset( $argv[2] ) ? $argv[2] : '';

$real = $target . '/composer/autoload_real.php';
if ( ! is_file( $real ) ) {
	fwrite( STDERR, "Missing {$real}\n" );
	exit( 1 );
}

$code = (string) file_get_contents( $real );
if ( preg_match( '/class\s+(ComposerAutoloaderInit[0-9a-f]+)/', $code, $match ) ) {
	$old = $match[1];
	$new = $prefix . $old;
	file_put_contents( $real, str_replace( $old, $new, $code ) );
	$autoload = $target . '/autoload.php';
	if ( is_file( $autoload ) ) {
		file_put_contents( $autoload, str_replace( $old, $new, (string) file_get_contents( $autoload ) ) );
	}
	echo "Prefixed {$old} as {$new}\n";
} else {
	echo "Composer loader already prefixed.\n";
}
