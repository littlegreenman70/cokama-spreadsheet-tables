<?php
/**
 * Column settings kept per table.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Support;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Mapping\ColumnTypes;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;

/**
 * Column settings are a list of arrays: key, label, type, hidden, width.
 *
 * They live beside the table data so re-imports can keep them: the data is
 * replaced, the way it is presented is not.
 */
final class Columns {

	/**
	 * Build column settings from a freshly read table.
	 *
	 * @param TableData $table Table.
	 * @return array<mixed>
	 */
	public static function from_table( TableData $table ) {
		$columns = array();
		foreach ( $table->columns() as $column ) {
			$columns[] = array(
				'key'    => (string) $column['key'],
				'label'  => (string) $column['label'],
				'type'   => ColumnTypes::normalise( isset( $column['type'] ) ? $column['type'] : ColumnTypes::TEXT ),
				'hidden' => ! empty( $column['hidden'] ),
				'width'  => isset( $column['width'] ) && null !== $column['width'] ? (int) $column['width'] : null,
			);
		}

		return $columns;
	}

	/**
	 * Clean a submitted list of column settings.
	 *
	 * @param mixed $columns Raw list.
	 * @return array<mixed>
	 */
	public static function normalise( $columns ) {
		if ( ! is_array( $columns ) ) {
			return array();
		}

		$out  = array();
		$seen = array();
		foreach ( $columns as $column ) {
			if ( ! is_array( $column ) ) {
				continue;
			}
			$key = isset( $column['key'] ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $column['key'] ) ) : '';
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$label        = isset( $column['label'] ) ? trim( wp_strip_all_tags( (string) $column['label'] ) ) : '';
			$width        = isset( $column['width'] ) && '' !== $column['width'] ? max( 0, (int) $column['width'] ) : null;

			$out[] = array(
				'key'    => $key,
				'label'  => '' === $label ? $key : $label,
				'type'   => ColumnTypes::normalise( isset( $column['type'] ) ? $column['type'] : ColumnTypes::TEXT ),
				'hidden' => ! empty( $column['hidden'] ),
				'width'  => $width,
			);
		}

		return $out;
	}

	/**
	 * Reorder and trim settings to match a table's columns.
	 *
	 * Keeps the stored label, type, hidden flag and width for columns that
	 * still exist, and adds text settings for new columns.
	 *
	 * @param array<mixed> $settings Stored settings.
	 * @param TableData    $table    New table.
	 * @return array<mixed>
	 */
	public static function match_table( array $settings, TableData $table ) {
		$stored = array();
		foreach ( $settings as $column ) {
			if ( is_array( $column ) && isset( $column['key'] ) ) {
				$stored[ (string) $column['key'] ] = $column;
			}
		}

		$out = array();
		foreach ( $table->columns() as $index => $column ) {
			$key = (string) $column['key'];
			if ( isset( $stored[ $key ] ) ) {
				$out[] = array(
					'key'    => $key,
					'label'  => isset( $stored[ $key ]['label'] ) ? (string) $stored[ $key ]['label'] : (string) $column['label'],
					'type'   => ColumnTypes::normalise( isset( $stored[ $key ]['type'] ) ? $stored[ $key ]['type'] : $column['type'] ),
					'hidden' => ! empty( $stored[ $key ]['hidden'] ),
					'width'  => isset( $stored[ $key ]['width'] ) && null !== $stored[ $key ]['width'] ? (int) $stored[ $key ]['width'] : null,
				);
				continue;
			}
			$out[] = array(
				'key'    => $key,
				'label'  => (string) $column['label'],
				'type'   => ColumnTypes::normalise( isset( $column['type'] ) ? $column['type'] : ColumnTypes::TEXT ),
				'hidden' => false,
				'width'  => null,
			);
		}

		return $out;
	}

	/**
	 * Column type choices for the wizard dropdown.
	 *
	 * @return array<string,string>
	 */
	public static function type_choices() {
		$choices = array();
		foreach ( ColumnTypes::all() as $type ) {
			$choices[ $type ] = ColumnTypes::label( $type );
		}

		return $choices;
	}

	/**
	 * Visible column positions for a settings list.
	 *
	 * @param array<mixed> $columns Settings.
	 * @return array<int,int> Visible positions.
	 */
	public static function visible_positions( array $columns ) {
		$positions = array();
		foreach ( $columns as $index => $column ) {
			if ( empty( $column['hidden'] ) ) {
				$positions[] = (int) $index;
			}
		}

		return $positions;
	}
}
