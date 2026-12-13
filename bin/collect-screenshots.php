<?php
/**
 * Collect the wordpress.org screenshot assets.
 *
 * Copies the captured screenshots into .wordpress-org/screenshot-N.png in the
 * same order as the readme, and builds docs/screenshots/contact-sheet.png so
 * every image can be reviewed at once.
 *
 * Run with: php bin/collect-screenshots.php
 *
 * @package Cokama\SpreadsheetTables
 */

$root = dirname( __DIR__ );
$docs = $root . '/docs/screenshots';
$org  = $root . '/.wordpress-org';

/**
 * Readme screenshot order, as captured file names.
 */
$order = array(
	'01-keep-look-desktop.png',
	'02-tables-list.png',
	'03-empty-state.png',
	'04-wizard-step-1.png',
	'05-wizard-step-2.png',
	'06-wizard-step-3.png',
	'07-wizard-step-4.png',
	'08-frontend-striped-desktop.png',
	'09-frontend-phone-cards.png',
	'10-elementor-frontend.png',
	'11-class-timetable-desktop.png',
	'12-class-timetable-phone.png',
);

if ( ! is_dir( $org ) ) {
	mkdir( $org, 0755, true );
}

foreach ( $order as $index => $file ) {
	$source = $docs . '/' . $file;
	if ( ! is_file( $source ) ) {
		fwrite( STDERR, 'Missing screenshot: ' . $file . PHP_EOL );
		exit( 1 );
	}
	$target = $org . '/screenshot-' . ( $index + 1 ) . '.png';
	copy( $source, $target );
	echo 'screenshot-' . ( $index + 1 ) . '.png <- ' . $file . PHP_EOL;
}

/**
 * Build a two-column contact sheet with each file's name above its thumbnail.
 *
 * @param string $docs  Screenshot folder.
 * @param array<int,string> $files Files to include.
 * @return string Path written.
 */
function contact_sheet( $docs, array $files ) {
	$columns = 2;
	$pad     = 18;
	$label_h = 30;
	$max_w   = 620;

	$tiles = array();
	foreach ( $files as $file ) {
		$path = $docs . '/' . $file;
		if ( ! is_file( $path ) ) {
			continue;
		}
		$image = imagecreatefrompng( $path );
		if ( ! $image ) {
			continue;
		}
		$width  = imagesx( $image );
		$height = imagesy( $image );
		$scale  = min( 1, $max_w / $width );
		$thumb  = imagescale( $image, (int) round( $width * $scale ), (int) round( $height * $scale ) );
		$tiles[] = array(
			'name'  => $file,
			'image' => $thumb,
			'w'     => imagesx( $thumb ),
			'h'     => imagesy( $thumb ),
		);
		imagedestroy( $image );
	}

	$column_w = $max_w + $pad * 2;
	$rows     = (int) ceil( count( $tiles ) / $columns );

	$height = $pad * 2;
	for ( $r = 0; $r < $rows; $r++ ) {
		$row_h = 0;
		for ( $c = 0; $c < $columns; $c++ ) {
			$i = $r * $columns + $c;
			if ( isset( $tiles[ $i ] ) ) {
				$row_h = max( $row_h, $tiles[ $i ]['h'] );
			}
		}
		$height += $label_h + $row_h + $pad;
	}

	$sheet = imagecreatetruecolor( $column_w * $columns, $height );
	$white = imagecolorallocate( $sheet, 255, 255, 255 );
	imagefilledrectangle( $sheet, 0, 0, imagesx( $sheet ), imagesy( $sheet ), $white );
	$ink = imagecolorallocate( $sheet, 29, 35, 39 );
	$font = null;
	foreach ( array( '/System/Library/Fonts/Supplemental/Arial.ttf', '/System/Library/Fonts/Helvetica.ttc' ) as $candidate ) {
		if ( is_file( $candidate ) ) {
			$font = $candidate;
			break;
		}
	}

	$y = $pad;
	for ( $r = 0; $r < $rows; $r++ ) {
		$row_h = 0;
		for ( $c = 0; $c < $columns; $c++ ) {
			$i = $r * $columns + $c;
			if ( isset( $tiles[ $i ] ) ) {
				$row_h = max( $row_h, $tiles[ $i ]['h'] );
			}
		}

		for ( $c = 0; $c < $columns; $c++ ) {
			$i = $r * $columns + $c;
			if ( ! isset( $tiles[ $i ] ) ) {
				continue;
			}
			$x = $c * $column_w + $pad;
			if ( $font ) {
				imagettftext( $sheet, 13, 0, $x, $y + 16, $ink, $font, $tiles[ $i ]['name'] );
			} else {
				imagestring( $sheet, 4, $x, $y + 4, $tiles[ $i ]['name'], $ink );
			}
			imagecopy( $sheet, $tiles[ $i ]['image'], $x, $y + $label_h, 0, 0, $tiles[ $i ]['w'], $tiles[ $i ]['h'] );
			imagerectangle( $sheet, $x - 1, $y + $label_h - 1, $x + $tiles[ $i ]['w'], $y + $label_h + $tiles[ $i ]['h'], imagecolorallocate( $sheet, 196, 196, 196 ) );
		}

		$y += $label_h + $row_h + $pad;
	}

	$path = $docs . '/contact-sheet.png';
	imagepng( $sheet, $path );
	imagedestroy( $sheet );
	foreach ( $tiles as $tile ) {
		imagedestroy( $tile['image'] );
	}

	return $path;
}

$sheet = contact_sheet( $docs, $order );
echo 'Contact sheet: ' . $sheet . PHP_EOL;

$banner = $org . '/banner-772x250.png';
$icon   = $org . '/icon-256x256.png';
echo is_file( $banner ) ? 'banner-772x250.png present' . PHP_EOL : 'banner-772x250.png not created (placeholder left for the owner)' . PHP_EOL;
echo is_file( $icon ) ? 'icon-256x256.png present' . PHP_EOL : 'icon-256x256.png not created (placeholder left for the owner)' . PHP_EOL;
