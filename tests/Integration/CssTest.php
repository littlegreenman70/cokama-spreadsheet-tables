<?php
/**
 * Scoped stylesheet tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Integration
 */

namespace Cokama\SpreadsheetTables\Tests\Integration;

use Cokama\SpreadsheetTables\Frontend\Css;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use WP_UnitTestCase;

/**
 * Sheet styles become scoped rules, never inline styles.
 */
final class CssTest extends WP_UnitTestCase {

	/**
	 * Sheet styles are scoped to the wrapper id.
	 *
	 * @return void
	 */
	public function test_sheet_styles_are_scoped() {
		$table = new TableData(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( array( 'v' => 'x', 's' => 's1' ) ) ),
				'styles'  => array(
					's1' => array(
						'background' => '#ffeeaa',
						'font'       => array(
							'bold'   => true,
							'colour' => '#112233',
						),
					),
				),
			)
		);

		$css = Css::build( 'cokama-table-9', array( 'preset' => 'keep' ), $table );

		$this->assertStringContainsString( '#cokama-table-9 .cokama-st-s1{', $css );
		$this->assertStringContainsString( 'background-color:#ffeeaa', $css );
		$this->assertStringContainsString( 'font-weight:700', $css );
		$this->assertStringNotContainsString( 'style="', $css );
	}

	/**
	 * A preset other than keep ignores sheet styles.
	 *
	 * @return void
	 */
	public function test_preset_skips_sheet_styles() {
		$table = new TableData(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( array( 'v' => 'x', 's' => 's1' ) ) ),
				'styles'  => array( 's1' => array( 'fill' => '#ffeeaa' ) ),
			)
		);

		$css = Css::build( 'cokama-table-9', array( 'preset' => 'striped', 'accent' => '#112233' ), $table );

		$this->assertStringNotContainsString( '.cokama-st-s1{', $css );
	}
}
