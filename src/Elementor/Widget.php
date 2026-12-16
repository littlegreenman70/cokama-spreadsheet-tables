<?php
/**
 * The Cokama Table Elementor widget.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Elementor;

use Cokama\SpreadsheetTables\Frontend\Assets;
use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Storage\Tables;

/**
 * Display-only widget. Editing, exports and Elementor style controls are Pro
 * features and arrive through the `cokama_st_elementor_controls` action.
 */
final class Widget extends \Elementor\Widget_Base {

	/**
	 * Repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Build the widget.
	 *
	 * Elementor instantiates widgets with its own data and args arrays, so the
	 * constructor keeps that signature and resolves the plugin services itself.
	 *
	 * @param array<string,mixed>      $data Widget data.
	 * @param array<string,mixed>|null $args Widget args.
	 */
	public function __construct( $data = array(), $args = null ) {
		$this->tables   = new Tables();
		$this->renderer = new Renderer( $this->tables );
		parent::__construct( $data, $args );
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'cokama-table';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Cokama Table', 'cokama-spreadsheet-tables' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-table';
	}

	/**
	 * Category.
	 *
	 * @return array<int,string>
	 */
	public function get_categories() {
		return array( 'cokama' );
	}

	/**
	 * Search words.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords() {
		return array( 'table', 'cokama', 'spreadsheet', 'excel', 'csv', 'sheet' );
	}

	/**
	 * Styles used.
	 *
	 * @return array<int,string>
	 */
	public function get_style_depends() {
		return array( Assets::STYLE );
	}

	/**
	 * Scripts used.
	 *
	 * @return array<int,string>
	 */
	public function get_script_depends() {
		return array( Assets::SCRIPT );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$options = array( 0 => __( 'Choose a table', 'cokama-spreadsheet-tables' ) );
		foreach ( $this->tables->posts( array( 'limit' => 200 ) ) as $post ) {
			$options[ (int) $post->ID ] = (string) $post->post_title;
		}

		$this->start_controls_section(
			'cokama_st_table',
			array(
				'label' => __( 'Table', 'cokama-spreadsheet-tables' ),
			)
		);

		$this->add_control(
			'cokama_st_table_id',
			array(
				'label'   => __( 'Cokama table', 'cokama-spreadsheet-tables' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $options,
				'default' => 0,
			)
		);

		$this->add_control(
			'cokama_st_links',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => sprintf(
					'<p><a href="%1$s" target="_blank" rel="noopener">%2$s</a> &middot; <a href="%3$s" target="_blank" rel="noopener">%4$s</a></p>',
					esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=edit&table=0' ) ),
					esc_html__( 'Create a new table', 'cokama-spreadsheet-tables' ),
					esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) ),
					esc_html__( 'Manage tables', 'cokama-spreadsheet-tables' )
				),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->start_controls_tabs( 'cokama_st_overrides' );

		$this->start_controls_tab(
			'cokama_st_overrides_this',
			array( 'label' => __( 'This page only', 'cokama-spreadsheet-tables' ) )
		);

		foreach ( array(
			'search' => __( 'Search box', 'cokama-spreadsheet-tables' ),
			'sort'   => __( 'Sortable headings', 'cokama-spreadsheet-tables' ),
			'paging' => __( 'Paging', 'cokama-spreadsheet-tables' ),
		) as $key => $label ) {
			$this->add_control(
				'cokama_st_' . $key,
				array(
					'label'   => $label,
					'type'    => \Elementor\Controls_Manager::SELECT,
					'options' => array(
						''  => __( 'Use the table setting', 'cokama-spreadsheet-tables' ),
						'1' => __( 'On', 'cokama-spreadsheet-tables' ),
						'0' => __( 'Off', 'cokama-spreadsheet-tables' ),
					),
					'default' => '',
				)
			);
		}

		$this->add_control(
			'cokama_st_rows',
			array(
				'label'       => __( 'Rows per page', 'cokama-spreadsheet-tables' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 5,
				'max'         => 500,
				'placeholder' => __( 'Use the table setting', 'cokama-spreadsheet-tables' ),
			)
		);

		$this->add_control(
			'cokama_st_phone',
			array(
				'label'   => __( 'On phones', 'cokama-spreadsheet-tables' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''       => __( 'Use the table setting', 'cokama-spreadsheet-tables' ),
					'scroll' => __( 'Scroll sideways', 'cokama-spreadsheet-tables' ),
					'cards'  => __( 'Show as cards', 'cokama-spreadsheet-tables' ),
					'hide'   => __( 'Hide chosen columns', 'cokama-spreadsheet-tables' ),
				),
				'default' => '',
			)
		);

		$themes = array( '' => __( 'Use the table setting', 'cokama-spreadsheet-tables' ) );
		foreach ( \Cokama\SpreadsheetTables\Support\Config::presets() as $preset_id => $preset ) {
			$themes[ (string) $preset_id ] = (string) $preset['label'];
		}

		$this->add_control(
			'cokama_st_theme',
			array(
				'label'   => __( 'Theme for this placement', 'cokama-spreadsheet-tables' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $themes,
				'default' => '',
			)
		);

		$this->add_control(
			'cokama_st_columns',
			array(
				'label'       => __( 'Columns to show', 'cokama-spreadsheet-tables' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'name,price,notes', 'cokama-spreadsheet-tables' ),
				'description' => __( 'Comma-separated column keys. Leave empty to use the table setting.', 'cokama-spreadsheet-tables' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		/**
		 * Pro add-on hook: add Elementor style controls here.
		 *
		 * @param Widget $widget This widget.
		 */
		do_action( 'cokama_st_elementor_controls', $this );
	}

	/**
	 * Output.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$table_id = isset( $settings['cokama_st_table_id'] ) ? (int) $settings['cokama_st_table_id'] : 0;
		if ( $table_id <= 0 ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="cokama-st__notice">' . esc_html__( 'Choose a Cokama table in the widget settings.', 'cokama-spreadsheet-tables' ) . '</p>';
			}

			return;
		}

		$columns = array();
		if ( ! empty( $settings['cokama_st_columns'] ) ) {
			$columns = array_filter( array_map( 'trim', explode( ',', (string) $settings['cokama_st_columns'] ) ) );
		}

		echo wp_kses_post(
			$this->renderer->render(
				$table_id,
				array(
					'search'  => isset( $settings['cokama_st_search'] ) ? (string) $settings['cokama_st_search'] : '',
					'sort'    => isset( $settings['cokama_st_sort'] ) ? (string) $settings['cokama_st_sort'] : '',
					'paging'  => isset( $settings['cokama_st_paging'] ) ? (string) $settings['cokama_st_paging'] : '',
					'rows'    => isset( $settings['cokama_st_rows'] ) ? (string) $settings['cokama_st_rows'] : '',
					'phone'   => isset( $settings['cokama_st_phone'] ) ? (string) $settings['cokama_st_phone'] : '',
					'theme'   => isset( $settings['cokama_st_theme'] ) ? (string) $settings['cokama_st_theme'] : '',
					'columns' => $columns,
				)
			)
		);
	}
}
