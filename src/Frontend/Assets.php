<?php
/**
 * Front-end assets.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Frontend;

/**
 * Registers the table stylesheet and script, and loads them only when a table
 * is actually rendered.
 */
final class Assets {

	/**
	 * Stylesheet handle.
	 *
	 * @var string
	 */
	const STYLE = 'cokama-st-table';

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	const SCRIPT = 'cokama-st-table';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register' ), 5 );
	}

	/**
	 * Register the handles on init so other plugins can depend on them at any hook.
	 *
	 * @return void
	 */
	public function register() {
		wp_register_style( self::STYLE, COKAMA_ST_URL . 'assets/css/table.css', array(), COKAMA_ST_VERSION );
		wp_register_script( self::SCRIPT, COKAMA_ST_URL . 'assets/js/cokama-table.js', array( 'wp-i18n' ), COKAMA_ST_VERSION, true );
		wp_set_script_translations( self::SCRIPT, 'cokama-spreadsheet-tables', COKAMA_ST_DIR . 'languages' );
		wp_localize_script(
			self::SCRIPT,
			'cokamaStTable',
			array(
				'searchLabel' => __( 'Search this table', 'cokama-spreadsheet-tables' ),
				'noResults'   => __( 'No rows match that search.', 'cokama-spreadsheet-tables' ),
				'previous'    => __( 'Previous page', 'cokama-spreadsheet-tables' ),
				'next'        => __( 'Next page', 'cokama-spreadsheet-tables' ),
				'page'        => __( 'Page {page} of {pages}', 'cokama-spreadsheet-tables' ),
				/* translators: %s: number of matching rows. */
				'rows'        => __( '%s rows', 'cokama-spreadsheet-tables' ),
				/* translators: %s: number of matching rows. */
				'oneRow'      => __( '1 row', 'cokama-spreadsheet-tables' ),
				'error'       => __( 'That page could not be loaded. Please try again.', 'cokama-spreadsheet-tables' ),
			)
		);
	}

	/**
	 * Load the table assets for a rendered table.
	 *
	 * @return void
	 */
	public static function enqueue_table() {
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );
	}
}
