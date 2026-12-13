<?php
/**
 * Front-end rendering tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Integration
 */

namespace Cokama\SpreadsheetTables\Tests\Integration;

use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use WP_UnitTestCase;

/**
 * Markup, escaping, merges and view overrides.
 */
final class RendererTest extends WP_UnitTestCase {

	/**
	 * Repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Table id.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Build a table.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->tables = new Tables();
		$this->tables->install();

		$data = new TableData(
			array(
				'columns'  => array(
					array( 'key' => 'name', 'label' => 'Name', 'type' => 'text' ),
					array( 'key' => 'price', 'label' => 'Price', 'type' => 'money' ),
					array( 'key' => 'site', 'label' => 'Site', 'type' => 'url' ),
				),
				'rows'     => array(
					array( array( 'v' => 'Name' ), array( 'v' => 'Price' ), array( 'v' => 'Site' ) ),
					array( array( 'v' => '<script>alert(1)</script>' ), array( 'v' => 12.5 ), array( 'v' => 'https://example.com/x' ) ),
					array( array( 'v' => 'Merged' ), array( 'v' => 'hidden' ), array( 'v' => 'javascript:alert(1)' ) ),
					array( array( 'v' => 'Plain' ), array( 'v' => 3 ), array( 'v' => 'mailto:hi@example.com' ) ),
				),
				'merges'   => array( 'A3:B3' ),
				'styles'   => array(
					's1' => array( 'fill' => '#ffeeaa', 'bold' => true ),
				),
			)
		);

		$this->id = $this->tables->save( 0, 'People', $data, array( 'preset' => 'striped' ) );
		$this->assertGreaterThan( 0, $this->id );
	}

	/**
	 * Semantic markup, escaping and safe links.
	 *
	 * @return void
	 */
	public function test_render_escapes_cells_and_wraps_links() {
		$html = ( new Renderer( $this->tables ) )->render( $this->id );

		$this->assertStringContainsString( '<table', $html );
		$this->assertStringContainsString( '<caption', $html );
		$this->assertStringContainsString( 'scope="col"', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( 'href="https://example.com/x"', $html );
		$this->assertStringNotContainsString( 'href="javascript:', $html );
		$this->assertStringContainsString( 'data-label="Price"', $html );
	}

	/**
	 * Merged cells become colspan.
	 *
	 * @return void
	 */
	public function test_merges_become_colspan() {
		$html = ( new Renderer( $this->tables ) )->render( $this->id );

		$this->assertStringContainsString( 'colspan="2"', $html );
	}

	/**
	 * Cards mode adds the labelled-card classes and data labels.
	 *
	 * @return void
	 */
	public function test_cards_mode_markup() {
		$html = ( new Renderer( $this->tables ) )->render( $this->id, array( 'phone' => 'cards' ) );

		$this->assertStringContainsString( 'cokama-st--phone-cards', $html );
		$this->assertStringContainsString( 'data-label="Name"', $html );
	}

	/**
	 * Shortcode attributes reach the wrapper and the columns.
	 *
	 * @return void
	 */
	public function test_shortcode_overrides() {
		$html = ( new Renderer( $this->tables ) )->shortcode(
			array(
				'id'      => (string) $this->id,
				'search'  => '0',
				'paging'  => '0',
				'rows'    => '10',
				'columns' => 'name,price',
			)
		);

		$this->assertStringContainsString( 'data-per-page="10"', $html );
		$this->assertStringNotContainsString( 'data-key="site"', $html );
		$this->assertStringNotContainsString( 'cokama-st__search', $html );
	}

	/**
	 * Same table twice on a page gets unique ids.
	 *
	 * @return void
	 */
	public function test_two_renders_get_unique_ids() {
		$renderer = new Renderer( $this->tables );
		$first    = $renderer->render( $this->id );
		$second   = $renderer->render( $this->id );

		$this->assertStringContainsString( 'id="cokama-table-' . $this->id . '"', $first );
		$this->assertStringContainsString( 'id="cokama-table-' . $this->id . '-2"', $second );
	}
}
