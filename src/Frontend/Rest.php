<?php
/**
 * REST routes for the block picker and the server-side pager.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Frontend;

use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Support\Config;

/**
 * Two read-only routes.
 */
final class Rest {

	/**
	 * Namespace.
	 *
	 * @var string
	 */
	const NAMESPACE_V1 = 'cokama-st/v1';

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
	 * Build the routes.
	 *
	 * @param Tables   $tables   Repository.
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Tables $tables, Renderer $renderer ) {
		$this->tables   = $tables;
		$this->renderer = $renderer;
	}

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register both routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/tables',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_tables' ),
				'permission_callback' => array( $this, 'can_edit' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/tables/(?P<id>\d+)/rows',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rows' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'       => array(
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							return is_numeric( $value ) && (int) $value > 0;
						},
					),
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => 25,
						'sanitize_callback' => 'absint',
					),
					'search'   => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'sort'     => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'dir'      => array(
						'default'           => 'asc',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Permission for the picker route.
	 *
	 * @return bool
	 */
	public function can_edit() {
		return current_user_can( Config::capability() );
	}

	/**
	 * Table list for the block and widget pickers.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_tables() {
		$counts = $this->tables->counts();
		$out    = array();
		foreach ( $this->tables->posts( array( 'limit' => 200 ) ) as $post ) {
			$id    = (int) $post->ID;
			$out[] = array(
				'id'    => $id,
				'title' => (string) $post->post_title,
				'rows'  => isset( $counts[ $id ]['rows'] ) ? (int) $counts[ $id ]['rows'] : 0,
				'cols'  => isset( $counts[ $id ]['cols'] ) ? (int) $counts[ $id ]['cols'] : 0,
				'url'   => admin_url( 'admin.php?page=' . COKAMA_ST_SLUG . '&action=edit&table=' . $id ),
			);
		}

		return rest_ensure_response( $out );
	}

	/**
	 * One page of rows.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rows( $request ) {
		$id   = (int) $request['id'];
		$rows = $this->renderer->rows(
			$id,
			array(
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
				'search'   => (string) $request['search'],
				'sort'     => (string) $request['sort'],
				'dir'      => (string) $request['dir'],
			)
		);

		if ( null === $rows ) {
			return new \WP_Error( 'cokama_st_not_found', __( 'That table is not available.', 'cokama-spreadsheet-tables' ), array( 'status' => 404 ) );
		}

		/**
		 * Filter the rows returned by the server-side pager.
		 *
		 * @param array<string,mixed> $rows    Pager payload.
		 * @param int                 $id      Table id.
		 * @param \WP_REST_Request    $request Request.
		 */
		$rows = apply_filters( 'cokama_st_rest_fields', $rows, $id, $request );

		return rest_ensure_response( $rows );
	}
}
