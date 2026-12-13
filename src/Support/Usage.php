<?php
/**
 * Where each table is used.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Support;

/**
 * Finds the pages that show a table, by scanning post content and Elementor data.
 *
 * The scan is cached for ten minutes; saving or deleting any post clears it,
 * so the list screen is never more than one edit out of date.
 */
final class Usage {

	/**
	 * Transient key.
	 *
	 * @var string
	 */
	const CACHE = 'cokama_st_usage_map';

	/**
	 * Cache lifetime in seconds.
	 *
	 * @var int
	 */
	const TTL = 600;

	/**
	 * Build or read the map of table id to the posts that use it.
	 *
	 * @return array<int,array<int,array<string,string>>>
	 */
	public function map() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$map = $this->scan();
		set_transient( self::CACHE, $map, self::TTL );

		return $map;
	}

	/**
	 * Pages using one table.
	 *
	 * @param int $table_id Table id.
	 * @return array<int,array<string,string>>
	 */
	public function for_table( $table_id ) {
		$map = $this->map();

		return isset( $map[ (int) $table_id ] ) ? $map[ (int) $table_id ] : array();
	}

	/**
	 * Scan post content and Elementor data.
	 *
	 * @return array<int,array<int,array<string,string>>>
	 */
	private function scan() {
		global $wpdb;

		$map = array();

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- "Used on" scan of the live post table; results are cached in a transient above.
			$wpdb->prepare(
				"SELECT ID, post_title FROM %i WHERE post_status IN ('publish','private','draft','pending') AND post_type NOT IN ('revision','attachment','cokama_table') AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 500",
				$wpdb->posts,
				'%' . $wpdb->esc_like( '[cokama_table' ) . '%',
				'%' . $wpdb->esc_like( 'wp:cokama/table' ) . '%'
			)
		);
		foreach ( (array) $rows as $row ) {
			$content = (string) get_post_field( 'post_content', (int) $row->ID );
			$found   = $this->ids_in_content( $content );
			foreach ( $found as $id ) {
				$map[ $id ][] = array(
					'title' => (string) $row->post_title,
					'url'   => (string) get_edit_post_link( (int) $row->ID, 'raw' ),
				);
			}
		}

		$elementor = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Elementor stores page layout in post meta; results are cached in a transient above.
			$wpdb->prepare(
				'SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND meta_value LIKE %s LIMIT 500',
				$wpdb->postmeta,
				'_elementor_data',
				'%' . $wpdb->esc_like( 'cokama_st_table_id' ) . '%'
			)
		);
		foreach ( (array) $elementor as $row ) {
			$post_id = (int) $row->post_id;
			$title   = (string) get_the_title( $post_id );
			if ( '' === $title ) {
				continue;
			}
			if ( preg_match_all( '/"cokama_st_table_id":"?([0-9]+)"?/', (string) $row->meta_value, $matches ) ) {
				foreach ( array_unique( array_map( 'intval', $matches[1] ) ) as $id ) {
					if ( $id > 0 ) {
						$map[ $id ][] = array(
							'title' => $title,
							'url'   => (string) get_edit_post_link( $post_id, 'raw' ),
						);
					}
				}
			}
		}

		foreach ( $map as $id => $entries ) {
			$unique = array();
			foreach ( $entries as $entry ) {
				$unique[ $entry['url'] . '|' . $entry['title'] ] = $entry;
			}
			$map[ $id ] = array_values( $unique );
		}

		return $map;
	}

	/**
	 * Table ids referenced in one post's content.
	 *
	 * @param string $content Post content.
	 * @return array<int,int>
	 */
	private function ids_in_content( $content ) {
		$ids = array();

		if ( preg_match_all( '/\[cokama_table[^\]]*?id\s*=\s*["\']?([0-9]+)/i', (string) $content, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$ids[] = (int) $id;
			}
		}
		if ( preg_match_all( '/"tableId"\s*:\s*"?([0-9]+)/', (string) $content, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$ids[] = (int) $id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}
}
