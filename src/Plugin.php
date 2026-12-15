<?php
/**
 * Plugin bootstrap.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Support\Strings;
use Cokama\SpreadsheetTables\Vendor\Cokama\Core\Core;
use Cokama\SpreadsheetTables\Admin\Admin;
use Cokama\SpreadsheetTables\Elementor\Elementor;
use Cokama\SpreadsheetTables\Frontend\Assets;
use Cokama\SpreadsheetTables\Frontend\Block;
use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Frontend\Rest;
use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Storage\Uploads;
use Cokama\SpreadsheetTables\Support\Config;

/**
 * Wires the plugin together once WordPress is loaded.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Shared core instance.
	 *
	 * @var Core|null
	 */
	private $core = null;

	/**
	 * Table repository.
	 *
	 * @var Tables|null
	 */
	private $tables = null;

	/**
	 * Importer.
	 *
	 * @var Importer|null
	 */
	private $importer = null;

	/**
	 * Renderer.
	 *
	 * @var Renderer|null
	 */
	private $renderer = null;

	/**
	 * Hook callback; returns nothing so the init hook stays tidy.
	 *
	 * @return void
	 */
	public static function boot() {
		Strings::set_text_domain( 'cokama-spreadsheet-tables' );
		self::instance();
	}

	/**
	 * Boot the plugin.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->start();
		}

		return self::$instance;
	}

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	private function start() {
		$this->core = Core::boot(
			array(
				'plugin_file' => COKAMA_ST_FILE,
				'slug'        => COKAMA_ST_SLUG,
				'prefix'      => 'cokama_st',
				'name'        => __( 'Cokama Spreadsheet Tables', 'cokama-spreadsheet-tables' ),
				'version'     => COKAMA_ST_VERSION,
				'text_domain' => 'cokama-spreadsheet-tables',
				'capability'  => Config::capability(),
				'description' => __( 'Turn spreadsheets into responsive, searchable tables.', 'cokama-spreadsheet-tables' ),
				'tagline'     => __( 'Spreadsheets as tables, keeping their look.', 'cokama-spreadsheet-tables' ),
				'wporg_url'   => 'https://wordpress.org/plugins/cokama-spreadsheet-tables/',
				'icon'        => 'dashicons-editor-table',
			)
		);

		$this->tables   = new Tables();
		$this->importer = new Importer();
		$this->renderer = new Renderer( $this->tables );

		$this->tables->hooks();

		$admin = new Admin( $this->core, $this->tables, $this->importer );
		$admin->hooks();

		$assets = new Assets();
		$assets->hooks();

		$block = new Block( $this->renderer );
		$block->hooks();

		$rest = new Rest( $this->tables, $this->renderer );
		$rest->hooks();

		$elementor = new Elementor();
		$elementor->hooks();

		$this->tables->register_post_type();
		$this->register_shortcode();
	}

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public function register_shortcode() {
		add_shortcode(
			'cokama_table',
			function ( $atts ) {
				$atts = shortcode_atts(
					array(
						'id'      => 0,
						'search'  => '',
						'sort'    => '',
						'paging'  => '',
						'rows'    => '',
						'phone'   => '',
						'theme'   => '',
						'columns' => '',
						'class'   => '',
					),
					$atts,
					'cokama_table'
				);

				return $this->renderer->shortcode( $atts );
			}
		);
	}

	/**
	 * Shared core instance (used by the admin screens).
	 *
	 * @return Core|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Activation: create the data table and the upload folder.
	 *
	 * @return void
	 */
	public static function activate() {
		$tables = new Tables();
		$tables->install();
		$tables->register_post_type();
		( new Uploads() )->protect();
		flush_rewrite_rules();
	}

	/**
	 * Deactivation: drop rewrite rules only.
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}
