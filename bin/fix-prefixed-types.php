<?php
/**
 * Repair return types that Strauss 0.27.4 shortens to a namespace.
 *
 * Strauss rewrites a return type such as `: ZipStream` to the package
 * namespace (`Cokama\...\Vendor\ZipStream`) instead of the class
 * (`Cokama\...\Vendor\ZipStream\ZipStream`) when the class name matches the
 * package name. The result parses but fails at runtime. This script finds
 * every return type that points at a namespace rather than a class and adds
 * the class segment.
 *
 * Usage: php bin/fix-prefixed-types.php vendor-prefixed
 *
 * @package Cokama\SpreadsheetTables
 */

$target = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : 'vendor-prefixed';
if ( ! is_dir( $target ) ) {
	fwrite( STDERR, "Missing {$target}. Run Strauss first.\n" );
	exit( 1 );
}

$files = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
);

$classes = array();
$paths   = array();
foreach ( $files as $file ) {
	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$code = (string) file_get_contents( $file->getPathname() );
	if ( ! preg_match( '/^namespace\s+([^;]+);/m', $code, $ns ) ) {
		continue;
	}
	$paths[] = $file->getPathname();
	if ( preg_match_all( '/^(?:final\s+|abstract\s+)?(?:class|interface|trait)\s+([A-Za-z0-9_]+)/m', $code, $matches ) ) {
		foreach ( $matches[1] as $name ) {
			$classes[ trim( $ns[1] ) . '\\' . $name ] = true;
		}
	}
}

$fixed = 0;
foreach ( $paths as $path ) {
	$code = (string) file_get_contents( $path );
	$new  = preg_replace_callback(
		'/\)\s*:\s*(Cokama\\\\[A-Za-z0-9_\\\\]+)\s*(?=\s*[;{])/',

		static function ( $match ) use ( $classes ) {
			$type = $match[1];
			if ( isset( $classes[ $type ] ) ) {
				return $match[0];
			}
			$parts = explode( '\\', $type );
			$guess = $type . '\\' . end( $parts );
			if ( isset( $classes[ $guess ] ) ) {
				return str_replace( $type, '\\' . $guess, $match[0] );
			}

			return $match[0];
		},
		$code
	);

	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $path, $new );
		++$fixed;
	}
}

echo "Fixed return types in {$fixed} file(s).\n";
