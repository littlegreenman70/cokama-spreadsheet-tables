<?php
/**
 * The Cokama Table block.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Frontend;

/**
 * Registers a dynamic block that renders through the same renderer as the
 * shortcode. No build step: the editor script is plain JavaScript.
 */
final class Block {

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Build the block.
	 *
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Register the block.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register from block.json.
	 *
	 * @return void
	 */
	public function register() {
		$folder = COKAMA_ST_DIR . 'block';
		if ( ! function_exists( 'register_block_type' ) || ! file_exists( $folder . '/block.json' ) ) {
			return;
		}

		register_block_type(
			$folder,
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
		wp_set_script_translations( 'cokama-table-editor-script', 'cokama-spreadsheet-tables', COKAMA_ST_DIR . 'languages' );
	}

	/**
	 * Render the block.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$table_id   = isset( $attributes['tableId'] ) ? (int) $attributes['tableId'] : 0;
		if ( $table_id <= 0 ) {
			return current_user_can( 'edit_pages' )
				? '<p class="cokama-st__notice">' . esc_html__( 'Choose a table in the block sidebar.', 'cokama-spreadsheet-tables' ) . '</p>'
				: '';
		}

		$overrides = array();
		foreach ( array( 'search', 'sort', 'paging', 'phone', 'rows', 'columns', 'theme' ) as $key ) {
			if ( isset( $attributes[ $key ] ) && '' !== $attributes[ $key ] ) {
				$overrides[ $key ] = $attributes[ $key ];
			}
		}

		$is_editor = defined( 'REST_REQUEST' ) && REST_REQUEST;

		return $this->renderer->render( $table_id, $overrides, $is_editor );
	}
}
