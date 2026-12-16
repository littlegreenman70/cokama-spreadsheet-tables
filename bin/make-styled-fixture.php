<?php
/**
 * Build the styled.xlsx fixture used by the tests and the screenshots.
 *
 * Run with: php bin/make-styled-fixture.php
 *
 * The fixture is shaped like a real community hall price list: a merged title,
 * a coloured header row, money and date formatting, and one hyperlinked cell.
 * The plugin's own reader decides how much of that survives.
 *
 * @package Cokama\SpreadsheetTables
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$book  = new Spreadsheet();
$sheet = $book->getActiveSheet();
$sheet->setTitle( 'Prices' );

$rows = array(
	array( 'Community hall price list', '', '', '', '' ),
	array( 'Room', 'Half day', 'Full day', 'From date', 'Book' ),
	array( 'Main hall', 120.0, 200.0, '2026-03-01', 'Book now' ),
	array( 'Meeting room', 45.0, 75.0, '2026-04-15', 'Book now' ),
	array( 'Kitchen', 30.0, 50.0, '2026-05-02', 'Book now' ),
	array( 'Sports hall', 150.0, 260.0, '2026-06-20', 'Book now' ),
);

foreach ( $rows as $r => $row ) {
	foreach ( $row as $c => $value ) {
		if ( '' === $value ) {
			continue;
		}
		$sheet->setCellValueExplicitByColumnAndRow(
			$c + 1,
			$r + 1,
			$value,
			is_float( $value ) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING
		);
	}
}

foreach ( array( 3, 4, 5, 6 ) as $row ) {
	$sheet->getCell( 'D' . $row )->setValue( Date::PHPToExcel( new DateTime( $rows[ $row - 1 ][3] ) ) );
}

$sheet->mergeCells( 'A1:E1' );
$sheet->getStyle( 'A1:E1' )->getFont()->setSize( 16 )->setBold( true )->getColor()->setARGB( 'FFFFFFFF' );
$sheet->getStyle( 'A1:E1' )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FF1F4E79' );
$sheet->getStyle( 'A1:E1' )->getAlignment()->setHorizontal( Alignment::HORIZONTAL_CENTER );

$sheet->getStyle( 'A2:E2' )->getFont()->setBold( true );
$sheet->getStyle( 'A2:E2' )->getFill()->setFillType( Fill::FILL_SOLID )->getStartColor()->setARGB( 'FFDDEBF7' );
$sheet->getStyle( 'A2:E2' )->getBorders()->getAllBorders()->setBorderStyle( Border::BORDER_THIN )->getColor()->setARGB( 'FF808080' );

$sheet->getStyle( 'B3:C6' )->getNumberFormat()->setFormatCode( '€#,##0.00' );
$sheet->getStyle( 'B3:C6' )->getAlignment()->setHorizontal( Alignment::HORIZONTAL_RIGHT );
$sheet->getStyle( 'D3:D6' )->getNumberFormat()->setFormatCode( 'DD/MM/YYYY' );
$sheet->getCell( 'E3' )->getHyperlink()->setUrl( 'https://cokama.com/' );

foreach ( array( 'A' => 22, 'B' => 13, 'C' => 13, 'D' => 14, 'E' => 14 ) as $column => $width ) {
	$sheet->getColumnDimension( $column )->setWidth( $width );
}

$path = dirname( __DIR__ ) . '/tests/fixtures/styled.xlsx';
( new Xlsx( $book ) )->save( $path );

echo 'Wrote ', $path, ' (', filesize( $path ), " bytes)\n";
