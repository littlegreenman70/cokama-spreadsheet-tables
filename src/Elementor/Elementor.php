<?php
/**
 * Elementor integration, loaded only when Elementor is active.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Elementor;

/**
 * Registers the Cokama Table widget and its category.
 */
final class Elementor {

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widget' ) );
	}

	/**
	 * Add the Cokama category.
	 *
	 * @param mixed $elements_manager Elementor elements manager.
	 * @return void
	 */
	public function register_category( $elements_manager ) {
		if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}

		$elements_manager->add_category(
			'cokama',
			array(
				'title' => __( 'Cokama', 'cokama-spreadsheet-tables' ),
				'icon'  => 'eicon-table',
			)
		);
	}

	/**
	 * Register the widget when Elementor is ready.
	 *
	 * @param mixed $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public function register_widget( $widgets_manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		if ( ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
			return;
		}

		require_once COKAMA_ST_DIR . 'src/Elementor/Widget.php';

		$widgets_manager->register( new Widget() );
	}
}
