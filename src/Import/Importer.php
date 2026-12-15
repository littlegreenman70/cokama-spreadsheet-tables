<?php
/**
 * Reading spreadsheets into table data.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Import;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Exception\ImportException;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Mapping\ColumnTypes;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Mapping\TypeGuesser;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\ReadOptions;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\Source;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\FileTypeDetector;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\ReaderFactory;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\SpreadsheetReader;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\UrlReader;
use Cokama\SpreadsheetTables\Support\Columns;

/**
 * Thin wrapper over the import engine for one plugin.
 */
final class Importer {

	/**
	 * Byte cap for a read.
	 *
	 * @var int
	 */
	const MAX_BYTES = 10485760;

	/**
	 * How long a fetched URL body is reused, in seconds.
	 *
	 * @var int
	 */
	const URL_CACHE = 300;

	/**
	 * Read options from a UI request.
	 *
	 * @param array<string,mixed> $args Keys: keep_styles, sheet, header_rows.
	 * @return ReadOptions
	 */
	public function options( array $args ) {
		$options = array(
			'keep_styles' => ! isset( $args['keep_styles'] ) || ! empty( $args['keep_styles'] ),
			'max_bytes'   => self::MAX_BYTES,
		);

		if ( isset( $args['sheet'] ) && '' !== (string) $args['sheet'] ) {
			$options['sheet'] = sanitize_text_field( (string) $args['sheet'] );
		}
		if ( isset( $args['header_rows'] ) ) {
			$options['header_rows'] = max( 0, min( 5, (int) $args['header_rows'] ) );
		}

		return new ReadOptions( $options );
	}

	/**
	 * Read a spreadsheet file.
	 *
	 * @param string              $path Absolute path.
	 * @param string              $name Original file name.
	 * @param array<string,mixed> $args Options: keep_styles, sheet, range, header_rows.
	 * @throws ImportException When the file cannot be read.
	 * @return TableData
	 */
	public function read_file( $path, $name, array $args = array() ) {
		if ( ! is_readable( (string) $path ) ) {
			throw new ImportException( esc_html__( 'The file could not be read.', 'cokama-spreadsheet-tables' ) );
		}

		$bytes = (string) file_get_contents( (string) $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded file from the guarded upload folder.

		return $this->read_bytes( $bytes, (string) $name, $args );
	}

	/**
	 * Read a spreadsheet from a web address.
	 *
	 * @param string              $url  https URL.
	 * @param array<string,mixed> $args Options.
	 * @throws ImportException When the address cannot be read.
	 * @return TableData
	 */
	public function read_url( $url, array $args = array() ) {
		$name = basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );

		return $this->read_bytes( $this->fetch( $url ), $name, $args );
	}

	/**
	 * Read raw bytes.
	 *
	 * @param string              $bytes Bytes.
	 * @param string              $name  File name.
	 * @param array<string,mixed> $args  Options.
	 * @throws ImportException When the bytes are not a readable table.
	 * @return TableData
	 */
	public function read_bytes( $bytes, $name, array $args = array() ) {
		$bytes = (string) $bytes;
		if ( '' === trim( $bytes ) ) {
			throw new ImportException( esc_html__( 'That file is empty.', 'cokama-spreadsheet-tables' ) );
		}
		if ( strlen( $bytes ) > self::MAX_BYTES ) {
			throw new ImportException(
				sprintf(
					/* translators: %s: size in megabytes. */
					esc_html__( 'That file is larger than the %s MB import limit.', 'cokama-spreadsheet-tables' ),
					esc_html( (string) round( self::MAX_BYTES / 1048576, 1 ) )
				)
			);
		}

		$name  = '' === (string) $name ? 'import' : (string) $name;
		$type  = FileTypeDetector::detect( $bytes, $name );
		$types = array( Source::TYPE_XLSX, Source::TYPE_XLS, Source::TYPE_ODS, Source::TYPE_CSV, Source::TYPE_JSON );
		if ( ! in_array( $type, $types, true ) ) {
			throw new ImportException( esc_html__( 'That is not a spreadsheet, CSV or JSON file.', 'cokama-spreadsheet-tables' ) );
		}

		$source = new Source(
			array(
				'id'      => 'table',
				'type'    => $type,
				'name'    => sanitize_file_name( $name ),
				'content' => $bytes,
				'sheet'   => isset( $args['sheet'] ) && '' !== (string) $args['sheet'] ? sanitize_text_field( (string) $args['sheet'] ) : null,
			)
		);

		$table = ( new ReaderFactory() )->read( $source, $this->options( $args ) );

		return $this->with_range( $table, isset( $args['range'] ) ? (string) $args['range'] : '' );
	}

	/**
	 * Sheet names in a file, for the sheet picker.
	 *
	 * @param string $path Absolute path.
	 * @param string $name Original file name.
	 * @throws ImportException When the file cannot be read.
	 * @return array<mixed>
	 */
	public function sheets( $path, $name ) {
		if ( ! is_readable( (string) $path ) ) {
			throw new ImportException( esc_html__( 'The file could not be read.', 'cokama-spreadsheet-tables' ) );
		}

		return $this->sheet_names( (string) file_get_contents( (string) $path ), (string) $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded file from the guarded upload folder.
	}

	/**
	 * Sheet names behind a URL.
	 *
	 * @param string $url https URL.
	 * @throws ImportException When the address cannot be read.
	 * @return array<mixed>
	 */
	public function sheets_from_url( $url ) {
		return $this->sheet_names( $this->fetch( $url ), basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) );
	}

	/**
	 * List the sheets in a spreadsheet body.
	 *
	 * @param string $bytes Bytes.
	 * @param string $name  File name.
	 * @throws ImportException When the bytes are unreadable.
	 * @return array<mixed>
	 */
	private function sheet_names( $bytes, $name ) {
		$name = '' === (string) $name ? 'import' : (string) $name;
		$type = FileTypeDetector::detect( (string) $bytes, $name );
		if ( ! in_array( $type, array( Source::TYPE_XLSX, Source::TYPE_XLS, Source::TYPE_ODS ), true ) ) {
			return array();
		}

		$source = new Source(
			array(
				'id'      => 'table',
				'type'    => $type,
				'name'    => sanitize_file_name( $name ),
				'content' => (string) $bytes,
			)
		);

		return ( new SpreadsheetReader() )->sheet_names( $source );
	}

	/**
	 * Fetch a URL body, reusing it briefly so the wizard does not fetch twice.
	 *
	 * @param string $url URL.
	 * @throws ImportException When the address is unsafe or unreachable.
	 * @return string
	 */
	public function fetch( $url ) {
		$url = esc_url_raw( (string) $url );
		( new UrlReader() )->validate_url( $url );

		$key    = 'cokama_st_url_' . md5( $url );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_BYTES + 1,
				'user-agent'          => 'Cokama-Spreadsheet-Tables/' . COKAMA_ST_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new ImportException( esc_html__( 'That address could not be reached.', 'cokama-spreadsheet-tables' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code > 299 ) {
			throw new ImportException(
				sprintf(
					/* translators: %d: HTTP status code. */
					esc_html__( 'That address answered with HTTP %d.', 'cokama-spreadsheet-tables' ),
					esc_html( (string) $code )
				)
			);
		}
		if ( '' === trim( $body ) ) {
			throw new ImportException( esc_html__( 'That address returned an empty page.', 'cokama-spreadsheet-tables' ) );
		}
		if ( strlen( $body ) > self::MAX_BYTES ) {
			throw new ImportException(
				sprintf(
					/* translators: %s: size in megabytes. */
					esc_html__( 'That file is larger than the %s MB import limit.', 'cokama-spreadsheet-tables' ),
					esc_html( (string) round( self::MAX_BYTES / 1048576, 1 ) )
				)
			);
		}

		set_transient( $key, $body, self::URL_CACHE );

		return $body;
	}

	/**
	 * Slice a table to an A1:F40 style range.
	 *
	 * @param TableData $table Table.
	 * @param string    $range Range, or an empty string.
	 * @throws ImportException When the range is malformed.
	 * @return TableData
	 */
	private function with_range( TableData $table, $range ) {
		$range = strtoupper( trim( (string) $range ) );
		if ( '' === $range ) {
			return $table;
		}
		if ( ! preg_match( '/^([A-Z]{1,3})([0-9]{1,7})?:([A-Z]{1,3})([0-9]{1,7})?$/', $range, $matches ) ) {
			throw new ImportException( esc_html__( 'Use a range like A1:F40.', 'cokama-spreadsheet-tables' ) );
		}

		$start_col = self::column_index( $matches[1] );
		$start_row = '' !== $matches[2] ? (int) $matches[2] : 1;
		$end_col   = self::column_index( $matches[3] );
		$end_row   = isset( $matches[4] ) && '' !== $matches[4] ? (int) $matches[4] : PHP_INT_MAX;

		if ( $end_col < $start_col || $end_row < $start_row ) {
			throw new ImportException( esc_html__( 'Use a range like A1:F40, with the start before the end.', 'cokama-spreadsheet-tables' ) );
		}

		$rows = array();
		foreach ( $table->rows() as $position => $row ) {
			$source_row = $position + 1;
			if ( $source_row < $start_row || $source_row > $end_row ) {
				continue;
			}
			$rows[] = array_slice( $row, $start_col, $end_col - $start_col + 1 );
		}

		if ( empty( $rows ) ) {
			throw new ImportException( esc_html__( 'That range has no rows in this sheet.', 'cokama-spreadsheet-tables' ) );
		}

		$width   = $end_col - $start_col + 1;
		$columns = array();
		foreach ( array_slice( $table->columns(), $start_col, $width ) as $column ) {
			$columns[] = $column;
		}
		$filled = count( $columns );
		while ( $filled < $width ) {
			++$filled;
			$columns[] = array(
				'key'   => 'column_' . $filled,
				'label' => sprintf( /* translators: %d: column number. */ __( 'Column %1$d', 'cokama-spreadsheet-tables' ), $filled ),
				'type'  => 'text',
			);
		}

		$data                = $table->to_array();
		$data['rows']        = $rows;
		$data['columns']     = $columns;
		$data['merges']      = array();
		$data['row_heights'] = array();

		return TableData::from_array( $data );
	}

	/**
	 * Zero-based column index for letters.
	 *
	 * @param string $letters Column letters.
	 * @return int
	 */
	private static function column_index( $letters ) {
		$index = 0;
		foreach ( str_split( strtoupper( $letters ) ) as $letter ) {
			$index = ( $index * 26 ) + ( ord( $letter ) - 64 );
		}

		return max( 0, $index - 1 );
	}

	/**
	 * Column settings for a read table, with guessed types.
	 *
	 * @param TableData $table Table.
	 * @return array<mixed>
	 */
	public function column_settings( TableData $table ) {
		$guesses = ( new TypeGuesser() )->guess_table( $table );
		$labels  = $this->header_labels( $table );
		$columns = array();
		foreach ( $table->columns() as $index => $column ) {
			$key   = (string) $column['key'];
			$guess = isset( $guesses[ $key ]['type'] ) ? (string) $guesses[ $key ]['type'] : ColumnTypes::TEXT;

			$label = (string) $column['label'];
			if ( isset( $labels[ $index ] ) && '' !== $labels[ $index ] ) {
				$label = $labels[ $index ];
			}

			$columns[] = array(
				'key'    => $key,
				'label'  => $label,
				'type'   => ColumnTypes::normalise( $guess ),
				'hidden' => false,
				'width'  => isset( $column['width'] ) ? $column['width'] : null,
			);
		}

		return $columns;
	}

	/**
	 * Column labels from the last header row.
	 *
	 * A sheet with a merged title above the headings has two header rows, and
	 * the headings are on the second one. The engine names columns from the
	 * first row, so read the last header row for the labels instead.
	 *
	 * @param TableData $table Table.
	 * @return array<int,string>
	 */
	private function header_labels( TableData $table ) {
		$header_rows = (int) $table->header_rows();
		if ( $header_rows < 2 ) {
			return array();
		}

		$rows = $table->rows();
		$row  = isset( $rows[ $header_rows - 1 ] ) && is_array( $rows[ $header_rows - 1 ] ) ? $rows[ $header_rows - 1 ] : array();

		$labels = array();
		foreach ( $row as $cell ) {
			$text     = isset( $cell['f'] ) ? (string) $cell['f'] : '';
			$labels[] = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		}

		return $labels;
	}

	/**
	 * A small preview of the data rows.
	 *
	 * @param TableData $table Table.
	 * @param int       $limit Row count.
	 * @return array<string,mixed>
	 */
	public function preview( TableData $table, $limit = 20 ) {
		$rows = array();
		foreach ( array_slice( $table->data_rows( true ), 0, max( 1, (int) $limit ) ) as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cells[] = isset( $cell['f'] ) && '' !== (string) $cell['f'] ? (string) $cell['f'] : (string) ( isset( $cell['v'] ) ? $cell['v'] : '' );
			}
			$rows[] = $cells;
		}

		return array(
			'columns'     => $this->column_settings( $table ),
			'rows'        => $rows,
			'header_rows' => $table->header_rows(),
			'total_rows'  => max( 0, $table->row_count() - $table->header_rows() ),
			'source'      => $table->source(),
		);
	}

	/**
	 * Append rows from a newer read to an existing table.
	 *
	 * Column settings and the existing shape are kept. A different column
	 * count is refused rather than guessed at.
	 *
	 * @param TableData $existing Existing table.
	 * @param TableData $incoming Newly read table.
	 * @throws ImportException When the columns no longer match.
	 * @return TableData
	 */
	public function append( TableData $existing, TableData $incoming ) {
		if ( $existing->column_count() !== $incoming->column_count() ) {
			throw new ImportException(
				sprintf(
					/* translators: 1: new column count, 2: table column count. */
					esc_html__( 'The new file has %1$d columns and the table has %2$d. Use Replace if the columns really changed.', 'cokama-spreadsheet-tables' ),
					esc_html( (string) $incoming->column_count() ),
					esc_html( (string) $existing->column_count() )
				)
			);
		}

		$data           = $existing->to_array();
		$data['rows']   = array_merge( $existing->rows(), $incoming->data_rows( true ) );
		$data['source'] = $incoming->source();

		return TableData::from_array( $data );
	}

	/**
	 * Replace the data while keeping the stored column settings.
	 *
	 * @param array<mixed> $settings Stored settings.
	 * @param TableData    $incoming Newly read table.
	 * @return TableData
	 */
	public function replace( array $settings, TableData $incoming ) {
		$columns         = Columns::match_table( isset( $settings['columns'] ) ? (array) $settings['columns'] : array(), $incoming );
		$data            = $incoming->to_array();
		$data['columns'] = $columns;

		return TableData::from_array( $data );
	}
}
