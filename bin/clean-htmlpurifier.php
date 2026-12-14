<?php
/**
 * Remove the unprefixed HTMLPurifier duplicate Strauss leaves behind and stop
 * the prefixed Composer autoloader pointing at files that are no longer there.
 *
 * Usage: php bin/clean-htmlpurifier.php vendor-prefixed
 *
 * @package Cokama\SpreadsheetTables
 */

$target = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : 'vendor-prefixed';
$library = $target . '/ezyang/htmlpurifier/library';

if ( ! is_dir( $library ) ) {
	echo "No HTMLPurifier package to clean.\n";
	exit( 0 );
}

$removed = 0;
$unprefixed = $library . '/HTMLPurifier';
if ( is_dir( $unprefixed ) ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $unprefixed, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $files as $file ) {
		if ( $file->isDir() ) {
			rmdir( $file->getPathname() );
		} else {
			unlink( $file->getPathname() );
		}
		++$removed;
	}
	rmdir( $unprefixed );
	++$removed;
}

foreach ( glob( $library . '/HTMLPurifier*.php' ) as $file ) {
	unlink( $file );
	++$removed;
}

$composer = $target . '/composer';

$namespaces = $composer . '/autoload_namespaces.php';
if ( is_file( $namespaces ) ) {
	$code = (string) file_get_contents( $namespaces );
	$new  = preg_replace( '/^\s*\'HTMLPurifier\'\s*=>\s*array\([^\n]+\),\n/m', '', $code );
	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $namespaces, $new );
	}
}

$files_map = $composer . '/autoload_files.php';
if ( is_file( $files_map ) ) {
	$code = (string) file_get_contents( $files_map );
	$new  = preg_replace( '/^\s*\'[a-f0-9]+\'\s*=>\s*\$vendorDir\s*\.\s*\'\/ezyang\/htmlpurifier\/library\/HTMLPurifier\.composer\.php\',\n/m', '', $code );
	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $files_map, $new );
	}
}

$static = $composer . '/autoload_static.php';
if ( is_file( $static ) ) {
	$code = (string) file_get_contents( $static );
	$new  = preg_replace( '/^\s*\'[a-f0-9]+\'\s*=>\s*__DIR__\s*\.\s*\'\/\.\.\'\s*\.\s*\'\/ezyang\/htmlpurifier\/library\/HTMLPurifier\.composer\.php\',\n/m', '', $code );
	$new  = preg_replace( '/\n\s*\'H\'\s*=>\s*array \(\s*\'HTMLPurifier\'\s*=>\s*array \(\s*0\s*=>\s*__DIR__ \. \'\/\.\.\' \. \'\/ezyang\/htmlpurifier\/library\',\s*\),\s*\),/s', '', (string) $new );
	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $static, $new );
	}
}

// Strauss rewrote the Bootstrap prefix length as 12 (the length of the old
// HTMLPurifier prefix). Repair it so only prefixed HTMLPurifier classes load.
$vendor_dir = $library . '/Cokama/SpreadsheetTables/Vendor';
$bootstrap  = $vendor_dir . '/HTMLPurifier/Bootstrap.php';
if ( is_file( $bootstrap ) ) {
	$code = (string) file_get_contents( $bootstrap );
	$new  = str_replace(
		"realpath(dirname(__FILE__) . '/..')",
		"realpath(dirname(__FILE__) . '/../../../..')",
		$code
	);
	$new  = str_replace(
		"strncmp('Cokama_SpreadsheetTables_Vendor_HTMLPurifier', \$class, 12) !== 0",
		"strncmp('Cokama_SpreadsheetTables_Vendor_HTMLPurifier', \$class, 44) !== 0",
		(string) $new
	);
	$new  = str_replace(
		"strncmp('HTMLPurifier_Language_', \$class, 22) === 0",
		"strncmp('Cokama_SpreadsheetTables_Vendor_HTMLPurifier_Language_', \$class, 54) === 0",
		(string) $new
	);
	$new  = str_replace(
		"substr(\$class, 22)",
		"substr(\$class, 54)",
		(string) $new
	);
	$new  = str_replace(
		"\$file = 'HTMLPurifier/Language/classes/' . \$code . '.php';",
		"\$file = 'Cokama/SpreadsheetTables/Vendor/HTMLPurifier/Language/messages/' . \$code . '.php';",
		(string) $new
	);
	if ( $new !== $code ) {
		file_put_contents( $bootstrap, $new );
	}
}

if ( is_dir( $vendor_dir ) ) {
	$prefixed_files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $vendor_dir, FilesystemIterator::SKIP_DOTS )
	);
	foreach ( $prefixed_files as $file ) {
		if ( 'php' !== strtolower( $file->getExtension() ) ) {
			continue;
		}
		$path = $file->getPathname();
		$code = (string) file_get_contents( $path );
		$new  = str_replace(
			"COKAMA_ST_HTMLPURIFIER_PREFIX . '/HTMLPurifier",
			"COKAMA_ST_HTMLPURIFIER_PREFIX . '/Cokama/SpreadsheetTables/Vendor/HTMLPurifier",
			$code
		);
		if ( $new !== $code ) {
			file_put_contents( $path, $new );
		}
	}
}

// Prefix the generated Composer loader class and drop the global Stringable
// stub, so every declaration under vendor-prefixed/ is prefixed.
$loader_class = null;
$real         = $composer . '/autoload_real.php';
if ( is_file( $real ) ) {
	$code = (string) file_get_contents( $real );
	if ( preg_match( '/class\s+(ComposerAutoloaderInit[0-9a-f]+)/', $code, $match ) ) {
		$loader_class = $match[1];
		$prefixed     = 'Cokama_SpreadsheetTables_Vendor_' . $loader_class;
		$code         = str_replace( $loader_class, $prefixed, $code );
		file_put_contents( $real, $code );
		$autoload = $target . '/autoload.php';
		if ( is_file( $autoload ) ) {
			file_put_contents( $autoload, str_replace( $loader_class, $prefixed, (string) file_get_contents( $autoload ) ) );
		}
	}
}

$classmap = $composer . '/autoload_classmap.php';
if ( is_file( $classmap ) ) {
	$code = (string) file_get_contents( $classmap );
	$new  = preg_replace( '/^\s*\'Stringable\'\s*=>[^\n]+\n/m', '', $code );
	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $classmap, $new );
	}
}
$static = $composer . '/autoload_static.php';
if ( is_file( $static ) ) {
	$code = (string) file_get_contents( $static );
	$new  = preg_replace( '/^\s*\'Stringable\'\s*=>[^\n]+\n/m', '', $code );
	if ( is_string( $new ) && $new !== $code ) {
		file_put_contents( $static, $new );
	}
}
$stub = $library . '/../stubs/Stringable.php';
if ( is_file( $target . '/myclabs/php-enum/stubs/Stringable.php' ) ) {
	unlink( $target . '/myclabs/php-enum/stubs/Stringable.php' );
}
$enum = $target . '/myclabs/php-enum/src/Enum.php';
if ( is_file( $enum ) ) {
	$code = (string) file_get_contents( $enum );
	$new  = str_replace( 'implements \\JsonSerializable, \\Stringable', 'implements \\JsonSerializable', $code );
	if ( $new !== $code ) {
		file_put_contents( $enum, $new );
	}
}

echo "Removed {$removed} unprefixed HTMLPurifier path(s) and cleaned autoload maps.\n";
