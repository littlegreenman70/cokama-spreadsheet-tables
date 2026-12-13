<?php
/**
 * Settings sanitiser tests.
 *
 * @package Cokama\SpreadsheetTables\Tests\Unit
 */

namespace Cokama\SpreadsheetTables\Tests\Unit;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Cokama\SpreadsheetTables\Storage\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Defaults, clamps and rejections.
 */
final class SettingsTest extends TestCase {

	/**
	 * Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'get_option' )->justReturn( array() );
		Functions\when( 'sanitize_text_field' )->returnArg( 1 );
		Functions\when( 'esc_url_raw' )->returnArg( 1 );
		Functions\when( '__' )->returnArg( 1 );
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Unknown presets and phone modes fall back.
	 *
	 * @return void
	 */
	public function test_unknown_preset_and_phone_fall_back() {
		$settings = Settings::sanitise(
			array(
				'preset' => 'not-a-preset',
				'phone'  => 'not-a-mode',
			)
		);

		$this->assertSame( 'keep', $settings['preset'] );
		$this->assertSame( 'scroll', $settings['phone'] );
	}

	/**
	 * Rows per page is clamped between 5 and 500.
	 *
	 * @return void
	 */
	public function test_rows_per_page_is_clamped() {
		$low  = Settings::sanitise( array( 'rows_per_page' => 1 ) );
		$high = Settings::sanitise( array( 'rows_per_page' => 9999 ) );

		$this->assertSame( 25, $low['rows_per_page'] );
		$this->assertSame( 500, $high['rows_per_page'] );
	}

	/**
	 * Hex colours normalise, invalid ones use the theme accent.
	 *
	 * @return void
	 */
	public function test_accent_is_normalised() {
		$settings = Settings::sanitise( array( 'accent' => '#ABC' ) );
		$bad      = Settings::sanitise( array( 'accent' => 'red' ) );

		$this->assertSame( '#aabbcc', $settings['accent'] );
		$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $bad['accent'] );
	}

	/**
	 * Every shared theme is a valid preset, and keep still is.
	 *
	 * @return void
	 */
	public function test_every_shared_theme_is_a_preset() {
		$presets = \Cokama\SpreadsheetTables\Support\Config::presets();

		foreach ( array( 'keep', 'clean', 'minimal', 'striped', 'bold', 'dark', 'soft' ) as $id ) {
			$this->assertArrayHasKey( $id, $presets );
		}
	}

	/**
	 * The old presets migrate once: bordered keeps its borders and dark
	 * header becomes Bold. A saved Dark theme after the migration stays Dark.
	 *
	 * @return void
	 */
	public function test_legacy_presets_migrate() {
		$bordered = Settings::sanitise( array( 'preset' => 'bordered' ) );
		$dark     = Settings::sanitise( array( 'preset' => 'dark' ) );
		$current  = Settings::sanitise( array( 'preset' => 'dark', 'settings_version' => 2 ) );

		$this->assertSame( 'clean', $bordered['preset'] );
		$this->assertTrue( $bordered['borders'] );
		$this->assertSame( 'bold', $dark['preset'] );
		$this->assertSame( 'dark', $current['preset'] );
	}
}
