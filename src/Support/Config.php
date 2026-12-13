<?php
/**
 * Plugin options and shared defaults.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Support;

/**
 * One option row holds every plugin setting.
 */
final class Config {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION = 'cokama_st_settings';

	/**
	 * Style presets, label and accent dot colour.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function presets() {
		$presets = array(
			'keep'     => array(
				'label' => __( 'Keep my spreadsheet\'s look', 'cokama-spreadsheet-tables' ),
				'dot'   => '#f0f6fc',
			),
			'clean'    => array(
				'label' => __( 'Clean', 'cokama-spreadsheet-tables' ),
				'dot'   => '#ffffff',
			),
			'striped'  => array(
				'label' => __( 'Striped', 'cokama-spreadsheet-tables' ),
				'dot'   => '#eef2f7',
			),
			'bordered' => array(
				'label' => __( 'Bordered', 'cokama-spreadsheet-tables' ),
				'dot'   => '#d0d7de',
			),
			'dark'     => array(
				'label' => __( 'Dark header', 'cokama-spreadsheet-tables' ),
				'dot'   => '#1d2327',
			),
			'minimal'  => array(
				'label' => __( 'Minimal', 'cokama-spreadsheet-tables' ),
				'dot'   => '#f6f7f7',
			),
		);

		/**
		 * Filter the style presets offered in the wizard and the block.
		 *
		 * @param array<string,array<string,string>> $presets Presets keyed by id.
		 */
		return apply_filters( 'cokama_st_style_presets', $presets );
	}

	/**
	 * Whether a preset id exists.
	 *
	 * @param string $preset Preset id.
	 * @return bool
	 */
	public static function is_preset( $preset ) {
		return array_key_exists( (string) $preset, self::presets() );
	}

	/**
	 * Phone display modes.
	 *
	 * @return array<string,string>
	 */
	public static function phone_modes() {
		return array(
			'scroll' => __( 'Scroll sideways', 'cokama-spreadsheet-tables' ),
			'cards'  => __( 'Show as cards', 'cokama-spreadsheet-tables' ),
			'hide'   => __( 'Hide chosen columns', 'cokama-spreadsheet-tables' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'default_preset'      => 'keep',
			'rows_per_page'       => 25,
			'keep_files'          => false,
			'remove_on_uninstall' => false,
		);
	}

	/**
	 * Every saved setting merged over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Fallback when missing.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Save settings.
	 *
	 * @param array<string,mixed> $values Values to merge in.
	 * @return void
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	/**
	 * Capability needed to manage tables.
	 *
	 * @return string
	 */
	public static function capability() {
		$capability = (string) apply_filters( 'cokama_st_capability', 'edit_pages' );

		return '' === $capability ? 'manage_options' : $capability;
	}

	/**
	 * Accent colour to start from: the theme's primary palette colour, else blue.
	 *
	 * @return string Hex colour.
	 */
	public static function theme_accent() {
		$fallback = '#2271b1';
		$palette  = array();
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			$palette  = is_array( $settings ) ? $settings : array();
		}

		$preferred = array( 'primary', 'accent', 'link', 'contrast', 'foreground', 'text' );
		foreach ( $preferred as $want ) {
			foreach ( $palette as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['color'] ) || empty( $entry['slug'] ) ) {
					continue;
				}
				if ( false !== strpos( (string) $entry['slug'], $want ) ) {
					$hex = self::hex( (string) $entry['color'] );
					if ( '' !== $hex ) {
						return $hex;
					}
				}
			}
		}

		foreach ( $palette as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['color'] ) ) {
				$hex = self::hex( (string) $entry['color'] );
				if ( '' !== $hex ) {
					return $hex;
				}
			}
		}

		return $fallback;
	}

	/**
	 * Normalise a colour to #rrggbb, or an empty string.
	 *
	 * @param string $colour Colour.
	 * @return string
	 */
	public static function hex( $colour ) {
		$colour = strtolower( trim( (string) $colour ) );
		if ( preg_match( '/^#([0-9a-f]{3})$/', $colour, $matches ) ) {
			return '#' . $matches[1][0] . $matches[1][0] . $matches[1][1] . $matches[1][1] . $matches[1][2] . $matches[1][2];
		}
		if ( preg_match( '/^#([0-9a-f]{6})$/', $colour, $matches ) ) {
			return '#' . $matches[1];
		}

		return '';
	}

	/**
	 * Default settings for a new table.
	 *
	 * @return array<string,mixed>
	 */
	public static function table_defaults() {
		return array(
			'preset'        => (string) self::get( 'default_preset', 'keep' ),
			'accent'        => '',
			'phone'         => 'scroll',
			'phone_hide'    => array(),
			'sticky_header' => true,
			'sticky_first'  => false,
			'search'        => true,
			'sort'          => true,
			'paging'        => true,
			'rows_per_page' => max( 5, (int) self::get( 'rows_per_page', 25 ) ),
			'show_updated'  => true,
			'header_rows'   => 1,
			'columns'       => array(),
			'caption'       => '',
			'source'        => array(
				'type'  => 'file',
				'name'  => '',
				'url'   => '',
				'sheet' => '',
				'range' => '',
			),
		);
	}
}
