<?php
/**
 * Minimal Elementor stubs for PHPStan. Elementor is optional at runtime, so it
 * is never a Composer dependency; these declarations only give static analysis
 * the shapes the integration uses.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Elementor;

/**
 * Control type constants.
 */
class Controls_Manager {
	const SELECT   = 'select';
	const RAW_HTML = 'raw_html';
	const NUMBER   = 'number';
	const TEXT     = 'text';
	const TEXTAREA = 'textarea';
	const SWITCHER = 'switcher';
	const COLOR    = 'color';
}

/**
 * Elementor widget base.
 */
abstract class Widget_Base {

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $data Widget data.
	 * @param array<string,mixed> $args Widget args.
	 */
	public function __construct( $data = array(), $args = null ) {
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	abstract public function get_name();

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	abstract public function get_title();

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return '';
	}

	/**
	 * Categories.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array();
	}

	/**
	 * Keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords() {
		return array();
	}

	/**
	 * Style handles.
	 *
	 * @return array<int,string>
	 */
	public function get_style_depends() {
		return array();
	}

	/**
	 * Script handles.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array();
	}

	/**
	 * Settings shown in the editor.
	 *
	 * @return array<string,mixed>
	 */
	public function get_settings_for_display() {
		return array();
	}

	/**
	 * Start a controls section.
	 *
	 * @param string              $id   Section id.
	 * @param array<string,mixed> $args Args.
	 * @return void
	 */
	public function start_controls_section( $id, array $args = array() ) {
	}

	/**
	 * End a controls section.
	 *
	 * @return void
	 */
	public function end_controls_section() {
	}

	/**
	 * Start tabs.
	 *
	 * @param string $id Tabs id.
	 * @return void
	 */
	public function start_controls_tabs( $id ) {
	}

	/**
	 * Start one tab.
	 *
	 * @param string              $id   Tab id.
	 * @param array<string,mixed> $args Args.
	 * @return void
	 */
	public function start_controls_tab( $id, array $args = array() ) {
	}

	/**
	 * End the current tab.
	 *
	 * @return void
	 */
	public function end_controls_tab() {
	}

	/**
	 * End tabs.
	 *
	 * @return void
	 */
	public function end_controls_tabs() {
	}

	/**
	 * Add a control.
	 *
	 * @param string              $id   Control id.
	 * @param array<string,mixed> $args Args.
	 * @return void
	 */
	public function add_control( $id, array $args = array() ) {
	}
}

/**
 * Elementor plugin singleton.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	public static $instance = null;

	/**
	 * Editor.
	 *
	 * @var object
	 */
	public $editor;

	/**
	 * Widgets manager.
	 *
	 * @var object
	 */
	public $widgets_manager;

	/**
	 * Elements manager.
	 *
	 * @var object
	 */
	public $elements_manager;
}
