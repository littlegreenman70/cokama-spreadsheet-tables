<?php
/**
 * Scoped stylesheet tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Integration
 */

namespace Cokama\SpreadsheetTables\Tests\Integration;

use Cokama\SpreadsheetTables\Frontend\Css;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use WP_UnitTestCase;

/**
 * Sheet styles become scoped rules, never inline styles.
 */
final class CssTest extends WP_UnitTestCase {

	/**
	 * Sheet styles are scoped to the wrapper id.
	 *
	 * @return void
	 */
	public function test_sheet_styles_are_scoped() {
		$table = new TableData(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( array( 'v' => 'x', 's' => 's1' ) ) ),
				'styles'  => array(
					's1' => array(
						'background' => '#ffeeaa',
						'font'       => array(
							'bold'   => true,
							'colour' => '#112233',
						),
					),
				),
			)
		);

		$css = Css::build( 'cokama-table-9', array( 'preset' => 'keep' ), $table );

		$this->assertStringContainsString( '#cokama-table-9 .cokama-st-s1{', $css );
		$this->assertStringContainsString( 'background-color:#ffeeaa', $css );
		$this->assertStringContainsString( 'font-weight:700', $css );
		$this->assertStringNotContainsString( 'style="', $css );
	}

	/**
	 * A preset other than keep ignores sheet styles.
	 *
	 * @return void
	 */
	public function test_preset_skips_sheet_styles() {
		$table = new TableData(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( array( 'v' => 'x', 's' => 's1' ) ) ),
				'styles'  => array( 's1' => array( 'fill' => '#ffeeaa' ) ),
			)
		);

		$css = Css::build( 'cokama-table-9', array( 'preset' => 'striped', 'accent' => '#112233' ), $table );

		$this->assertStringNotContainsString( '.cokama-st-s1{', $css );
	}

	/**
	 * Every shared theme emits its tokens, and every theme is readable with
	 * the default accent.
	 *
	 * @return void
	 */
	public function test_every_theme_renders_with_readable_defaults() {
		$table = new TableData(
			array(
				'columns' => array( array( 'key' => 'a', 'label' => 'A' ) ),
				'rows'    => array( array( array( 'v' => 'x' ) ) ),
			)
		);

		foreach ( array( 'clean', 'minimal', 'striped', 'bold', 'dark', 'soft' ) as $theme ) {
			$css = Css::build( 'cokama-table-9', array( 'preset' => $theme, 'accent' => '#2271b1' ), $table );
			$this->assertStringContainsString( '#cokama-table-9{', $css, $theme );
			$this->assertStringContainsString( '--cst-line:', $css, $theme );
			$this->assertSame( '', \Cokama\SpreadsheetTables\Vendor\Cokama\Import\Theme\Theme::warning( $theme, '#2271b1' ), $theme );
		}
	}

	/**
	 * Every piece of text in the themed block passes AA, including controls,
	 * badges, buttons and the footer, with the default accent and a pale one.
	 *
	 * @return void
	 */
	public function test_every_text_pair_passes_aa_with_default_and_pale_accent() {
		$theme = \Cokama\SpreadsheetTables\Vendor\Cokama\Import\Theme\Theme::class;
		foreach ( array( 'clean', 'minimal', 'striped', 'bold', 'dark', 'soft' ) as $id ) {
			foreach ( array( '#2271b1', '#ffe066' ) as $accent ) {
				$tokens = $theme::tokens( $id, $accent );
				$page   = 'transparent' === $tokens['bg'] ? '#ffffff' : $tokens['bg'];
				$surface = 'transparent' === $tokens['surface'] ? $page : $tokens['surface'];
				$heading = isset( $tokens['heading'] ) ? $tokens['heading'] : '#1d2327';
				$pairs  = array(
					'title'      => array( $heading, $surface ),
					'caption'    => array( $heading, $surface ),
					'body'       => array( $tokens['text'], $surface ),
					'footer'     => array( $tokens['muted'], $surface ),
					'control'    => array( $tokens['text'], $surface ),
					'badge'      => array( $tokens['badge-text'], 'transparent' === $tokens['badge-bg'] ? $surface : $tokens['badge-bg'] ),
					'button'     => array( $tokens['accent-ink'], 'transparent' === $tokens['button-bg'] ? $surface : $tokens['button-bg'] ),
					'button on'  => array( $tokens['accent-text'], $tokens['accent'] ),
					'header'     => array( $tokens['header-text'], 'transparent' === $tokens['header-bg'] ? $page : $tokens['header-bg'] ),
				);
				foreach ( $pairs as $label => $pair ) {
					$ratio = $theme::contrast( $pair[0], $pair[1] );
					$this->assertGreaterThanOrEqual(
						$theme::AA,
						$ratio,
						$id . ' ' . $accent . ' ' . $label . ' ' . $pair[0] . ' on ' . $pair[1] . ' = ' . round( $ratio, 2 )
					);
				}
			}
		}
	}
}
