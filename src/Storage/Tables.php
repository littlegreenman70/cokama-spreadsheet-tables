<?php
/**
 * Table storage: a post for the name and settings, a custom table for the data.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Storage;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Support\Columns;
use Cokama\SpreadsheetTables\Support\Config;

/**
 * Reads and writes tables.
 *
 * The post gives us titles, revisions, trash and the block/shortcode id. The
 * JSON payload lives in its own table so a 5,000-row import never lands in
 * wp_posts, and listing tables never loads any row data.
 */
final class Tables {

	/**
	 * Post type.
	 *
	 * @var string
	 */
	const POST_TYPE = 'cokama_table';

	/**
	 * Post meta key holding the settings.
	 *
	 * @var string
	 */
	const META = '_cokama_st_settings';

	/**
	 * Schema version.
	 *
	 * @var int
	 */
	const TABLE_VERSION = 1;

	/**
	 * Data table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'cokama_st_tables';
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'deleted_post', array( $this, 'delete_row' ) );
		add_action( 'save_post', array( $this, 'flush_usage_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_usage_cache' ) );
		add_action( 'edited_term', array( $this, 'flush_usage_cache' ) );
	}

	/**
	 * Register the internal post type.
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Cokama Tables', 'cokama-spreadsheet-tables' ),
					'singular_name' => __( 'Cokama Table', 'cokama-spreadsheet-tables' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Create the data table if needed.
	 *
	 * @return void
	 */
	public function install() {
		$stored = (int) get_option( 'cokama_st_table_version', 0 );
		if ( self::TABLE_VERSION === $stored && $this->table_exists() ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				data longtext NOT NULL,
				row_count int(11) unsigned NOT NULL DEFAULT 0,
				col_count int(11) unsigned NOT NULL DEFAULT 0,
				updated datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY post_id (post_id)
			) {$charset};"
		);

		// Only remember the version once the table is really there: a failed
		// CREATE must be retried on the next admin request, not skipped.
		if ( $this->table_exists() ) {
			update_option( 'cokama_st_table_version', self::TABLE_VERSION, false );
		}
	}

	/**
	 * Whether the data table exists.
	 *
	 * SHOW CREATE TABLE also reports temporary tables, which is what the
	 * WordPress test library creates.
	 *
	 * @return bool
	 */
	public function table_exists() {
		global $wpdb;

		$suppress = $wpdb->suppress_errors( true );
		$exists   = $wpdb->get_var( $wpdb->prepare( 'SHOW CREATE TABLE %i', self::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin table existence check.
		$wpdb->suppress_errors( $suppress );

		return is_string( $exists ) && '' !== $exists;
	}

	/**
	 * Save a table, creating the post when needed.
	 *
	 * @param int                 $post_id  Post id, 0 to create.
	 * @param string              $title    Title.
	 * @param TableData           $table    Table data.
	 * @param array<string,mixed> $settings Settings.
	 * @return int Post id, or 0 on failure.
	 */
	public function save( $post_id, $title, TableData $table, array $settings ) {
		$post_id = (int) $post_id;
		$postarr = array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => '' === trim( (string) $title ) ? __( 'Untitled table', 'cokama-spreadsheet-tables' ) : wp_strip_all_tags( (string) $title ),
			'post_status' => 'publish',
		);

		if ( $post_id > 0 ) {
			$postarr['ID'] = $post_id;
			$result        = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$result = wp_insert_post( wp_slash( $postarr ), true );
		}

		if ( is_wp_error( $result ) ) {
			return 0;
		}
		$post_id = (int) $result;

		update_post_meta( $post_id, self::META, Settings::sanitise( $settings ) );

		if ( ! $this->write_payload( $post_id, $table ) ) {
			return 0;
		}

		$this->flush_usage_cache();

		return $post_id;
	}

	/**
	 * Write the JSON payload for a table.
	 *
	 * @param int       $post_id Post id.
	 * @param TableData $table   Table.
	 * @return bool
	 */
	public function write_payload( $post_id, TableData $table ) {
		global $wpdb;

		$this->install();
		$json = wp_json_encode( $table->to_array() );
		if ( ! is_string( $json ) ) {
			return false;
		}

		$result = $wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table, not a core object.
			self::table_name(),
			array(
				'post_id'   => (int) $post_id,
				'data'      => $json,
				'row_count' => $table->row_count(),
				'col_count' => $table->column_count(),
				'updated'   => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%d', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Decode a stored payload.
	 *
	 * @param string $json JSON.
	 * @return TableData|null
	 */
	public function decode( $json ) {
		$data = json_decode( (string) $json, true, 64 );
		if ( ! is_array( $data ) ) {
			return null;
		}

		try {
			return TableData::from_array( $data );
		} catch ( \Exception $exception ) {
			return null;
		}
	}

	/**
	 * One table with its settings and payload.
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>|null
	 */
	public function get( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$stored = get_post_meta( $post_id, self::META, true );
		$stored = is_array( $stored ) ? $stored : array();
		$row    = $this->read_row( $post_id );

		$table = null;
		if ( null !== $row ) {
			$table = $this->decode( (string) $row->data );
		}

		return array(
			'id'       => $post_id,
			'title'    => (string) $post->post_title,
			'status'   => (string) $post->post_status,
			'table'    => $table,
			'settings' => Settings::sanitise( $stored ),
			'rows'     => null !== $row ? (int) $row->row_count : 0,
			'cols'     => null !== $row ? (int) $row->col_count : 0,
			'updated'  => null !== $row ? (string) $row->updated : '',
			'source'   => isset( $stored['source'] ) && is_array( $stored['source'] ) ? $stored['source'] : array(),
		);
	}

	/**
	 * Stored settings for a table.
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	public function settings( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::META, true );

		return Settings::sanitise( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Table data for a table.
	 *
	 * @param int $post_id Post id.
	 * @return TableData|null
	 */
	public function table_data( $post_id ) {
		$row = $this->read_row( (int) $post_id );

		return null === $row ? null : $this->decode( (string) $row->data );
	}

	/**
	 * One stored row.
	 *
	 * @param int $post_id Post id.
	 * @return object|null
	 */
	private function read_row( $post_id ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT post_id, data, row_count, col_count, updated FROM %i WHERE post_id = %d', self::table_name(), (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table, not a core object.

		return null === $row ? null : $row;
	}

	/**
	 * Counts for every table, keyed by post id.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function counts() {
		global $wpdb;

		$out = array();
		if ( ! $this->table_exists() ) {
			return $out;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, row_count, col_count, updated FROM %i', self::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table, not a core object.
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->post_id ] = array(
				'rows'    => (int) $row->row_count,
				'cols'    => (int) $row->col_count,
				'updated' => (string) $row->updated,
			);
		}

		return $out;
	}

	/**
	 * Visible tables for pickers and the list screen.
	 *
	 * @param array<string,mixed> $args Optional: status, search, limit, offset, orderby.
	 * @return array<int,\WP_Post>
	 */
	public function posts( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'status'  => array( 'publish', 'draft', 'pending', 'private' ),
				'search'  => '',
				'limit'   => 20,
				'offset'  => 0,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		$query = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => $args['status'],
				'posts_per_page' => (int) $args['limit'],
				'offset'         => (int) $args['offset'],
				's'              => (string) $args['search'],
				'orderby'        => (string) $args['orderby'],
				'order'          => (string) $args['order'],
				'no_found_rows'  => false,
			)
		);

		return $query->posts;
	}

	/**
	 * Total number of tables matching a search.
	 *
	 * @param string       $search Search words.
	 * @param array<mixed> $status Post statuses.
	 * @return int
	 */
	public function total( $search = '', $status = array( 'publish', 'draft', 'pending', 'private' ) ) {
		$query = new \WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => $status,
				's'              => (string) $search,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Trash a table.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function trash( $post_id ) {
		$result = wp_trash_post( (int) $post_id );

		return $result instanceof \WP_Post;
	}

	/**
	 * Permanently delete a table and its payload.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public function delete( $post_id ) {
		$this->delete_row( (int) $post_id );

		return (bool) wp_delete_post( (int) $post_id, true );
	}

	/**
	 * Delete the payload row.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public function delete_row( $post_id ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return;
		}

		$wpdb->delete( self::table_name(), array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table, not a core object.
		$this->flush_usage_cache();
	}

	/**
	 * Column settings for a table, matched against the stored table.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	public function columns_for( $post_id ) {
		$settings = $this->settings( $post_id );
		$table    = $this->table_data( $post_id );
		$columns  = isset( $settings['columns'] ) && is_array( $settings['columns'] ) ? $settings['columns'] : array();

		if ( null === $table ) {
			return $columns;
		}

		return Columns::match_table( $columns, $table );
	}

	/**
	 * Clear the cached "used on" map.
	 *
	 * @return void
	 */
	public function flush_usage_cache() {
		wp_cache_delete( 'cokama_st_usage', 'cokama_st' );
		delete_transient( 'cokama_st_usage_map' );
	}

	/**
	 * Full cleanup for uninstall.
	 *
	 * @return void
	 */
	public function uninstall() {
		global $wpdb;

		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( (array) $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}

		if ( $this->table_exists() ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall removes the plugin table by design.
		}

		delete_option( 'cokama_st_table_version' );
		delete_option( Config::OPTION );
	}
}
