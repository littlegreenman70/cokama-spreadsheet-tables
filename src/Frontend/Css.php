<?php
/**
 * Scoped CSS for one table.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Frontend;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Theme\Theme;

/**
 * Turns the engine's style dictionary into one small stylesheet per table.
 *
 * Rules are scoped to the table's own id, so two tables never fight, and no
 * cell carries an inline style attribute.
 */
final class Css {

	/**
	 * Spreadsheet border styles to CSS.
	 *
	 * @var array<string,string>
	 */
	const BORDERS = array(
		'hair'             => '1px solid',
		'thin'             => '1px solid',
		'medium'           => '2px solid',
		'thick'            => '3px solid',
		'double'           => '3px double',
		'dashed'           => '1px dashed',
		'mediumDashed'     => '2px dashed',
		'dotted'           => '1px dotted',
		'dashDot'          => '1px dashed',
		'mediumDashDot'    => '2px dashed',
		'dashDotDot'       => '1px dashed',
		'mediumDashDotDot' => '2px dashed',
		'slantDashDot'     => '1px dashed',
	);

	/**
	 * Build the stylesheet for one table.
	 *
	 * @param string              $wrapper Wrapper element id.
	 * @param array<string,mixed> $settings Table settings.
	 * @param TableData           $table    Table.
	 * @return string
	 */
	public static function build( $wrapper, array $settings, TableData $table ) {
		$wrapper = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $wrapper );
		if ( '' === $wrapper ) {
			return '';
		}

		$accent = isset( $settings['accent'] ) ? self::colour( (string) $settings['accent'] ) : '';
		if ( '' === $accent ) {
			$accent = '#2271b1';
		}

		$rules = array();

		$preset = isset( $settings['preset'] ) ? (string) $settings['preset'] : 'keep';
		$root   = '--cst-accent:' . $accent . ';';
		if ( 'keep' !== $preset && '' !== $preset ) {
			// The shared theme tokens, mapped onto this table's own variables.
			$root .= Theme::css( $preset, $accent, '--cst' );
		}
		$rules[] = '#' . $wrapper . '{' . $root . '}';

		if ( 'keep' === $preset ) {
			foreach ( $table->styles() as $id => $style ) {
				$id = (string) $id;
				if ( ! preg_match( '/^s[0-9]+$/', $id ) || ! is_array( $style ) ) {
					continue;
				}
				$declarations = self::declarations( $style );
				if ( '' !== $declarations ) {
					$rules[] = '#' . $wrapper . ' .cokama-st-' . $id . '{' . $declarations . '}';
				}
			}
		}

		$columns = isset( $settings['columns'] ) && is_array( $settings['columns'] ) ? $settings['columns'] : array();
		foreach ( $columns as $index => $column ) {
			$width = isset( $column['width'] ) ? (int) $column['width'] : 0;
			if ( $width > 0 ) {
				$rules[] = '#' . $wrapper . ' col.cokama-st-col-' . ( (int) $index + 1 ) . '{width:' . min( 800, $width ) . 'px;}';
			}
		}

		return implode( '', $rules );
	}

	/**
	 * Declarations for one style dictionary entry.
	 *
	 * @param array<mixed> $style Style.
	 * @return string
	 */
	public static function declarations( array $style ) {
		$out = array();

		if ( isset( $style['font'] ) && is_array( $style['font'] ) ) {
			$font = $style['font'];
			if ( ! empty( $font['family'] ) ) {
				$family = preg_replace( '/[^A-Za-z0-9 ,-]/', '', (string) $font['family'] );
				if ( '' !== $family ) {
					$out[] = 'font-family:"' . $family . '",sans-serif';
				}
			}
			if ( ! empty( $font['size'] ) ) {
				$size = (float) $font['size'];
				if ( $size >= 6 && $size <= 96 ) {
					$out[] = 'font-size:' . round( $size, 1 ) . 'px';
				}
			}
			if ( ! empty( $font['bold'] ) ) {
				$out[] = 'font-weight:700';
			}
			if ( ! empty( $font['italic'] ) ) {
				$out[] = 'font-style:italic';
			}
			if ( ! empty( $font['underline'] ) ) {
				$out[] = 'text-decoration:underline';
			}
			if ( ! empty( $font['strike'] ) ) {
				$out[] = 'text-decoration:line-through';
			}
			if ( ! empty( $font['colour'] ) ) {
				$colour = self::colour( (string) $font['colour'] );
				if ( '' !== $colour ) {
					$out[] = 'color:' . $colour;
				}
			}
		}

		if ( ! empty( $style['background'] ) ) {
			$background = self::colour( (string) $style['background'] );
			if ( '' !== $background ) {
				$out[] = 'background-color:' . $background;
			}
		}

		if ( isset( $style['align'] ) && is_array( $style['align'] ) ) {
			$align = $style['align'];
			if ( ! empty( $align['horizontal'] ) ) {
				$horizontal = strtolower( (string) $align['horizontal'] );
				if ( in_array( $horizontal, array( 'left', 'center', 'right', 'justify' ), true ) ) {
					$out[] = 'text-align:' . $horizontal;
				}
			}
			if ( ! empty( $align['vertical'] ) ) {
				$vertical = strtolower( (string) $align['vertical'] );
				if ( in_array( $vertical, array( 'top', 'middle', 'bottom' ), true ) ) {
					$out[] = 'vertical-align:' . $vertical;
				}
			}
			if ( ! empty( $align['wrap'] ) ) {
				$out[] = 'white-space:normal';
			}
			if ( ! empty( $align['indent'] ) ) {
				$out[] = 'padding-left:' . ( 6 + ( 12 * (int) $align['indent'] ) ) . 'px';
			}
		}

		if ( isset( $style['borders'] ) && is_array( $style['borders'] ) ) {
			foreach ( $style['borders'] as $side => $border ) {
				if ( ! in_array( (string) $side, array( 'top', 'right', 'bottom', 'left' ), true ) || ! is_array( $border ) ) {
					continue;
				}
				$border_style = isset( $border['style'] ) ? (string) $border['style'] : 'thin';
				$css_style    = isset( self::BORDERS[ $border_style ] ) ? self::BORDERS[ $border_style ] : '1px solid';
				$colour       = isset( $border['colour'] ) ? self::colour( (string) $border['colour'] ) : '';
				if ( '' === $colour ) {
					$colour = '#c3c4c7';
				}
				$out[] = 'border-' . $side . ':' . $css_style . ' ' . $colour;
			}
		}

		return implode( ';', $out );
	}

	/**
	 * A safe #rrggbb colour.
	 *
	 * @param string $colour Colour.
	 * @return string Empty when not a hex colour.
	 */
	public static function colour( $colour ) {
		$colour = strtolower( trim( (string) $colour ) );
		if ( preg_match( '/^#[0-9a-f]{6}$/', $colour ) ) {
			return $colour;
		}
		if ( preg_match( '/^#([0-9a-f]{3})$/', $colour, $matches ) ) {
			return '#' . $matches[1][0] . $matches[1][0] . $matches[1][1] . $matches[1][1] . $matches[1][2] . $matches[1][2];
		}

		return '';
	}
}
