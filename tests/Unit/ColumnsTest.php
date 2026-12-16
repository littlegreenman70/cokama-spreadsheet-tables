<?php
/**
 * Column settings tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Unit
 */

namespace Cokama\SpreadsheetTables\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Cokama\SpreadsheetTables\Support\Columns;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use PHPUnit\Framework\TestCase;

/**
 * Cleaning and matching saved column metadata.
 */
final class ColumnsTest extends TestCase {

	/**
	 * Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_strip_all_tags' )->alias(
			static function ( $value ) {
				return strip_tags( (string) $value );
			}
		);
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
	 * Bad keys and duplicate keys are dropped.
	 *
	 * @return void
	 */
	public function test_normalise_drops_bad_and_duplicate_keys() {
		$columns = Columns::normalise(
			array(
				array( 'key' => 'Name!' ),
				array( 'key' => 'name' ),
				array( 'key' => 'name' ),
				array( 'key' => '' ),
			)
		);

		$this->assertSame( array( 'name' ), array_column( $columns, 'key' ) );
	}

	/**
	 * Labels lose markup and types are validated.
	 *
	 * @return void
	 */
	public function test_normalise_cleans_label_and_type() {
		$columns = Columns::normalise(
			array(
				array(
					'key'   => 'price',
					'label' => ' <b>Price</b> ',
					'type'  => 'made-up',
				),
			)
		);

		$this->assertSame( 'Price', $columns[0]['label'] );
		$this->assertSame( 'text', $columns[0]['type'] );
	}

	/**
	 * Matching keeps saved presentation and adds new columns.
	 *
	 * @return void
	 */
	public function test_match_table_keeps_saved_settings() {
		$table = new TableData(
			array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Name', 'type' => 'text' ),
					array( 'key' => 'notes', 'label' => 'Notes', 'type' => 'long_text' ),
				),
				'rows'    => array(),
			)
		);

		$matched = Columns::match_table(
			array(
				array(
					'key'    => 'name',
					'label'  => 'Full name',
					'type'   => 'text',
					'hidden' => true,
					'width'  => 120,
				),
			),
			$table
		);

		$this->assertSame( 'Full name', $matched[0]['label'] );
		$this->assertTrue( $matched[0]['hidden'] );
		$this->assertSame( 'notes', $matched[1]['key'] );
		$this->assertFalse( $matched[1]['hidden'] );
	}
}
