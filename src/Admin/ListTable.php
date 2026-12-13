<?php
/**
 * Tables list table.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Admin;

use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Support\Request;
use Cokama\SpreadsheetTables\Support\Usage;

/**
 * The Cokama Tools > Tables list.
 */
final class ListTable extends \WP_List_Table {

	/**
	 * Repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Counts keyed by post id.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $counts = array();

	/**
	 * Usage map.
	 *
	 * @var Usage
	 */
	private $usage;

	/**
	 * Build the list table.
	 *
	 * @param Tables $tables Repository.
	 */
	public function __construct( Tables $tables ) {
		parent::__construct(
			array(
				'singular' => 'cokama_table',
				'plural'   => 'cokama_tables',
				'ajax'     => false,
			)
		);

		$this->tables = $tables;
		$this->usage  = new Usage();
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox" />',
			'title'   => __( 'Table', 'cokama-spreadsheet-tables' ),
			'size'    => __( 'Size', 'cokama-spreadsheet-tables' ),
			'used_on' => __( 'Used on', 'cokama-spreadsheet-tables' ),
			'updated' => __( 'Last edited', 'cokama-spreadsheet-tables' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	protected function get_sortable_columns() {
		return array(
			'title'   => array( 'title', false ),
			'updated' => array( 'date', true ),
		);
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'title';
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'trash' => __( 'Move to trash', 'cokama-spreadsheet-tables' ),
		);
	}

	/**
	 * Views (all / trash).
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$current = sanitize_key( Request::get( 'status', 'all' ) );
		$base    = admin_url( 'admin.php?page=' . COKAMA_ST_SLUG );

		$all   = $this->tables->total( '', array( 'publish', 'draft', 'pending', 'private' ) );
		$trash = $this->tables->total( '', array( 'trash' ) );

		$views = array(
			'all'   => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $base ),
				'all' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'cokama-spreadsheet-tables' ),
				(int) $all
			),
			'trash' => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'trash', $base ) ),
				'trash' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'Trash', 'cokama-spreadsheet-tables' ),
				(int) $trash
			),
		);

		return $views;
	}

	/**
	 * Load rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;
		$paged    = max( 1, Request::integer( 'paged', 1 ) );
		$search   = sanitize_text_field( Request::get( 's' ) );
		$status   = 'trash' === Request::get( 'status' ) ? array( 'trash' ) : array( 'publish', 'draft', 'pending', 'private' );

		$orderby = sanitize_key( Request::get( 'orderby', 'date' ) );
		$order   = 'asc' === strtolower( Request::get( 'order' ) ) ? 'ASC' : 'DESC';
		if ( ! in_array( $orderby, array( 'date', 'title' ), true ) ) {
			$orderby = 'date';
		}

		$this->items = $this->tables->posts(
			array(
				'status'  => $status,
				'search'  => $search,
				'limit'   => $per_page,
				'offset'  => ( $paged - 1 ) * $per_page,
				'orderby' => $orderby,
				'order'   => $order,
			)
		);

		$this->counts = $this->tables->counts();

		$this->set_pagination_args(
			array(
				'total_items' => $this->tables->total( $search, $status ),
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $this->tables->total( $search, $status ) / $per_page ),
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param \WP_Post $item Row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="table[]" value="%d" />', (int) $item->ID );
	}

	/**
	 * Name column with actions and the shortcode.
	 *
	 * @param \WP_Post $item Row.
	 * @return string
	 */
	public function column_title( $item ) {
		$id        = (int) $item->ID;
		$base      = admin_url( 'admin.php?page=' . COKAMA_ST_SLUG );
		$name      = '' !== (string) $item->post_title ? (string) $item->post_title : __( 'Untitled table', 'cokama-spreadsheet-tables' );
		$shortcode = '[cokama_table id="' . $id . '"]';

		$title = sprintf(
			'<strong><a class="row-title" href="%s">%s</a></strong>',
			esc_url(
				add_query_arg(
					array(
						'action' => 'edit',
						'table'  => $id,
					),
					$base
				)
			),
			esc_html( $name )
		);

		$actions = array();
		if ( 'trash' === $item->post_status ) {
			$actions['restore'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $this->action_url( 'restore', $id ) ),
				esc_html__( 'Restore', 'cokama-spreadsheet-tables' )
			);
			$actions['delete']  = sprintf(
				'<a href="%s" class="submitdelete">%s</a>',
				esc_url( $this->action_url( 'delete', $id ) ),
				esc_html__( 'Delete permanently', 'cokama-spreadsheet-tables' )
			);
		} else {
			$actions['edit']     = sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					add_query_arg(
						array(
							'action' => 'edit',
							'table'  => $id,
						),
						$base
					)
				),
				esc_html__( 'Edit settings', 'cokama-spreadsheet-tables' )
			);
			$actions['reimport'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					add_query_arg(
						array(
							'action' => 'reimport',
							'table'  => $id,
						),
						$base
					)
				),
				esc_html__( 'Re-import', 'cokama-spreadsheet-tables' )
			);
			$actions['trash']    = sprintf(
				'<a href="%s" class="submitdelete">%s</a>',
				esc_url( $this->action_url( 'trash', $id ) ),
				esc_html__( 'Trash', 'cokama-spreadsheet-tables' )
			);
		}

		/**
		 * Filter the row actions shown in the tables list.
		 *
		 * @param array<string,string> $actions Action HTML keyed by action name.
		 * @param \WP_Post             $item    Table post.
		 */
		$actions = apply_filters( 'cokama_st_table_actions', $actions, $item );

		$shortcode_html = sprintf(
			'<div class="cokama-st-shortcode"><code>%s</code> <button type="button" class="button button-small cokama-st-copy" data-copy="%s">%s</button></div>',
			esc_html( $shortcode ),
			esc_attr( $shortcode ),
			esc_html__( 'Copy', 'cokama-spreadsheet-tables' )
		);

		return $title . $this->row_actions( $actions ) . $shortcode_html;
	}

	/**
	 * Size column.
	 *
	 * @param \WP_Post $item Row.
	 * @return string
	 */
	public function column_size( $item ) {
		$id     = (int) $item->ID;
		$rows   = isset( $this->counts[ $id ]['rows'] ) ? (int) $this->counts[ $id ]['rows'] : 0;
		$cols   = isset( $this->counts[ $id ]['cols'] ) ? (int) $this->counts[ $id ]['cols'] : 0;
		$header = (int) $this->tables->settings( $id )['header_rows'];
		$rows   = max( 0, $rows - $header );

		return sprintf(
			/* translators: 1: row count, 2: column count. */
			esc_html__( '%1$d rows &times; %2$d columns', 'cokama-spreadsheet-tables' ),
			(int) $rows,
			(int) $cols
		);
	}

	/**
	 * Used on column.
	 *
	 * @param \WP_Post $item Row.
	 * @return string
	 */
	public function column_used_on( $item ) {
		$entries = $this->usage->for_table( (int) $item->ID );
		if ( empty( $entries ) ) {
			return '<span class="cokama-st-muted">' . esc_html__( 'Not used yet', 'cokama-spreadsheet-tables' ) . '</span>';
		}

		$links = array();
		foreach ( array_slice( $entries, 0, 3 ) as $entry ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( (string) $entry['url'] ),
				esc_html( '' !== $entry['title'] ? (string) $entry['title'] : __( '(no title)', 'cokama-spreadsheet-tables' ) )
			);
		}

		$html = implode( ', ', $links );
		if ( count( $entries ) > 3 ) {
			$html .= ' ' . sprintf(
				/* translators: %d: number of further pages. */
				esc_html__( 'and %d more', 'cokama-spreadsheet-tables' ),
				count( $entries ) - 3
			);
		}

		return $html;
	}

	/**
	 * Last edited column.
	 *
	 * @param \WP_Post $item Row.
	 * @return string
	 */
	public function column_updated( $item ) {
		$id      = (int) $item->ID;
		$updated = isset( $this->counts[ $id ]['updated'] ) ? (string) $this->counts[ $id ]['updated'] : '';
		if ( '' === $updated ) {
			return esc_html( get_the_modified_date( (string) get_option( 'date_format' ), $item ) );
		}

		$stamp = strtotime( $updated . ' UTC' );

		return esc_html( false === $stamp ? $updated : wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $stamp ) );
	}

	/**
	 * Default column.
	 *
	 * @param \WP_Post $item        Row.
	 * @param string   $column_name Column.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * Empty state.
	 *
	 * @return void
	 */
	public function no_items() {
		echo '<div class="cokama-st-empty">';
		echo wp_kses( $this->empty_illustration(), self::svg_html() );
		echo '<h2>' . esc_html__( 'No tables yet', 'cokama-spreadsheet-tables' ) . '</h2>';
		echo '<p>' . esc_html__( 'Add your first table from an Excel, ODS or CSV file. Your colours, fonts and borders come along with it.', 'cokama-spreadsheet-tables' ) . '</p>';
		echo '<p><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=add' ) ) . '">' . esc_html__( 'Add table', 'cokama-spreadsheet-tables' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Small inline illustration for the empty state.
	 *
	 * @return string
	 */
	private function empty_illustration() {
		return '<svg class="cokama-st-empty__art" width="160" height="110" viewBox="0 0 160 110" role="img" aria-hidden="true" focusable="false">'
			. '<rect x="10" y="14" width="140" height="86" rx="6" fill="#f6f7f7" stroke="#c3c4c7" stroke-width="2"/>'
			. '<rect x="10" y="14" width="140" height="20" rx="6" fill="#2271b1"/>'
			. '<rect x="10" y="28" width="140" height="6" fill="#2271b1"/>'
			. '<rect x="22" y="46" width="38" height="8" rx="2" fill="#dcdcde"/>'
			. '<rect x="22" y="62" width="52" height="8" rx="2" fill="#dcdcde"/>'
			. '<rect x="22" y="78" width="44" height="8" rx="2" fill="#dcdcde"/>'
			. '<rect x="84" y="46" width="52" height="8" rx="2" fill="#dcdcde"/>'
			. '<rect x="84" y="62" width="34" height="8" rx="2" fill="#dcdcde"/>'
			. '<rect x="84" y="78" width="46" height="8" rx="2" fill="#dcdcde"/>'
			. '</svg>';
	}

	/**
	 * Allowed SVG tags and attributes for the empty state illustration.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private static function svg_html() {
		$svg = array(
			'class'           => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'role'            => true,
			'aria-hidden'     => true,
			'aria-label'      => true,
			'focusable'       => true,
			'xmlns'           => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'x'               => true,
			'y'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'ry'              => true,
			'd'               => true,
			'points'          => true,
		);

		return array(
			'svg'      => $svg,
			'g'        => $svg,
			'path'     => $svg,
			'rect'     => $svg,
			'circle'   => $svg,
			'ellipse'  => $svg,
			'line'     => $svg,
			'polyline' => $svg,
			'polygon'  => $svg,
			'title'    => array(),
			'desc'     => array(),
		);
	}

	/**
	 * Nonced row action URL.
	 *
	 * @param string $op      Action.
	 * @param int    $post_id Table id.
	 * @return string
	 */
	private function action_url( $op, $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'cokama_st_row',
					'do'     => $op,
					'table'  => (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			'cokama_st_row_' . (int) $post_id
		);
	}
}
