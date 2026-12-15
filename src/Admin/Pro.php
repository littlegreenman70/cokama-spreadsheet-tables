<?php
/**
 * The one "Get Pro" line, shown only on this plugin's own screens.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Admin;

use Cokama\SpreadsheetTables\Support\Config;

/**
 * A single dismissible text link. Dismissal is per user and permanent.
 */
final class Pro {

	/**
	 * User meta key.
	 *
	 * @var string
	 */
	const META = 'cokama_st_pro_dismissed';

	/**
	 * Pro URL.
	 *
	 * @var string
	 */
	const URL = 'https://cokama.com/plugins/cokama-spreadsheet-tables/?utm_source=wp-plugin&utm_medium=link&utm_campaign=st-free';

	/**
	 * Print the line unless this user dismissed it.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Config::capability() ) ) {
			return;
		}
		if ( 1 === (int) get_user_meta( get_current_user_id(), self::META, true ) ) {
			return;
		}

		echo '<p class="cokama-st-pro">';
		echo '<a href="' . esc_url( self::URL ) . '" rel="noopener noreferrer" target="_blank">';
		echo esc_html__( 'Want editing, exports, filters and live data? Cokama All Access: every Cokama Pro plugin, $10/year + VAT, 30-day money-back →', 'cokama-spreadsheet-tables' );
		echo '</a> ';
		echo '<button type="button" class="button-link cokama-st-pro__dismiss">' . esc_html__( 'Dismiss', 'cokama-spreadsheet-tables' ) . '</button>';
		echo '</p>';
	}
}
