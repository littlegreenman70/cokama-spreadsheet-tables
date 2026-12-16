<?php
/**
 * German translation proof for the table renderer and admin screen.
 *
 * @package Cokama\SpreadsheetTables\Tests\Integration
 */

namespace Cokama\SpreadsheetTables\Tests\Integration;

use Cokama\SpreadsheetTables\Admin\Admin;
use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Vendor\Cokama\Core\Core;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use WP_UnitTestCase;

/**
 * Loads the shipped de_DE catalog and checks real front-end and admin output.
 */
final class TranslationTest extends WP_UnitTestCase {

	/**
	 * Tables repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Switch to German and load the bundled catalog.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		switch_to_locale( 'de_DE' );
		$this->assertTrue( load_textdomain( 'cokama-spreadsheet-tables', dirname( __DIR__, 2 ) . '/languages/cokama-spreadsheet-tables-de_DE.mo' ) );
		$this->tables = new Tables();
		$this->tables->install();
	}

	/**
	 * Restore the locale and unload the catalog.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unload_textdomain( 'cokama-spreadsheet-tables' );
		restore_previous_locale();
		parent::tearDown();
	}

	/**
	 * Build one simple table.
	 *
	 * @return int
	 */
	private function make_table() {
		$data = new TableData(
			array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Name', 'type' => 'text' ),
					array( 'key' => 'price', 'label' => 'Price', 'type' => 'money' ),
				),
				'rows'    => array(
					array( array( 'v' => 'Name' ), array( 'v' => 'Price' ) ),
					array( array( 'v' => 'Hall' ), array( 'v' => 25 ) ),
				),
			)
		);

		return (int) $this->tables->save( 0, 'Hall prices', $data, array( 'preset' => 'clean' ) );
	}

	/**
	 * The shortcode output uses the German hint and never the English one.
	 *
	 * @return void
	 */
	public function test_shortcode_renders_german_strings() {
		$html = ( new Renderer( $this->tables ) )->render( $this->make_table() );

		$this->assertStringContainsString( 'Scrollen Sie seitwärts, um weitere Spalten anzuzeigen.', $html );
		$this->assertStringNotContainsString( 'Scroll sideways to see more columns.', $html );
	}

	/**
	 * The tables admin list heading is translated.
	 *
	 * @return void
	 */
	public function test_admin_screen_renders_german_heading() {
		$core = Core::boot(
			array(
				'plugin_file' => COKAMA_ST_FILE,
				'slug'        => COKAMA_ST_SLUG,
				'prefix'      => 'cokama_st',
				'name'        => 'Cokama Spreadsheet Tables',
				'version'     => COKAMA_ST_VERSION,
				'text_domain' => 'cokama-spreadsheet-tables',
			)
		);
		$admin = new Admin( $core, $this->tables, new Importer() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();

		ob_start();
		$admin->render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Tabellen', $html );
		$this->assertStringNotContainsString( '>Tables<', $html );
	}
}
