<?php
/**
 * Export tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Unit
 */

namespace Cokama\SpreadsheetTables\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Cokama\SpreadsheetTables\Export\Exporter;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * CSV guard and XLSX structure.
 */
final class ExporterTest extends TestCase {

	/**
	 * Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A table with a formula, a number and a money cell.
	 *
	 * @return TableData
	 */
	private function table() {
		return new TableData(
			array(
				'header_rows' => 1,
				'columns'     => array(
					array( 'key' => 'room', 'label' => 'Room' ),
					array( 'key' => 'price', 'label' => 'Price' ),
				),
				'rows'        => array(
					array(
						array( 'v' => 'Room', 'f' => 'Room' ),
						array( 'v' => 'Price', 'f' => 'Price' ),
					),
					array(
						array( 'v' => '=1+1', 'f' => '=1+1' ),
						array( 'v' => 120, 'f' => '120' ),
					),
					array(
						array( 'v' => 'Main hall', 'f' => 'Main hall' ),
						array( 'v' => 200, 'f' => '€200.00' ),
					),
				),
			)
		);
	}

	/**
	 * CSV cells that start with a formula character are made inert.
	 *
	 * @return void
	 */
	public function test_csv_guards_formula_starters() {
		$settings = array(
			'header_rows' => 1,
			'columns'     => array(
				array( 'key' => 'room', 'label' => 'Room', 'hidden' => false ),
				array( 'key' => 'price', 'label' => 'Price', 'hidden' => false ),
			),
		);

		$csv = Exporter::csv( $this->table(), $settings );

		$this->assertStringContainsString( "'=1+1", $csv );
		$this->assertStringNotContainsString( ',=1+1', $csv );
	}

	/**
	 * Only the requested data rows are exported.
	 *
	 * @return void
	 */
	public function test_rows_can_be_limited_to_visible_positions() {
		$settings = array( 'header_rows' => 1 );

		$rows = Exporter::rows( $this->table(), $settings, array( 1 ) );

		$this->assertCount( 1, $rows );
		$this->assertSame( 'Main hall', $rows[0][0] );
	}

	/**
	 * The XLSX is a real workbook with the header and the rows.
	 *
	 * @return void
	 */
	public function test_xlsx_is_a_readable_workbook() {
		$bytes = Exporter::xlsx( $this->table(), array( 'header_rows' => 1 ) );
		$path  = tempnam( sys_get_temp_dir(), 'cokama-xlsx-' );
		file_put_contents( $path, $bytes );

		$zip = new ZipArchive();
		$this->assertTrue( true === $zip->open( $path ) );

		$sheet   = (string) $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		$strings = (string) $zip->getFromName( 'xl/sharedStrings.xml' );
		$zip->close();
		unlink( $path );

		$this->assertStringContainsString( '<worksheet', $sheet );
		$this->assertStringContainsString( 'Room', $strings );
		$this->assertStringContainsString( 'Main hall', $strings );
		$this->assertStringNotContainsString( '<f>', $sheet );
	}
}
