<?php
/**
 * Admin screens and handlers.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Admin;

use Cokama\SpreadsheetTables\Vendor\Cokama\Core\Core;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Exception\ImportException;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Settings;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Storage\Uploads;
use Cokama\SpreadsheetTables\Support\Columns;
use Cokama\SpreadsheetTables\Support\Config;
use Cokama\SpreadsheetTables\Support\Request;

/**
 * One submenu, one wizard, one settings page, and the handlers behind them.
 */
final class Admin {

	/**
	 * Core.
	 *
	 * @var Core
	 */
	private $core;

	/**
	 * Repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Importer.
	 *
	 * @var Importer
	 */
	private $importer;

	/**
	 * Build the admin.
	 *
	 * @param Core     $core     Core.
	 * @param Tables   $tables   Repository.
	 * @param Importer $importer Importer.
	 */
	public function __construct( Core $core, Tables $tables, Importer $importer ) {
		$this->core     = $core;
		$this->tables   = $tables;
		$this->importer = $importer;
	}

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_cokama_st_row', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_cokama_st_settings', array( $this, 'handle_settings' ) );
		add_action( 'admin_post_cokama_st_reimport', array( $this, 'handle_reimport' ) );
		add_action( 'wp_ajax_cokama_st_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_cokama_st_create', array( $this, 'ajax_create' ) );
		add_action( 'wp_ajax_cokama_st_update', array( $this, 'ajax_update' ) );
		add_action( 'wp_ajax_cokama_st_dismiss_pro', array( $this, 'ajax_dismiss_pro' ) );
	}

	/**
	 * Add the submenus under Cokama Tools.
	 *
	 * @return void
	 */
	public function menu() {
		$this->core->menu()->add_submenu(
			__( 'Cokama Spreadsheet Tables', 'cokama-spreadsheet-tables' ),
			__( 'Tables', 'cokama-spreadsheet-tables' ),
			COKAMA_ST_SLUG,
			array( $this, 'render' )
		);

		$this->core->menu()->add_submenu(
			__( 'Spreadsheet Tables settings', 'cokama-spreadsheet-tables' ),
			__( 'Table settings', 'cokama-spreadsheet-tables' ),
			COKAMA_ST_SLUG . '-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Screen assets.
	 *
	 * @param string $hook Screen hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( ! $this->core->is_our_screen( $hook ) ) {
			return;
		}

		wp_enqueue_style( 'cokama-st-admin', COKAMA_ST_URL . 'assets/css/admin.css', array(), COKAMA_ST_VERSION );
		wp_enqueue_style( 'cokama-st-table', COKAMA_ST_URL . 'assets/css/table.css', array(), COKAMA_ST_VERSION );

		wp_enqueue_script( 'cokama-st-admin', COKAMA_ST_URL . 'assets/js/admin.js', array( 'wp-i18n' ), COKAMA_ST_VERSION, true );
		wp_set_script_translations( 'cokama-st-admin', 'cokama-spreadsheet-tables', COKAMA_ST_DIR . 'languages' );
		wp_localize_script(
			'cokama-st-admin',
			'cokamaStAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'proNonce' => wp_create_nonce( 'cokama_st_pro' ),
				'copied'   => __( 'Copied', 'cokama-spreadsheet-tables' ),
				'copy'     => __( 'Copy', 'cokama-spreadsheet-tables' ),
				'dismiss'  => __( 'Dismiss', 'cokama-spreadsheet-tables' ),
			)
		);

		$screen = sanitize_key( Request::get( 'action' ) );
		if ( 'add' === $screen || 'edit' === $screen ) {
			$this->wizard_assets();
		}
	}

	/**
	 * Wizard assets and data.
	 *
	 * @return void
	 */
	private function wizard_assets() {
		wp_enqueue_script(
			'cokama-st-wizard',
			COKAMA_ST_URL . 'assets/js/admin-wizard.js',
			array( 'cokama-st-admin', 'wp-i18n' ),
			COKAMA_ST_VERSION,
			true
		);

		wp_set_script_translations( 'cokama-st-wizard', 'cokama-spreadsheet-tables', COKAMA_ST_DIR . 'languages' );

		$table_id = Request::integer( 'table' );
		$initial  = null;
		if ( $table_id > 0 ) {
			$record = $this->tables->get( $table_id );
			if ( null !== $record && null !== $record['table'] ) {
				$preview             = $this->importer->preview( $record['table'] );
				$preview['title']    = $record['title'];
				$preview['settings'] = $record['settings'];
				$preview['tableId']  = $table_id;
				$initial             = $preview;
			}
		}

		$presets = array();
		foreach ( Config::presets() as $id => $preset ) {
			$presets[] = array(
				'id'    => (string) $id,
				'label' => (string) $preset['label'],
				'dot'   => (string) $preset['dot'],
			);
		}

		$themes       = \Cokama\SpreadsheetTables\Vendor\Cokama\Import\Theme\Theme::themes();
		$theme_tokens = array();
		foreach ( $themes as $id => $theme ) {
			if ( is_array( $theme ) && isset( $theme['tokens'] ) && is_array( $theme['tokens'] ) ) {
				$theme_tokens[ (string) $id ] = $theme['tokens'];
			}
		}

		$phones = array();
		foreach ( Config::phone_modes() as $id => $label ) {
			$phones[] = array(
				'id'    => (string) $id,
				'label' => (string) $label,
			);
		}

		$types = array();
		foreach ( Columns::type_choices() as $id => $label ) {
			$types[] = array(
				'id'    => (string) $id,
				'label' => (string) $label,
			);
		}

		wp_localize_script(
			'cokama-st-wizard',
			'cokamaStWizard',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'cokama_st_wizard' ),
				'listUrl'  => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ),
				'mode'     => null === $initial ? 'add' : 'edit',
				'initial'  => $initial,
				'presets'  => $presets,
				'themes'   => $theme_tokens,
				'phones'   => $phones,
				'types'    => $types,
				'defaults' => Settings::sanitise( array() ),
				'settings' => array(
					'keepFiles' => (bool) Config::get( 'keep_files', false ),
				),
				'strings'  => array(
					'reading'   => __( 'Reading the spreadsheet…', 'cokama-spreadsheet-tables' ),
					'saving'    => __( 'Saving the table…', 'cokama-spreadsheet-tables' ),
					'noFile'    => __( 'Choose a file first.', 'cokama-spreadsheet-tables' ),
					'noUrl'     => __( 'Type a web address first.', 'cokama-spreadsheet-tables' ),
					'noTable'   => __( 'Choose a table in the block sidebar.', 'cokama-spreadsheet-tables' ),
					'header'    => __( 'Header row', 'cokama-spreadsheet-tables' ),
					'firstRow'  => __( 'First row is the header', 'cokama-spreadsheet-tables' ),
					'noHeader'  => __( 'No header row', 'cokama-spreadsheet-tables' ),
					'rename'    => __( 'Name', 'cokama-spreadsheet-tables' ),
					'type'      => __( 'Type', 'cokama-spreadsheet-tables' ),
					'show'      => __( 'Show', 'cokama-spreadsheet-tables' ),
					'moveUp'    => __( 'Move up', 'cokama-spreadsheet-tables' ),
					'moveDown'  => __( 'Move down', 'cokama-spreadsheet-tables' ),
					'error'     => __( 'Something went wrong. Please try again.', 'cokama-spreadsheet-tables' ),
					'contrast'  => __( 'This pairing is below WCAG AA contrast. Pick a darker accent or a lighter background.', 'cokama-spreadsheet-tables' ),
					'desktop'   => __( 'Desktop', 'cokama-spreadsheet-tables' ),
					'tablet'    => __( 'Tablet', 'cokama-spreadsheet-tables' ),
					'phone'     => __( 'Phone', 'cokama-spreadsheet-tables' ),
					'noColumns' => __( 'Choose at least one column to show.', 'cokama-spreadsheet-tables' ),
					'title'     => __( 'Table name', 'cokama-spreadsheet-tables' ),
				),
			)
		);
	}

	/**
	 * Route the submenu to a screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$action = sanitize_key( Request::get( 'action' ) );

		if ( 'add' === $action || 'edit' === $action ) {
			$this->render_wizard();
			return;
		}
		if ( 'reimport' === $action ) {
			$this->render_reimport();
			return;
		}

		$this->render_list();
	}

	/**
	 * Tables list screen.
	 *
	 * @return void
	 */
	private function render_list() {
		$this->maybe_bulk_action();

		if ( ! class_exists( '\WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$list_table = new ListTable( $this->tables );
		$list_table->prepare_items();

		$add_url = admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=add' );

		$this->page(
			__( 'Tables', 'cokama-spreadsheet-tables' ),
			function () use ( $list_table, $add_url ) {
				echo '<div class="cokama-st-list">';
				echo '<div class="cokama-st-list__head">';
				echo '<p class="cokama-st-list__intro">' . esc_html__( 'Each table stays in step with the spreadsheet you imported. Re-import when the file changes.', 'cokama-spreadsheet-tables' ) . '</p>';
				echo '<a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add table', 'cokama-spreadsheet-tables' ) . '</a>';
				echo '</div>';

				echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) ) . '">';
				$list_table->search_box( __( 'Search tables', 'cokama-spreadsheet-tables' ), 'cokama-st-table-search' );
				$list_table->views();
				$list_table->display();
				echo '</form>';

				Pro::render();
				echo '</div>';
			}
		);
	}

	/**
	 * Wizard screen, used for both add and edit.
	 *
	 * @return void
	 */
	private function render_wizard() {
		$table_id = Request::integer( 'table' );
		$record   = $table_id > 0 ? $this->tables->get( $table_id ) : null;
		if ( $table_id > 0 && ( null === $record || null === $record['table'] ) ) {
			wp_die( esc_html__( 'That table could not be found.', 'cokama-spreadsheet-tables' ) );
		}

		if ( $table_id <= 0 ) {
			( new Uploads() )->cleanup_old();
		}

		$editing = null !== $record;
		$title   = $editing ? __( 'Edit table settings', 'cokama-spreadsheet-tables' ) : __( 'Add a table', 'cokama-spreadsheet-tables' );

		$this->page(
			$title,
			function () use ( $record, $editing, $table_id ) {
				$steps = array(
					1 => __( 'Get data', 'cokama-spreadsheet-tables' ),
					2 => __( 'Check columns', 'cokama-spreadsheet-tables' ),
					3 => __( 'Style', 'cokama-spreadsheet-tables' ),
					4 => __( 'Done', 'cokama-spreadsheet-tables' ),
				);

				/**
				 * Filter the wizard step labels.
				 *
				 * @param array<int,string> $steps Step labels keyed by step number.
				 */
				$steps = apply_filters( 'cokama_st_wizard_steps', $steps );

				echo '<div class="cokama-st-wizard" id="cokama-st-wizard" data-mode="' . esc_attr( $editing ? 'edit' : 'add' ) . '" data-table="' . esc_attr( (string) $table_id ) . '">';
				echo '<ol class="cokama-st-steps" aria-label="' . esc_attr__( 'Steps', 'cokama-spreadsheet-tables' ) . '">';
				foreach ( $steps as $number => $label ) {
					$start = $editing && $number < 2 ? ' is-skipped' : '';
					echo '<li class="cokama-st-steps__item' . esc_attr( $start ) . '" data-step="' . esc_attr( (string) $number ) . '"' . ( 1 === $number ? ' aria-current="step"' : '' ) . '>';
					echo '<span class="cokama-st-steps__number">' . esc_html( (string) $number ) . '</span> ' . esc_html( $label );
					echo '</li>';
				}
				echo '</ol>';

				echo '<div class="cokama-st-errors" id="cokama-st-errors" role="alert" aria-live="assertive" hidden></div>';

				$this->render_step_one( $editing, $record );
				$this->render_step_two( $editing, $record );
				$this->render_step_three( $editing, $record );
				$this->render_step_four( $editing, $table_id );

				echo '</div>';
				Pro::render();
			}
		);
	}

	/**
	 * Step 1 markup.
	 *
	 * @param bool                     $editing Whether this is edit mode.
	 * @param array<string,mixed>|null $record  Stored record.
	 * @return void
	 */
	private function render_step_one( $editing, $record ) {
		$source = $editing && is_array( $record ) ? $record['source'] : array();
		$type   = isset( $source['type'] ) ? (string) $source['type'] : 'file';

		echo '<section class="cokama-st-step" data-step="1"' . ( $editing ? ' hidden' : '' ) . '>';
		echo '<h2>' . esc_html__( 'Where is the spreadsheet?', 'cokama-spreadsheet-tables' ) . '</h2>';
		echo '<p class="cokama-st-step__intro">' . esc_html__( 'Upload a file, or import once from a web address. XLSX, XLS, ODS and CSV are all fine.', 'cokama-spreadsheet-tables' ) . '</p>';

		echo '<div class="cokama-st-sources" role="radiogroup" aria-label="' . esc_attr__( 'Where the data comes from', 'cokama-spreadsheet-tables' ) . '">';
		echo '<label class="cokama-st-source"><input type="radio" name="cokama-st-source" value="file"' . ( 'file' === $type ? ' checked' : '' ) . ' /> ';
		echo '<span><strong>' . esc_html__( 'Upload a spreadsheet', 'cokama-spreadsheet-tables' ) . '</strong><br /><span class="cokama-st-muted">' . esc_html__( 'Drag a file here, or choose one.', 'cokama-spreadsheet-tables' ) . '</span></span></label>';
		echo '<label class="cokama-st-source"><input type="radio" name="cokama-st-source" value="url"' . ( 'url' === $type ? ' checked' : '' ) . ' /> ';
		echo '<span><strong>' . esc_html__( 'Import once from a web address', 'cokama-spreadsheet-tables' ) . '</strong><br /><span class="cokama-st-muted">' . esc_html__( 'An https link to a CSV, XLSX or JSON file, including a Google Sheet published to the web.', 'cokama-spreadsheet-tables' ) . '</span></span></label>';
		echo '</div>';

		echo '<label class="cokama-st-drop" id="cokama-st-drop">';
		echo '<input type="file" id="cokama-st-file" accept=".xlsx,.xls,.ods,.csv,.json" class="cokama-st-drop__input" />';
		echo '<span class="cokama-st-drop__hint">' . esc_html__( 'Drop a file here or choose one. Up to 10 MB.', 'cokama-spreadsheet-tables' ) . '</span>';
		echo '<span class="cokama-st-drop__name" aria-live="polite"></span>';
		echo '</label>';

		echo '<div class="cokama-st-url" hidden>';
		echo '<label for="cokama-st-url">' . esc_html__( 'Web address', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<input type="url" id="cokama-st-url" class="regular-text code" placeholder="https://example.com/prices.csv" />';
		echo '</div>';

		/**
		 * Pro add-on hook: add another data source to step 1.
		 *
		 * @param bool                     $editing Whether this is edit mode.
		 * @param array<string,mixed>|null $record  Stored record.
		 */
		do_action( 'cokama_st_data_sources', $editing, $record );

		echo '<div class="cokama-st-options">';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-keep-look" checked /> ' . esc_html__( 'Keep my spreadsheet&#8217;s look', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<p><label for="cokama-st-range">' . esc_html__( 'Optional range', 'cokama-spreadsheet-tables' ) . '</label> ';
		echo '<input type="text" id="cokama-st-range" class="small-text code" placeholder="A1:F40" /> ';
		echo '<span class="cokama-st-muted">' . esc_html__( 'Leave empty for the whole sheet.', 'cokama-spreadsheet-tables' ) . '</span></p>';

		echo '<p class="cokama-st-sheet-wrap" hidden><label for="cokama-st-sheet">' . esc_html__( 'Sheet', 'cokama-spreadsheet-tables' ) . '</label> ';
		echo '<select id="cokama-st-sheet"></select></p>';

		echo '<p><label for="cokama-st-header-rows">' . esc_html__( 'Header', 'cokama-spreadsheet-tables' ) . '</label> ';
		echo '<select id="cokama-st-header-rows">';
		echo '<option value="1">' . esc_html__( 'First row is the header', 'cokama-spreadsheet-tables' ) . '</option>';
		echo '<option value="2">' . esc_html__( 'First two rows are the header', 'cokama-spreadsheet-tables' ) . '</option>';
		echo '<option value="3">' . esc_html__( 'First three rows are the header', 'cokama-spreadsheet-tables' ) . '</option>';
		echo '<option value="0">' . esc_html__( 'No header row', 'cokama-spreadsheet-tables' ) . '</option>';
		echo '</select></p>';
		echo '</div>';

		echo '<p class="cokama-st-step__actions">';
		echo '<button type="button" class="button button-primary cokama-st-next" data-next="2">' . esc_html__( 'Continue', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<span class="cokama-st-spinner" hidden>' . esc_html__( 'Reading the spreadsheet…', 'cokama-spreadsheet-tables' ) . '</span>';
		echo '</p>';
		echo '</section>';
	}

	/**
	 * Step 2 markup: the shell is filled by JavaScript from the preview.
	 *
	 * @param bool                     $editing Edit mode.
	 * @param array<string,mixed>|null $record  Stored record.
	 * @return void
	 */
	private function render_step_two( $editing, $record ) {
		echo '<section class="cokama-st-step" data-step="2"' . ( $editing ? '' : ' hidden' ) . '>';
		echo '<h2>' . esc_html__( 'Check the columns', 'cokama-spreadsheet-tables' ) . '</h2>';
		echo '<p class="cokama-st-step__intro">' . esc_html__( 'Rename a column, change what it holds, hide it, or move it. The header row is protected.', 'cokama-spreadsheet-tables' ) . '</p>';

		echo '<p><label for="cokama-st-title">' . esc_html__( 'Table name', 'cokama-spreadsheet-tables' ) . '</label><br />';
		echo '<input type="text" id="cokama-st-title" class="regular-text" value="' . esc_attr( is_array( $record ) ? $record['title'] : '' ) . '" /></p>';

		echo '<div class="cokama-st-columns" id="cokama-st-columns"></div>';
		echo '<p class="cokama-st-muted" id="cokama-st-total"></p>';
		echo '<div class="cokama-st-preview" id="cokama-st-preview-2"></div>';

		echo '<p class="cokama-st-step__actions">';
		echo '<button type="button" class="button cokama-st-back" data-back="1">' . esc_html__( 'Back', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<button type="button" class="button button-primary cokama-st-next" data-next="3">' . esc_html__( 'Continue', 'cokama-spreadsheet-tables' ) . '</button>';
		echo '</p>';
		echo '</section>';
	}

	/**
	 * Step 3 markup: presets and behaviour.
	 *
	 * @param bool                     $editing Edit mode.
	 * @param array<string,mixed>|null $record  Stored record.
	 * @return void
	 */
	private function render_step_three( $editing, $record ) {
		$settings = is_array( $record ) ? $record['settings'] : Settings::sanitise( array() );

		echo '<section class="cokama-st-step" data-step="3" hidden>';
		echo '<h2>' . esc_html__( 'Style and behaviour', 'cokama-spreadsheet-tables' ) . '</h2>';

		echo '<fieldset class="cokama-st-fieldset"><legend>' . esc_html__( 'Look', 'cokama-spreadsheet-tables' ) . '</legend>';
		echo '<div class="cokama-st-presets" id="cokama-st-presets">';
		foreach ( Config::presets() as $id => $preset ) {
			echo '<label class="cokama-st-preset"><input type="radio" name="cokama-st-preset" value="' . esc_attr( (string) $id ) . '"' . ( $settings['preset'] === $id ? ' checked' : '' ) . ' /> ';
			echo '<span class="cokama-st-preset__dot" style="background:' . esc_attr( (string) $preset['dot'] ) . '"></span> ' . esc_html( (string) $preset['label'] ) . '</label>';
		}
		echo '</div>';
		echo '<p><label for="cokama-st-accent">' . esc_html__( 'Accent colour', 'cokama-spreadsheet-tables' ) . '</label> ';
		echo '<input type="color" id="cokama-st-accent" value="' . esc_attr( (string) $settings['accent'] ) . '" /> ';
		echo '<span class="cokama-st-contrast" id="cokama-st-contrast" role="status" aria-live="polite"></span></p>';
		echo '</fieldset>';

		echo '<fieldset class="cokama-st-fieldset"><legend>' . esc_html__( 'On phones', 'cokama-spreadsheet-tables' ) . '</legend>';
		echo '<div class="cokama-st-phones" id="cokama-st-phones">';
		foreach ( Config::phone_modes() as $id => $label ) {
			echo '<label class="cokama-st-phone"><input type="radio" name="cokama-st-phone" value="' . esc_attr( (string) $id ) . '"' . ( $settings['phone'] === $id ? ' checked' : '' ) . ' /> ' . esc_html( (string) $label ) . '</label>';
		}
		echo '</div>';
		echo '<div class="cokama-st-hide-columns" id="cokama-st-hide-columns" hidden>';
		echo '<p class="cokama-st-muted">' . esc_html__( 'Columns to hide on phones:', 'cokama-spreadsheet-tables' ) . '</p>';
		echo '<div id="cokama-st-hide-list"></div>';
		echo '</div>';
		echo '</fieldset>';

		echo '<fieldset class="cokama-st-fieldset"><legend>' . esc_html__( 'Behaviour', 'cokama-spreadsheet-tables' ) . '</legend>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-sticky-header"' . ( ! empty( $settings['sticky_header'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Sticky header row', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-sticky-first"' . ( ! empty( $settings['sticky_first'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Sticky first column', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-borders"' . ( ! empty( $settings['borders'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Cell borders', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-sort"' . ( ! empty( $settings['sort'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Sortable headings', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-search"' . ( ! empty( $settings['search'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Search box', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-paging"' . ( ! empty( $settings['paging'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Paging', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '<p><label for="cokama-st-rows">' . esc_html__( 'Rows per page', 'cokama-spreadsheet-tables' ) . '</label> ';
		echo '<input type="number" id="cokama-st-rows" class="small-text" min="5" max="500" step="5" value="' . esc_attr( (string) $settings['rows_per_page'] ) . '" /></p>';
		echo '<label class="cokama-st-toggle"><input type="checkbox" id="cokama-st-updated"' . ( ! empty( $settings['show_updated'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Show the "Last updated" date', 'cokama-spreadsheet-tables' ) . '</label>';
		echo '</fieldset>';

		echo '<fieldset class="cokama-st-fieldset"><legend>' . esc_html__( 'Preview', 'cokama-spreadsheet-tables' ) . '</legend>';
		echo '<div class="cokama-st-devices" role="group" aria-label="' . esc_attr__( 'Preview width', 'cokama-spreadsheet-tables' ) . '">';
		echo '<button type="button" class="button cokama-st-device is-active" data-device="desktop">' . esc_html__( 'Desktop', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<button type="button" class="button cokama-st-device" data-device="tablet">' . esc_html__( 'Tablet', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<button type="button" class="button cokama-st-device" data-device="phone">' . esc_html__( 'Phone', 'cokama-spreadsheet-tables' ) . '</button>';
		echo '</div>';
		echo '<div class="cokama-st-preview cokama-st-preview--desktop" id="cokama-st-preview-3"></div>';
		echo '</fieldset>';

		/**
		 * Pro add-on hook: add editing panels to step 3.
		 *
		 * @param bool                     $editing Whether this is edit mode.
		 * @param array<string,mixed>|null $record  Stored record.
		 */
		do_action( 'cokama_st_editor_panels', $editing, $record );

		echo '<p class="cokama-st-step__actions">';
		echo '<button type="button" class="button cokama-st-back" data-back="2">' . esc_html__( 'Back', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<button type="button" class="button button-primary cokama-st-next" data-next="4">' . esc_html__( 'Finish', 'cokama-spreadsheet-tables' ) . '</button> ';
		echo '<span class="cokama-st-spinner" hidden>' . esc_html__( 'Saving the table…', 'cokama-spreadsheet-tables' ) . '</span>';
		echo '</p>';
		echo '</section>';
	}

	/**
	 * Step 4 markup.
	 *
	 * @param bool $editing  Edit mode.
	 * @param int  $table_id Table id.
	 * @return void
	 */
	private function render_step_four( $editing, $table_id ) {
		$shortcode = $table_id > 0 ? '[cokama_table id="' . $table_id . '"]' : '';

		echo '<section class="cokama-st-step" data-step="4" hidden>';
		echo '<h2>' . esc_html__( 'That is the table', 'cokama-spreadsheet-tables' ) . '</h2>';
		echo '<p class="cokama-st-step__intro">' . esc_html__( 'Paste the shortcode into any page, or add the Cokama Table block or Elementor widget and pick this table.', 'cokama-spreadsheet-tables' ) . '</p>';
		echo '<p class="cokama-st-shortcode"><code id="cokama-st-done-shortcode">' . esc_html( $shortcode ) . '</code> ';
		echo '<button type="button" class="button cokama-st-copy" data-copy="' . esc_attr( $shortcode ) . '">' . esc_html__( 'Copy', 'cokama-spreadsheet-tables' ) . '</button></p>';
		echo '<ul class="cokama-st-tips">';
		echo '<li>' . esc_html__( 'Block editor: add the "Cokama Table" block and choose this table.', 'cokama-spreadsheet-tables' ) . '</li>';
		echo '<li>' . esc_html__( 'Elementor: drag the "Cokama Table" widget into the page and choose this table.', 'cokama-spreadsheet-tables' ) . '</li>';
		echo '<li>' . esc_html__( 'Classic editor: paste the shortcode where you want the table.', 'cokama-spreadsheet-tables' ) . '</li>';
		echo '</ul>';
		echo '<p class="cokama-st-step__actions">';
		if ( $editing ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) ) . '">' . esc_html__( 'Back to tables', 'cokama-spreadsheet-tables' ) . '</a> ';
		}
		echo '<a class="button cokama-st-edit-settings" href="#">' . esc_html__( 'View table settings', 'cokama-spreadsheet-tables' ) . '</a> ';
		echo '<a class="button button-primary cokama-st-add-another" href="' . esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=add' ) ) . '">' . esc_html__( 'Add another table', 'cokama-spreadsheet-tables' ) . '</a>';
		echo '</p>';
		echo '</section>';
	}

	/**
	 * Settings screen.
	 *
	 * @return void
	 */
	public function render_settings() {
		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$settings = Config::all();

		$this->page(
			__( 'Table settings', 'cokama-spreadsheet-tables' ),
			function () use ( $settings ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cokama-st-settings">';
				wp_nonce_field( 'cokama_st_settings' );
				echo '<input type="hidden" name="action" value="cokama_st_settings" />';

				echo '<table class="form-table" role="presentation"><tbody>';

				echo '<tr><th scope="row"><label for="cokama-st-default-preset">' . esc_html__( 'Default style', 'cokama-spreadsheet-tables' ) . '</label></th><td>';
				echo '<select id="cokama-st-default-preset" name="default_preset">';
				foreach ( Config::presets() as $id => $preset ) {
					echo '<option value="' . esc_attr( (string) $id ) . '"' . ( $settings['default_preset'] === $id ? ' selected' : '' ) . '>' . esc_html( (string) $preset['label'] ) . '</option>';
				}
				echo '</select></td></tr>';

				echo '<tr><th scope="row"><label for="cokama-st-rows-default">' . esc_html__( 'Rows per page', 'cokama-spreadsheet-tables' ) . '</label></th><td>';
				echo '<input type="number" id="cokama-st-rows-default" name="rows_per_page" min="5" max="500" step="5" value="' . esc_attr( (string) $settings['rows_per_page'] ) . '" class="small-text" /></td></tr>';

				echo '<tr><th scope="row">' . esc_html__( 'Original files', 'cokama-spreadsheet-tables' ) . '</th><td>';
				echo '<label><input type="checkbox" name="keep_files" value="1"' . ( ! empty( $settings['keep_files'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Keep the uploaded spreadsheet after import', 'cokama-spreadsheet-tables' ) . '</label>';
				echo '<p class="description">' . esc_html__( 'Files are stored in a folder that blocks direct access. With this off, each file is deleted once the table is saved.', 'cokama-spreadsheet-tables' ) . '</p></td></tr>';

				echo '<tr><th scope="row">' . esc_html__( 'Uninstall', 'cokama-spreadsheet-tables' ) . '</th><td>';
				echo '<label><input type="checkbox" name="remove_on_uninstall" value="1"' . ( ! empty( $settings['remove_on_uninstall'] ) ? ' checked' : '' ) . ' /> ' . esc_html__( 'Remove all tables and data when the plugin is deleted', 'cokama-spreadsheet-tables' ) . '</label>';
				echo '<p class="description">' . esc_html__( 'Off by default. With this off, deleting the plugin leaves your tables in place.', 'cokama-spreadsheet-tables' ) . '</p></td></tr>';

				echo '</tbody></table>';

				submit_button( __( 'Save settings', 'cokama-spreadsheet-tables' ) );
				echo '</form>';

				Pro::render();
			}
		);
	}

	/**
	 * Re-import screen.
	 *
	 * @return void
	 */
	private function render_reimport() {
		$table_id = Request::integer( 'table' );
		$record   = $this->tables->get( $table_id );
		if ( null === $record || null === $record['table'] ) {
			wp_die( esc_html__( 'That table could not be found.', 'cokama-spreadsheet-tables' ) );
		}

		$this->page(
			/* translators: %s: table name. */
			sprintf( __( 'Re-import %s', 'cokama-spreadsheet-tables' ), $record['title'] ),
			function () use ( $record, $table_id ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" class="cokama-st-reimport">';
				wp_nonce_field( 'cokama_st_reimport_' . $table_id );
				echo '<input type="hidden" name="action" value="cokama_st_reimport" />';
				echo '<input type="hidden" name="table" value="' . esc_attr( (string) $table_id ) . '" />';

				echo '<p>' . esc_html__( 'Your column names, types and style are kept. Only the rows change.', 'cokama-spreadsheet-tables' ) . '</p>';

				echo '<p><label for="cokama-st-reimport-file">' . esc_html__( 'New file', 'cokama-spreadsheet-tables' ) . '</label><br />';
				echo '<input type="file" id="cokama-st-reimport-file" name="cokama_st_file" accept=".xlsx,.xls,.ods,.csv,.json" /></p>';

				echo '<p><label for="cokama-st-reimport-url">' . esc_html__( 'Or fetch the web address again', 'cokama-spreadsheet-tables' ) . '</label><br />';
				echo '<input type="url" id="cokama-st-reimport-url" name="cokama_st_url" class="regular-text code" value="' . esc_attr( isset( $record['source']['url'] ) ? (string) $record['source']['url'] : '' ) . '" /></p>';

				echo '<fieldset class="cokama-st-fieldset"><legend>' . esc_html__( 'What should happen to the rows?', 'cokama-spreadsheet-tables' ) . '</legend>';
				echo '<label><input type="radio" name="mode" value="replace" checked /> ' . esc_html__( 'Replace the table with the new file', 'cokama-spreadsheet-tables' ) . '</label><br />';
				echo '<label><input type="radio" name="mode" value="append" /> ' . esc_html__( 'Append the new rows to the table', 'cokama-spreadsheet-tables' ) . '</label>';
				echo '</fieldset>';

				echo '<p><label><input type="checkbox" name="keep_styles" value="1" checked /> ' . esc_html__( 'Keep my spreadsheet&#8217;s look', 'cokama-spreadsheet-tables' ) . '</label></p>';

				submit_button( __( 'Re-import', 'cokama-spreadsheet-tables' ) );
				echo '</form>';
			}
		);
	}

	/**
	 * Render the shared page chrome.
	 *
	 * @param string   $title   Title.
	 * @param callable $content Body.
	 * @return void
	 */
	private function page( $title, $content ) {
		$this->core->page()->render(
			array(
				'title'   => $title,
				'version' => COKAMA_ST_VERSION,
				'tagline' => __( 'Spreadsheets as tables, keeping their look.', 'cokama-spreadsheet-tables' ),
			),
			function () use ( $content ) {
				$this->notice();
				call_user_func( $content );
			}
		);
	}

	/**
	 * Show a queued notice.
	 *
	 * @return void
	 */
	private function notice() {
		$key    = 'cokama_st_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( $key );

		$type = isset( $notice['type'] ) && 'error' === $notice['type'] ? 'error' : 'success';
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $type ),
			esc_html( (string) $notice['message'] )
		);
	}

	/**
	 * Queue a notice for the next screen.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 * @return void
	 */
	private function queue_notice( $type, $message ) {
		set_transient(
			'cokama_st_notice_' . get_current_user_id(),
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => (string) $message,
			),
			60
		);
	}

	/**
	 * Handle bulk trash from the list screen.
	 *
	 * @return void
	 */
	private function maybe_bulk_action() {
		$action = sanitize_key( Request::post( 'action' ) );
		if ( '-1' === $action || '' === $action ) {
			$action = sanitize_key( Request::post( 'action2' ) );
		}

		if ( 'trash' !== $action ) {
			return;
		}
		check_admin_referer( 'bulk-cokama_tables' );

		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$ids  = isset( $_POST['table'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['table'] ) ) : array();
		$done = 0;
		foreach ( $ids as $id ) {
			if ( $this->tables->trash( (int) $id ) ) {
				++$done;
			}
		}

		$this->queue_notice(
			'success',
			sprintf(
				/* translators: %d: number of tables. */
				_n( '%d table moved to trash.', '%d tables moved to trash.', $done, 'cokama-spreadsheet-tables' ),
				$done
			)
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) );
		exit;
	}

	/**
	 * Row actions: trash, restore, delete permanently.
	 *
	 * @return void
	 */
	public function handle_row_action() {
		$table_id = isset( $_GET['table'] ) ? absint( wp_unslash( $_GET['table'] ) ) : 0;
		check_admin_referer( 'cokama_st_row_' . $table_id );

		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$do  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( (string) $_GET['do'] ) ) : '';
		$url = admin_url( 'admin.php?page=' . COKAMA_ST_SLUG );

		if ( 'trash' === $do && $this->tables->trash( $table_id ) ) {
			$this->queue_notice( 'success', __( 'Table moved to trash.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( $url );
			exit;
		}
		if ( 'restore' === $do ) {
			wp_untrash_post( $table_id );
			$this->queue_notice( 'success', __( 'Table restored.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( $url );
			exit;
		}
		if ( 'delete' === $do && $this->tables->delete( $table_id ) ) {
			$this->queue_notice( 'success', __( 'Table deleted.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( add_query_arg( 'status', 'trash', $url ) );
			exit;
		}

		$this->queue_notice( 'error', __( 'That action could not be completed.', 'cokama-spreadsheet-tables' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Save the settings form.
	 *
	 * @return void
	 */
	public function handle_settings() {
		check_admin_referer( 'cokama_st_settings' );

		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$preset     = isset( $_POST['default_preset'] ) ? sanitize_key( wp_unslash( (string) $_POST['default_preset'] ) ) : 'keep';
		$rows       = isset( $_POST['rows_per_page'] ) ? max( 5, min( 500, absint( wp_unslash( $_POST['rows_per_page'] ) ) ) ) : 25;
		$keep_files = ! empty( $_POST['keep_files'] );
		$remove     = ! empty( $_POST['remove_on_uninstall'] );

		Config::update(
			array(
				'default_preset'      => Config::is_preset( $preset ) ? $preset : 'keep',
				'rows_per_page'       => $rows,
				'keep_files'          => $keep_files,
				'remove_on_uninstall' => $remove,
			)
		);

		$this->queue_notice( 'success', __( 'Settings saved.', 'cokama-spreadsheet-tables' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '-settings' ) );
		exit;
	}

	/**
	 * Re-import handler.
	 *
	 * @throws ImportException When the replacement file cannot be read.
	 * @return void
	 */
	public function handle_reimport() {
		$table_id = isset( $_POST['table'] ) ? absint( wp_unslash( $_POST['table'] ) ) : 0;
		check_admin_referer( 'cokama_st_reimport_' . $table_id );

		if ( ! current_user_can( Config::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) );
		}

		$record = $this->tables->get( $table_id );
		$url    = admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=reimport&table=' . $table_id );
		if ( null === $record || null === $record['table'] ) {
			$this->queue_notice( 'error', __( 'That table could not be found.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) );
			exit;
		}

		$keep_styles = isset( $_POST['keep_styles'] ) && '1' === sanitize_key( wp_unslash( $_POST['keep_styles'] ) );
		$mode        = isset( $_POST['mode'] ) && 'append' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'append' : 'replace';
		$uploads     = new Uploads();
		$stored      = null;

		try {
			$file = array();
			if ( isset( $_FILES['cokama_st_file']['name'] ) ) {
				$file = array(
					'name'     => sanitize_file_name( wp_unslash( (string) $_FILES['cokama_st_file']['name'] ) ),
					'tmp_name' => sanitize_text_field( wp_unslash( (string) ( $_FILES['cokama_st_file']['tmp_name'] ?? '' ) ) ),
					'type'     => sanitize_mime_type( wp_unslash( (string) ( $_FILES['cokama_st_file']['type'] ?? '' ) ) ),
					'error'    => absint( wp_unslash( ( $_FILES['cokama_st_file']['error'] ?? 0 ) ) ),
					'size'     => absint( wp_unslash( ( $_FILES['cokama_st_file']['size'] ?? 0 ) ) ),
				);
			}
			if ( ! empty( $file['name'] ) ) {
				$stored = $uploads->store( $file );
				$table  = $this->importer->read_file( $stored['path'], $stored['name'], array( 'keep_styles' => $keep_styles ) );
			} else {
				$url_value = isset( $_POST['cokama_st_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['cokama_st_url'] ) ) : '';
				if ( '' === $url_value ) {
					throw new ImportException( __( 'Choose a file or type a web address.', 'cokama-spreadsheet-tables' ) );
				}
				$table = $this->importer->read_url( $url_value, array( 'keep_styles' => $keep_styles ) );
			}

			if ( 'append' === $mode ) {
				$table = $this->importer->append( $record['table'], $table );
			} else {
				$table = $this->importer->replace( $record['settings'], $table );
			}

			$settings = $record['settings'];
			if ( null !== $stored ) {
				$settings['source'] = array(
					'type'  => 'file',
					'name'  => $stored['name'],
					'url'   => '',
					'sheet' => '',
					'range' => '',
				);
			}
			$saved = $this->tables->save( $table_id, $record['title'], $table, $settings );
			if ( 0 === $saved ) {
				throw new ImportException( __( 'The table could not be saved.', 'cokama-spreadsheet-tables' ) );
			}
			if ( null !== $stored && ! Config::get( 'keep_files', false ) ) {
				$uploads->delete( $stored['path'] );
			}

			$this->queue_notice( 'success', __( 'Table re-imported.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ) );
			exit;
		} catch ( ImportException $exception ) {
			if ( null !== $stored ) {
				$uploads->delete( $stored['path'] );
			}
			$this->queue_notice( 'error', $exception->getMessage() );
			wp_safe_redirect( $url );
			exit;
		} catch ( \Exception $exception ) {
			if ( null !== $stored ) {
				$uploads->delete( $stored['path'] );
			}
			$this->queue_notice( 'error', __( 'The file could not be read.', 'cokama-spreadsheet-tables' ) );
			wp_safe_redirect( $url );
			exit;
		}
	}

	/**
	 * AJAX: read a file or URL and return a preview.
	 *
	 * @throws ImportException When the source cannot be read.
	 * @return void
	 */
	public function ajax_preview() {
		check_ajax_referer( 'cokama_st_wizard', 'nonce' );
		if ( ! current_user_can( Config::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) ), 403 );
		}

		$keep_styles = '1' === sanitize_key( wp_unslash( isset( $_POST['keep_styles'] ) ? $_POST['keep_styles'] : '1' ) );
		$range       = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['range'] ) ) : '';
		$sheet       = isset( $_POST['sheet'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['sheet'] ) ) : '';
		$header      = isset( $_POST['header_rows'] ) ? (int) $_POST['header_rows'] : null;
		$uploads     = new Uploads();
		$stored      = null;
		$file        = array();
		if ( isset( $_FILES['file']['name'] ) ) {
			$file = array(
				'name'     => sanitize_file_name( wp_unslash( (string) ( $_FILES['file']['name'] ?? '' ) ) ),
				'tmp_name' => sanitize_text_field( wp_unslash( (string) ( $_FILES['file']['tmp_name'] ?? '' ) ) ),
				'type'     => sanitize_mime_type( wp_unslash( (string) ( $_FILES['file']['type'] ?? '' ) ) ),
				'error'    => absint( wp_unslash( $_FILES['file']['error'] ?? 0 ) ),
				'size'     => absint( wp_unslash( $_FILES['file']['size'] ?? 0 ) ),
			);
		}

		$args = array(
			'keep_styles' => $keep_styles,
			'range'       => $range,
			'sheet'       => $sheet,
		);
		if ( null !== $header ) {
			$args['header_rows'] = $header;
		}

		try {
			$path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['path'] ) ) : '';
			$name = isset( $_POST['name'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['name'] ) ) : '';

			if ( '' !== $path ) {
				if ( ! $uploads->is_ours( $path ) ) {
					throw new ImportException( __( 'That file is no longer available. Choose it again.', 'cokama-spreadsheet-tables' ) );
				}
				$table  = $this->importer->read_file( $path, $name, $args );
				$sheets = $this->importer->sheets( $path, $name );
			} elseif ( ! empty( $file['name'] ) ) {
				$stored = $uploads->store( $file );
				$table  = $this->importer->read_file( $stored['path'], $stored['name'], $args );
				$sheets = $this->importer->sheets( $stored['path'], $stored['name'] );
			} else {
				$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : '';
				if ( '' === $url ) {
					throw new ImportException( __( 'Choose a file or type a web address.', 'cokama-spreadsheet-tables' ) );
				}
				$table  = $this->importer->read_url( $url, $args );
				$sheets = $this->importer->sheets_from_url( $url );
			}

			$preview           = $this->importer->preview( $table );
			$preview['sheets'] = array_values( (array) $sheets );
			$preview['path']   = null !== $stored ? $stored['path'] : $path;
			$preview['name']   = null !== $stored ? $stored['name'] : $name;
			$preview['url']    = isset( $url ) ? $url : '';
			$preview['source'] = isset( $url ) && '' !== $url ? 'url' : 'file';

			wp_send_json_success( $preview );
		} catch ( ImportException $exception ) {
			if ( null !== $stored ) {
				$uploads->delete( $stored['path'] );
			}
			wp_send_json_error( array( 'message' => $exception->getMessage() ), 400 );
		} catch ( \Exception $exception ) {
			if ( null !== $stored ) {
				$uploads->delete( $stored['path'] );
			}
			wp_send_json_error( array( 'message' => __( 'The spreadsheet could not be read.', 'cokama-spreadsheet-tables' ) ), 400 );
		}
	}

	/**
	 * AJAX: create a table from an already-previewed source.
	 *
	 * @throws ImportException When the source cannot be read.
	 * @return void
	 */
	public function ajax_create() {
		check_ajax_referer( 'cokama_st_wizard', 'nonce' );
		if ( ! current_user_can( Config::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) ), 403 );
		}

		$settings = $this->settings_from_request();
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['title'] ) ) : '';
		$source   = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( (string) $_POST['source'] ) ) : 'file';
		$uploads  = new Uploads();
		$stored   = null;

		$args = array(
			'keep_styles' => isset( $settings['keep_styles'] ) ? (bool) $settings['keep_styles'] : true,
			'range'       => isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['range'] ) ) : '',
			'sheet'       => isset( $_POST['sheet'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['sheet'] ) ) : '',
			'header_rows' => isset( $settings['header_rows'] ) ? (int) $settings['header_rows'] : 1,
		);

		try {
			if ( 'url' === $source ) {
				$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : '';
				if ( '' === $url ) {
					throw new ImportException( __( 'The web address is missing.', 'cokama-spreadsheet-tables' ) );
				}
				$table = $this->importer->read_url( $url, $args );

				$settings['source'] = array(
					'type'  => 'url',
					'name'  => basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
					'url'   => $url,
					'sheet' => $args['sheet'],
					'range' => $args['range'],
				);
			} else {
				$path = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['path'] ) ) : '';
				$name = isset( $_POST['name'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['name'] ) ) : '';
				if ( '' === $path || ! $uploads->is_ours( $path ) ) {
					throw new ImportException( __( 'That file is no longer available. Choose it again.', 'cokama-spreadsheet-tables' ) );
				}
				$table  = $this->importer->read_file( $path, $name, $args );
				$stored = array(
					'path' => $path,
					'name' => $name,
				);

				$settings['source'] = array(
					'type'  => 'file',
					'name'  => $name,
					'url'   => '',
					'sheet' => $args['sheet'],
					'range' => $args['range'],
				);
			}

			$settings['columns'] = Columns::match_table( $settings['columns'], $table );

			$post_id = $this->tables->save( 0, $title, $table, $settings );
			if ( 0 === $post_id ) {
				throw new ImportException( __( 'The table could not be saved.', 'cokama-spreadsheet-tables' ) );
			}

			if ( null !== $stored && ! Config::get( 'keep_files', false ) ) {
				$uploads->delete( $stored['path'] );
			}

			wp_send_json_success(
				array(
					'id'        => $post_id,
					'shortcode' => '[cokama_table id="' . $post_id . '"]',
					'editUrl'   => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=edit&table=' . $post_id ),
					'listUrl'   => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ),
				)
			);
		} catch ( ImportException $exception ) {
			wp_send_json_error( array( 'message' => $exception->getMessage() ), 400 );
		} catch ( \Exception $exception ) {
			wp_send_json_error( array( 'message' => __( 'The table could not be saved.', 'cokama-spreadsheet-tables' ) ), 400 );
		}
	}

	/**
	 * AJAX: save settings for an existing table, keeping its data.
	 *
	 * @return void
	 */
	public function ajax_update() {
		check_ajax_referer( 'cokama_st_wizard', 'nonce' );
		if ( ! current_user_can( Config::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage tables on this site.', 'cokama-spreadsheet-tables' ) ), 403 );
		}

		$table_id = isset( $_POST['table'] ) ? absint( wp_unslash( (string) $_POST['table'] ) ) : 0;
		$record   = $this->tables->get( $table_id );
		if ( null === $record || null === $record['table'] ) {
			wp_send_json_error( array( 'message' => __( 'That table could not be found.', 'cokama-spreadsheet-tables' ) ), 404 );
		}

		$settings            = $this->settings_from_request();
		$settings['columns'] = Columns::match_table( $settings['columns'], $record['table'] );
		$title               = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['title'] ) ) : $record['title'];

		// Editing settings does not re-read the source, so keep the original.
		if ( ! empty( $record['settings']['source'] ) ) {
			$settings['source'] = $record['settings']['source'];
		}

		$saved = $this->tables->save( $table_id, $title, $record['table'], $settings );
		if ( 0 === $saved ) {
			wp_send_json_error( array( 'message' => __( 'The table could not be saved.', 'cokama-spreadsheet-tables' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'id'        => $table_id,
				'shortcode' => '[cokama_table id="' . $table_id . '"]',
				'editUrl'   => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=edit&table=' . $table_id ),
				'listUrl'   => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG ),
			)
		);
	}

	/**
	 * AJAX: dismiss the Get Pro line for this user.
	 *
	 * @return void
	 */
	public function ajax_dismiss_pro() {
		check_ajax_referer( 'cokama_st_pro', 'nonce' );

		if ( ! current_user_can( Config::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'cokama-spreadsheet-tables' ) ), 403 );
		}

		update_user_meta( get_current_user_id(), Pro::META, 1 );
		wp_send_json_success();
	}

	/**
	 * Settings posted by the wizard.
	 *
	 * @return array<string,mixed>
	 */
	private function settings_from_request() {
		check_ajax_referer( 'cokama_st_wizard', 'nonce' );

		$encoded = isset( $_POST['settings'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['settings'] ) ) : '';
		$raw     = '' === $encoded ? array() : json_decode( base64_decode( $encoded ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The wizard sends its settings as base64 JSON; the value is sanitised above and every field is sanitised again below.
		$raw     = is_array( $raw ) ? $raw : array();

		$settings            = Settings::sanitise( $raw );
		$settings['columns'] = Columns::normalise( isset( $raw['columns'] ) ? $raw['columns'] : array() );
		if ( isset( $raw['keep_styles'] ) ) {
			$settings['keep_styles'] = ! empty( $raw['keep_styles'] );
		}

		return $settings;
	}
}
