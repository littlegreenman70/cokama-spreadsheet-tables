<?php
/**
 * Block, usage, importer, uninstall and permission tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Integration
 */

namespace Cokama\SpreadsheetTables\Tests\Integration;

use Cokama\SpreadsheetTables\Admin\Admin;
use Cokama\SpreadsheetTables\Api;
use Cokama\SpreadsheetTables\Frontend\Block;
use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Frontend\Rest;
use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Support\Usage;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use WP_UnitTestCase;

/**
 * The pieces around the renderer.
 */
final class PluginTest extends WP_UnitTestCase {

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
	 * Build a small table.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->tables = new Tables();
		$this->tables->install();

		$this->id = $this->tables->save(
			0,
			'Courses',
			$this->table(),
			array()
		);
	}

	/**
	 * Sample table.
	 *
	 * @return TableData
	 */
	private function table() {
		return new TableData(
			array(
				'columns' => array(
					array( 'key' => 'course', 'label' => 'Course', 'type' => 'text' ),
					array( 'key' => 'day', 'label' => 'Day', 'type' => 'day_time' ),
				),
				'rows'    => array(
					array( array( 'v' => 'Course' ), array( 'v' => 'Day' ) ),
					array( array( 'v' => 'Maths' ), array( 'v' => 'Mon 09:30' ) ),
					array( array( 'v' => 'Art' ), array( 'v' => 'Tue 11:00' ) ),
				),
			)
		);
	}

	/**
	 * Block render uses the shared renderer.
	 *
	 * @return void
	 */
	public function test_block_render_uses_the_renderer() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$html = ( new Block( new Renderer( $this->tables ) ) )->render( array( 'tableId' => $this->id ) );

		$this->assertStringContainsString( 'cokama-st__table', $html );
		$this->assertStringContainsString( 'Maths', $html );
	}

	/**
	 * The block shows editors a hint when no table is chosen.
	 *
	 * @return void
	 */
	public function test_block_without_a_table_tells_editors() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$html = ( new Block( new Renderer( $this->tables ) ) )->render( array( 'tableId' => 0 ) );

		$this->assertStringContainsString( 'Choose a table', $html );
	}

	/**
	 * Used-on finds shortcodes and Elementor data.
	 *
	 * @return void
	 */
	public function test_usage_finds_shortcode_and_elementor() {
		$shortcode_page = self::factory()->post->create(
			array(
				'post_title'   => 'Shortcode page',
				'post_content' => '[cokama_table id="' . $this->id . '"]',
				'post_status'  => 'publish',
			)
		);
		$elementor_page = self::factory()->post->create(
			array(
				'post_title' => 'Elementor page',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $elementor_page, '_elementor_data', '[{"settings":{"cokama_st_table_id":"' . $this->id . '"}}]' );

		delete_transient( Usage::CACHE );
		$used = ( new Usage() )->for_table( $this->id );

		$titles = array_column( $used, 'title' );
		$this->assertContains( 'Shortcode page', $titles );
		$this->assertContains( 'Elementor page', $titles );
	}

	/**
	 * Append keeps the old rows and adds the new ones.
	 *
	 * @return void
	 */
	public function test_importer_append_adds_rows() {
		$incoming = new TableData(
			array(
				'columns' => array(
					array( 'key' => 'course', 'label' => 'Course', 'type' => 'text' ),
					array( 'key' => 'day', 'label' => 'Day', 'type' => 'day_time' ),
				),
				'rows'    => array(
					array( array( 'v' => 'Course' ), array( 'v' => 'Day' ) ),
					array( array( 'v' => 'Music' ), array( 'v' => 'Wed 10:00' ) ),
				),
			)
		);

		$combined = ( new Importer() )->append( $this->table(), $incoming );

		$this->assertGreaterThan( $this->table()->row_count(), $combined->row_count() );
		$this->assertSame( $this->table()->column_count(), $combined->column_count() );
	}

	/**
	 * A one-off URL import reads the fetched body and guesses column types.
	 *
	 * @return void
	 */
	public function test_url_import_reads_the_fetched_body() {
		$body   = "Product,Price\nAlpha,10.00\nBeta,2.50\n";
		$filter = static function ( $pre, $args, $url ) use ( $body ) {
			if ( 'https://example.com/prices.csv' !== $url ) {
				return $pre;
			}

			return array(
				'headers'  => array(),
				'body'     => $body,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $filter, 10, 3 );
		$table = ( new Importer() )->read_url( 'https://example.com/prices.csv', array( 'header_rows' => 1 ) );
		remove_filter( 'pre_http_request', $filter, 10 );

		$this->assertSame( 3, $table->row_count() );
		$this->assertSame( 1, $table->header_rows() );
		$this->assertSame( 'Product', $table->rows()[0][0]['v'] );
		$this->assertSame( 'Beta', $table->rows()[2][0]['v'] );
	}

	/**
	 * Replace keeps the stored column presentation.
	 *
	 * @return void
	 */
	public function test_importer_replace_keeps_column_settings() {
		$importer = new Importer();
		$incoming = $importer->read_file( dirname( __DIR__ ) . '/fixtures/styled.xlsx', 'styled.xlsx' );

		$first    = (string) $incoming->columns()[0]['key'];
		$settings = array(
			'columns' => array(
				array(
					'key'   => $first,
					'label' => 'Renamed',
					'type'  => 'text',
				),
			),
		);
		$replaced = $importer->replace( $settings, $incoming );

		$this->assertSame( 'Renamed', $replaced->columns()[0]['label'] );
	}

	/**
	 * Picker REST route needs the manage capability.
	 *
	 * @return void
	 */
	public function test_rest_picker_requires_capability() {
		$rest = new Rest( $this->tables, new Renderer( $this->tables ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$subscriber = $rest->can_edit();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$editor = $rest->can_edit();

		$this->assertFalse( $subscriber );
		$this->assertTrue( $editor );
	}

	/**
	 * A bad AJAX nonce is refused before any work happens.
	 *
	 * @return void
	 */
	public function test_ajax_preview_refuses_a_bad_nonce() {
		$admin = ( new \ReflectionClass( Admin::class ) )->newInstanceWithoutConstructor();

		$this->arm_die_exception();
		$_POST['nonce']    = 'not-a-nonce';
		$_REQUEST['nonce'] = 'not-a-nonce';

		$this->assertInstanceOf( '\WPDieException', $this->call_expecting_die( $admin ) );
	}

	/**
	 * A low-privilege user with a valid nonce is refused.
	 *
	 * @return void
	 */
	public function test_ajax_preview_refuses_a_subscriber() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$nonce = wp_create_nonce( 'cokama_st_wizard' );
		$this->arm_die_exception();

		$_POST['nonce']    = $nonce;
		$_REQUEST['nonce'] = $nonce;

		$admin = ( new \ReflectionClass( Admin::class ) )->newInstanceWithoutConstructor();

		$this->assertInstanceOf( '\WPDieException', $this->call_expecting_die( $admin ) );
	}

	/**
	 * Uninstall leaves data alone unless the box was ticked.
	 *
	 * @return void
	 */
	public function test_uninstall_keeps_data_by_default() {
		update_option( 'cokama_st_settings', array( 'remove_on_uninstall' => false ), false );

		$this->run_uninstall();

		$this->assertInstanceOf( '\WP_Post', get_post( $this->id ) );
		$this->assertTrue( $this->tables->table_exists() );
	}

	/**
	 * Uninstall removes everything when asked.
	 *
	 * @return void
	 */
	public function test_uninstall_removes_data_when_asked() {
		update_option( 'cokama_st_settings', array( 'remove_on_uninstall' => true ), false );

		$this->run_uninstall();

		$this->assertNull( get_post( $this->id ) );
		$this->assertFalse( ( new Tables() )->table_exists() );
	}

	/**
	 * Make wp_die throw instead of exiting.
	 *
	 * @return void
	 */
	private function arm_die_exception() {
		$thrower = static function ( $message, $title = '', $args = array() ) {
			$code = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : 0;
			throw new \WPDieException( is_scalar( $message ) ? (string) $message : '0', $code );
		};
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( $thrower ) {
				return $thrower;
			}
		);
		add_filter(
			'wp_die_json_handler',
			static function () use ( $thrower ) {
				return $thrower;
			}
		);
	}

	/**
	 * The public API saves, reads, exports and deletes a table.
	 *
	 * @return void
	 */
	public function test_api_round_trip() {
		$importer = new Importer();
		$table    = $importer->read_file( dirname( __DIR__ ) . '/fixtures/sortable.csv', 'sortable.csv' );
		$settings = array(
			'columns'     => $importer->column_settings( $table ),
			'header_rows' => 1,
		);

		$id = Api::save( 0, 'API export', $table, $settings );
		$this->assertGreaterThan( 0, $id );

		$record = Api::table( $id );
		$this->assertSame( 'API export', $record['title'] );

		$csv = Api::csv( $record['table'], $record['settings'] );
		$this->assertStringContainsString( 'Alpha widget', $csv );

		$rows = Api::export_rows( $record['table'], $record['settings'], array( 0 ) );
		$this->assertSame( 'Alpha widget', $rows[0][0] );

		Api::delete( $id );
		$this->assertNull( Api::table( $id ) );
	}

	/**
	 * Call a handler and return the exception WordPress died with.
	 *
	 * @param Admin $admin Handler.
	 * @return \Throwable
	 */
	private function call_expecting_die( Admin $admin ) {
		ob_start();
		try {
			$admin->ajax_preview();
		} catch ( \Throwable $exception ) {
			ob_end_clean();
			return $exception;
		}
		ob_end_clean();
		$this->fail( 'The handler did not stop.' );
	}

	/**
	 * Include uninstall.php the way WordPress does.
	 *
	 * @return void
	 */
	private function run_uninstall() {		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'cokama-spreadsheet-tables/cokama-spreadsheet-tables.php' );
		}

		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}
}
