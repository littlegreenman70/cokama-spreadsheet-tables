<?php
/**
 * Importer tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Unit
 */

namespace Cokama\SpreadsheetTables\Tests\Unit;

use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;

/**
 * Column labels for sheets with more than one header row.
 */
final class ImporterTest extends TestCase {

	/**
	 * A merged title above the headings keeps the headings as column labels.
	 *
	 * @return void
	 */
	public function test_header_labels_come_from_the_last_header_row() {
		$table = new TableData(
			array(
				'header_rows' => 2,
				'columns'     => array(
					array( 'key' => 'col_1', 'label' => 'Community hall price list' ),
					array( 'key' => 'col_2', 'label' => 'Column 2' ),
					array( 'key' => 'col_3', 'label' => 'Column 3' ),
				),
				'rows'        => array(
					array(
						array( 'v' => 'Community hall price list', 'f' => 'Community hall price list' ),
						array( 'v' => '', 'f' => '' ),
						array( 'v' => '', 'f' => '' ),
					),
					array(
						array( 'v' => 'Room', 'f' => 'Room' ),
						array( 'v' => 'Half day', 'f' => 'Half day' ),
						array( 'v' => 'Full day', 'f' => 'Full day' ),
					),
					array(
						array( 'v' => 'Main hall', 'f' => 'Main hall' ),
						array( 'v' => '120', 'f' => '€120.00' ),
						array( 'v' => '200', 'f' => '€200.00' ),
					),
				),
			)
		);

		$settings = ( new Importer() )->column_settings( $table );

		$this->assertSame( 'Room', $settings[0]['label'] );
		$this->assertSame( 'Half day', $settings[1]['label'] );
		$this->assertSame( 'Full day', $settings[2]['label'] );
	}
}
