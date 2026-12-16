<?php
/**
 * Public PHP API for add-ons.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables;

use Cokama\SpreadsheetTables\Export\Exporter;
use Cokama\SpreadsheetTables\Frontend\Renderer;
use Cokama\SpreadsheetTables\Import\Importer;
use Cokama\SpreadsheetTables\Storage\Settings;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Support\Config;

defined( 'ABSPATH' ) || exit;

/**
 * The supported surface a Pro add-on may use.
 *
 * Everything here is stable for the 1.x line. Add-ons should not reach into
 * other classes: if a method is missing, it belongs here.
 */
final class Api {

	/**
	 * Post type that stores a table.
	 */
	const POST_TYPE = Tables::POST_TYPE;

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'COKAMA_ST_VERSION' ) ? (string) COKAMA_ST_VERSION : '';
	}

	/**
	 * Capability needed to manage tables.
	 *
	 * @return string
	 */
	public static function capability() {
		return Config::capability();
	}

	/**
	 * Whether the current user may manage tables.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::capability() );
	}

	/**
	 * Importer for reading files and URLs.
	 *
	 * @return Importer
	 */
	public static function importer() {
		return new Importer();
	}

	/**
	 * Read one stored table.
	 *
	 * @param int $id Table id.
	 * @return array<string,mixed>|null
	 */
	public static function table( $id ) {
		$tables = new Tables();
		$record = $tables->get( (int) $id );
		if ( null === $record ) {
			return null;
		}

		return array(
			'id'       => (int) $id,
			'title'    => (string) $record['title'],
			'status'   => (string) $record['status'],
			'updated'  => (string) $record['updated'],
			'table'    => $record['table'],
			'settings' => (array) $record['settings'],
		);
	}

	/**
	 * Stored settings for one table.
	 *
	 * @param int $id Table id.
	 * @return array<string,mixed>
	 */
	public static function settings( $id ) {
		$record = self::table( $id );

		return null === $record ? Config::table_defaults() : $record['settings'];
	}

	/**
	 * Clean table settings through the same rules the admin screens use.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed>
	 */
	public static function sanitise_settings( array $settings ) {
		return Settings::sanitise( $settings );
	}

	/**
	 * Create or update a table.
	 *
	 * @param int                 $id       Post id, 0 to create.
	 * @param string              $title    Title.
	 * @param object              $table    TableData.
	 * @param array<string,mixed> $settings Settings.
	 * @return int
	 */
	public static function save( $id, $title, $table, array $settings ) {
		$tables = new Tables();

		return (int) $tables->save( (int) $id, (string) $title, $table, $settings );
	}

	/**
	 * Force delete a table and its stored rows.
	 *
	 * @param int $id Table id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$tables = new Tables();

		return (bool) $tables->delete( (int) $id );
	}

	/**
	 * Tables for a list screen.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 * @return array<int,object>
	 */
	public static function posts( array $args = array() ) {
		$tables = new Tables();

		return (array) $tables->posts( $args );
	}

	/**
	 * Build a table from a stored payload array.
	 *
	 * @param array<string,mixed> $data   Payload.
	 * @param array<string,mixed> $limits Optional caps: max_cells, max_columns, max_styles.
	 * @return object
	 */
	public static function from_array( array $data, array $limits = array() ) {
		$class = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Model\\TableData';

		return $class::from_array( $data, $limits );
	}

	/**
	 * An empty table of a given size.
	 *
	 * @param int $rows    Rows, including the header row.
	 * @param int $columns Columns.
	 * @return object
	 */
	public static function blank( $rows, $columns ) {
		$rows    = max( 1, min( 5000, (int) $rows ) );
		$columns = max( 1, min( 50, (int) $columns ) );

		$data = array(
			'columns'     => array(),
			'header_rows' => 1,
			'rows'        => array(),
		);

		for ( $col = 0; $col < $columns; $col++ ) {
			$data['columns'][] = array(
				'key'   => 'col_' . ( $col + 1 ),
				'label' => sprintf( /* translators: %d: column number. */ __( 'Column %1$d', 'cokama-spreadsheet-tables' ), $col + 1 ),
			);
		}

		for ( $row = 0; $row < $rows; $row++ ) {
			$cells = array();
			for ( $col = 0; $col < $columns; $col++ ) {
				$cells[] = array(
					'v' => 0 === $row ? sprintf( /* translators: %d: column number. */ __( 'Column %1$d', 'cokama-spreadsheet-tables' ), $col + 1 ) : '',
					'f' => 0 === $row ? sprintf( /* translators: %d: column number. */ __( 'Column %1$d', 'cokama-spreadsheet-tables' ), $col + 1 ) : '',
				);
			}
			$data['rows'][] = $cells;
		}

		return self::from_array( $data );
	}

	/**
	 * Render a table exactly as the shortcode does.
	 *
	 * @param int                 $id        Table id.
	 * @param array<string,mixed> $overrides Settings to use for this render only.
	 * @return string
	 */
	public static function render( $id, array $overrides = array() ) {
		$tables   = new Tables();
		$renderer = new Renderer( $tables );

		return (string) $renderer->render( (int) $id, $overrides );
	}

	/**
	 * Column settings for a table, with types guessed.
	 *
	 * @param object $table TableData.
	 * @return array<int,array<string,mixed>>
	 */
	public static function columns( $table ) {
		return self::importer()->column_settings( $table );
	}

	/**
	 * CSV export of a table.
	 *
	 * @param object              $table    TableData.
	 * @param array<string,mixed> $settings Settings.
	 * @param array<int,int>      $only     Data row positions, or empty for all.
	 * @return string
	 */
	public static function csv( $table, array $settings, array $only = array() ) {
		return Exporter::csv( $table, $settings, $only );
	}

	/**
	 * XLSX export of a table.
	 *
	 * @param object              $table    TableData.
	 * @param array<string,mixed> $settings Settings.
	 * @param array<int,int>      $only     Data row positions, or empty for all.
	 * @return string
	 */
	public static function xlsx( $table, array $settings, array $only = array() ) {
		return Exporter::xlsx( $table, $settings, $only );
	}

	/**
	 * Visible columns for export, in display order.
	 *
	 * @param object              $table    TableData.
	 * @param array<string,mixed> $settings Settings.
	 * @return array<int,array<string,mixed>>
	 */
	public static function export_columns( $table, array $settings ) {
		return Exporter::columns( $table, $settings );
	}

	/**
	 * Data rows as plain text, in display order.
	 *
	 * @param object              $table    TableData.
	 * @param array<string,mixed> $settings Settings.
	 * @param array<int,int>      $only     Data row positions, or empty for all.
	 * @return array<int,array<int,string>>
	 */
	public static function export_rows( $table, array $settings, array $only = array() ) {
		return Exporter::rows( $table, $settings, $only );
	}

	/**
	 * The engine's cron health report, for add-ons that fetch on a schedule.
	 *
	 * @param string $prefix Option prefix the add-on records its heartbeat under.
	 * @return array<string,mixed>
	 */
	public static function cron_health( $prefix = 'cokama_import' ) {
		$store  = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Storage\\Store';
		$health = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Schedule\\CronHealth';
		$store  = new $store( sanitize_key( (string) $prefix ) );
		$health = new $health( $store );

		return $health->report();
	}

	/**
	 * Record that a scheduled job ran, so cron health can see it.
	 *
	 * @param string $prefix Option prefix the add-on records its heartbeat under.
	 * @return void
	 */
	public static function cron_beat( $prefix = 'cokama_import' ) {
		$store  = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Storage\\Store';
		$health = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Schedule\\CronHealth';
		$store  = new $store( sanitize_key( (string) $prefix ) );
		$health = new $health( $store );
		$health->beat();
	}

	/**
	 * Apply the engine's row filter to a table.
	 *
	 * @param object              $table  TableData.
	 * @param array<string,mixed> $config Filter configuration.
	 * @return object Filtered TableData.
	 */
	public static function apply_row_filter( $table, array $config ) {
		$class = 'Cokama\\SpreadsheetTables\\Vendor\\Cokama\\Import\\Mapping\\RowFilter';

		return ( new $class( $config ) )->apply( $table );
	}
}
