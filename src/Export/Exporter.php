<?php
/**
 * Plain-text and spreadsheet export for a table.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Export;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Mapping\CsvSafe;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Vendor\PhpOffice\PhpSpreadsheet\Cell\DataType;
use Cokama\SpreadsheetTables\Vendor\PhpOffice\PhpSpreadsheet\Spreadsheet;
use Cokama\SpreadsheetTables\Vendor\PhpOffice\PhpSpreadsheet\Writer\Xlsx;

defined( 'ABSPATH' ) || exit;

/**
 * Builds CSV and XLSX files from a stored table.
 *
 * Used by the public `Api` class so add-ons can export the same rows the
 * renderer shows, without bundling a second copy of PhpSpreadsheet.
 */
final class Exporter {

	/**
	 * Visible columns in display order.
	 *
	 * @param TableData           $table    Table.
	 * @param array<string,mixed> $settings Table settings.
	 * @return array<int,array<string,mixed>>
	 */
	public static function columns( TableData $table, array $settings ) {
		$saved   = isset( $settings['columns'] ) && is_array( $settings['columns'] ) ? $settings['columns'] : array();
		$columns = array();

		foreach ( $saved as $column ) {
			if ( ! is_array( $column ) || ! isset( $column['key'] ) ) {
				continue;
			}
			if ( ! empty( $column['hidden'] ) ) {
				continue;
			}
			$position = $table->column_index( (string) $column['key'] );
			if ( null === $position ) {
				continue;
			}
			$columns[] = array(
				'key'      => (string) $column['key'],
				'label'    => isset( $column['label'] ) ? (string) $column['label'] : (string) $column['key'],
				'position' => (int) $position,
			);
		}

		if ( empty( $columns ) ) {
			foreach ( $table->columns() as $index => $column ) {
				$columns[] = array(
					'key'      => (string) $column['key'],
					'label'    => (string) $column['label'],
					'position' => (int) $index,
				);
			}
		}

		return $columns;
	}

	/**
	 * Data rows as plain text, in display order.
	 *
	 * @param TableData           $table    Table.
	 * @param array<string,mixed> $settings Table settings.
	 * @param array<int,int>      $only     Data row positions to include, or empty for all.
	 * @return array<int,array<int,string>>
	 */
	public static function rows( TableData $table, array $settings, array $only = array() ) {
		$columns = self::columns( $table, $settings );
		$header  = min( max( 0, (int) ( isset( $settings['header_rows'] ) ? $settings['header_rows'] : 0 ) ), $table->row_count() );
		$rows    = array_slice( $table->rows(), $header );
		$keep    = array();
		foreach ( $only as $index ) {
			$keep[ (int) $index ] = true;
		}

		$out = array();
		foreach ( $rows as $index => $row ) {
			if ( ! empty( $keep ) && ! isset( $keep[ $index ] ) ) {
				continue;
			}
			$line = array();
			foreach ( $columns as $column ) {
				$cell   = isset( $row[ $column['position'] ] ) ? $row[ $column['position'] ] : array();
				$line[] = self::text( $cell );
			}
			$out[] = $line;
		}

		return $out;
	}

	/**
	 * CSV bytes with the formula-injection guard applied.
	 *
	 * @param TableData           $table    Table.
	 * @param array<string,mixed> $settings Table settings.
	 * @param array<int,int>      $only     Data row positions, or empty for all.
	 * @return string
	 */
	public static function csv( TableData $table, array $settings, array $only = array() ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://temp is an in-memory stream, not the filesystem.
		$handle = fopen( 'php://temp', 'r+' );
		if ( false === $handle ) {
			return '';
		}

		$headings = array();
		foreach ( self::columns( $table, $settings ) as $column ) {
			$headings[] = $column['label'];
		}
		fputcsv( $handle, CsvSafe::row( $headings ), ',', '"', '\\' );

		foreach ( self::rows( $table, $settings, $only ) as $row ) {
			fputcsv( $handle, CsvSafe::row( $row ), ',', '"', '\\' );
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://temp is an in-memory stream, not the filesystem.
		fclose( $handle );

		return $csv;
	}

	/**
	 * XLSX bytes.
	 *
	 * @param TableData           $table    Table.
	 * @param array<string,mixed> $settings Table settings.
	 * @param array<int,int>      $only     Data row positions, or empty for all.
	 * @return string
	 */
	public static function xlsx( TableData $table, array $settings, array $only = array() ) {
		$book  = new Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setTitle( __( 'Table', 'cokama-spreadsheet-tables' ) );

		$row = 1;
		$col = 1;
		foreach ( self::columns( $table, $settings ) as $column ) {
			$sheet->setCellValueExplicitByColumnAndRow( $col, $row, $column['label'], DataType::TYPE_STRING );
			++$col;
		}

		$header = min( max( 0, (int) ( isset( $settings['header_rows'] ) ? $settings['header_rows'] : 0 ) ), $table->row_count() );
		$rows   = array_slice( $table->rows(), $header );
		$keep   = array();
		foreach ( $only as $index ) {
			$keep[ (int) $index ] = true;
		}

		foreach ( $rows as $index => $data ) {
			if ( ! empty( $keep ) && ! isset( $keep[ $index ] ) ) {
				continue;
			}
			++$row;
			$col = 1;
			foreach ( self::columns( $table, $settings ) as $column ) {
				$cell = isset( $data[ $column['position'] ] ) ? $data[ $column['position'] ] : array();
				self::write_cell( $sheet, $col, $row, $cell );
				++$col;
			}
		}

		ob_start();
		( new Xlsx( $book ) )->save( 'php://output' );
		$bytes = (string) ob_get_clean();

		return $bytes;
	}

	/**
	 * Write one cell, keeping plain numbers numeric and formatted text as text.
	 *
	 * @param \Cokama\SpreadsheetTables\Vendor\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet Sheet.
	 * @param int                                                                           $col   Column.
	 * @param int                                                                           $row   Row.
	 * @param array<string,mixed>                                                           $cell  Cell.
	 * @return void
	 */
	private static function write_cell( $sheet, $col, $row, array $cell ) {
		$raw       = isset( $cell['v'] ) ? $cell['v'] : '';
		$formatted = self::text( $cell );
		$numeric   = ( is_int( $raw ) || is_float( $raw ) )
			&& (string) $raw === $formatted;

		if ( $numeric ) {
			$sheet->setCellValueExplicitByColumnAndRow( $col, $row, $raw, DataType::TYPE_NUMERIC );
			return;
		}

		$sheet->setCellValueExplicitByColumnAndRow( $col, $row, $formatted, DataType::TYPE_STRING );
	}

	/**
	 * Plain text for one cell.
	 *
	 * @param array<string,mixed> $cell Cell.
	 * @return string
	 */
	private static function text( array $cell ) {
		if ( isset( $cell['f'] ) && is_scalar( $cell['f'] ) && '' !== (string) $cell['f'] ) {
			return (string) $cell['f'];
		}

		if ( isset( $cell['v'] ) && is_scalar( $cell['v'] ) ) {
			return (string) $cell['v'];
		}

		return '';
	}
}
