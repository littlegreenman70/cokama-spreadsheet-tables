<?php
/**
 * Table settings.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Storage;

use Cokama\SpreadsheetTables\Support\Columns;
use Cokama\SpreadsheetTables\Support\Config;

/**
 * Sanitises the per-table presentation settings.
 */
final class Settings {

	/**
	 * Clean a settings array, filling in defaults.
	 *
	 * @param array<mixed> $settings Raw settings.
	 * @return array<string,mixed>
	 */
	public static function sanitise( array $settings ) {
		$defaults = Config::table_defaults();
		$settings = array_merge( $defaults, $settings );

		$preset = (string) $settings['preset'];
		if ( ! Config::is_preset( $preset ) ) {
			$preset = 'keep';
		}

		$phone = (string) $settings['phone'];
		if ( ! array_key_exists( $phone, Config::phone_modes() ) ) {
			$phone = 'scroll';
		}

		$accent = Config::hex( (string) $settings['accent'] );
		if ( '' === $accent ) {
			$accent = Config::theme_accent();
		}

		$rows_per_page = (int) $settings['rows_per_page'];
		$rows_per_page = $rows_per_page < 5 ? (int) $defaults['rows_per_page'] : min( 500, $rows_per_page );

		$header_rows = max( 0, min( 5, (int) $settings['header_rows'] ) );

		$phone_hide = array();
		if ( is_array( $settings['phone_hide'] ) ) {
			foreach ( $settings['phone_hide'] as $key ) {
				$key = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $key ) );
				if ( '' !== $key ) {
					$phone_hide[] = $key;
				}
			}
		}

		$source = isset( $settings['source'] ) && is_array( $settings['source'] ) ? $settings['source'] : array();
		$source = array(
			'type'  => isset( $source['type'] ) && 'url' === $source['type'] ? 'url' : 'file',
			'name'  => isset( $source['name'] ) ? sanitize_text_field( (string) $source['name'] ) : '',
			'url'   => isset( $source['url'] ) ? esc_url_raw( (string) $source['url'] ) : '',
			'sheet' => isset( $source['sheet'] ) ? sanitize_text_field( (string) $source['sheet'] ) : '',
			'range' => isset( $source['range'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9:]/', '', (string) $source['range'] ) ) : '',
		);

		return array(
			'preset'        => $preset,
			'accent'        => $accent,
			'phone'         => $phone,
			'phone_hide'    => array_values( array_unique( $phone_hide ) ),
			'sticky_header' => ! empty( $settings['sticky_header'] ),
			'sticky_first'  => ! empty( $settings['sticky_first'] ),
			'search'        => ! empty( $settings['search'] ),
			'sort'          => ! empty( $settings['sort'] ),
			'paging'        => ! empty( $settings['paging'] ),
			'rows_per_page' => $rows_per_page,
			'show_updated'  => ! empty( $settings['show_updated'] ),
			'header_rows'   => $header_rows,
			'columns'       => Columns::normalise( isset( $settings['columns'] ) ? $settings['columns'] : array() ),
			'caption'       => isset( $settings['caption'] ) ? sanitize_text_field( (string) $settings['caption'] ) : '',
			'source'        => $source,
		);
	}
}
