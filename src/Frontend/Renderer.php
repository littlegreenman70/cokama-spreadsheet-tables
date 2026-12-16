<?php
/**
 * Front-end table renderer.
 *
 * @package Cokama\SpreadsheetTables
 */

namespace Cokama\SpreadsheetTables\Frontend;

use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Mapping\ColumnTypes;
use Cokama\SpreadsheetTables\Vendor\Cokama\Import\Model\TableData;
use Cokama\SpreadsheetTables\Storage\Settings;
use Cokama\SpreadsheetTables\Storage\Tables;
use Cokama\SpreadsheetTables\Support\Columns;
use Cokama\SpreadsheetTables\Support\Config;

/**
 * Renders a stored table as an accessible HTML table.
 *
 * The shortcode, the block, the Elementor widget and the REST pager all come
 * through here, so there is one set of markup rules to trust.
 */
final class Renderer {

	/**
	 * Data rows rendered into the page before paging moves to the REST route.
	 *
	 * @var int
	 */
	const SERVER_ROWS = 5000;

	/**
	 * Repository.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Render counter, so the same table twice on a page gets unique ids.
	 *
	 * @var array<int,int>
	 */
	private $rendered = array();

	/**
	 * Build the renderer.
	 *
	 * @param Tables $tables Repository.
	 */
	public function __construct( Tables $tables ) {
		$this->tables = $tables;
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array<string,mixed> $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( array $atts ) {
		$id = isset( $atts['id'] ) ? (int) $atts['id'] : 0;
		if ( $id <= 0 ) {
			return '';
		}

		return $this->render( $id, $atts );
	}

	/**
	 * Render one table.
	 *
	 * @param int                 $post_id   Table post id.
	 * @param array<string,mixed> $overrides Per-view overrides.
	 * @param bool                $preview   Allow drafts (block editor preview).
	 * @return string
	 */
	public function render( $post_id, array $overrides = array(), $preview = false ) {
		$record = $this->tables->get( (int) $post_id );
		if ( null === $record || null === $record['table'] ) {
			return $this->empty_notice();
		}
		if ( 'publish' !== $record['status'] && ! $preview && ! $this->can_edit() ) {
			return '';
		}

		$table    = $record['table'];
		$settings = $this->view_settings( $record['settings'], $overrides, $table );
		$wrapper  = $this->wrapper_id( (int) $post_id );
		$columns  = $this->visible_columns( $table, $settings );

		Assets::enqueue_table();
		$css = Css::build( $wrapper, $settings, $table );
		if ( '' !== $css ) {
			wp_add_inline_style( 'cokama-st-table', $css );
		}

		$hide_keys   = 'hide' === $settings['phone'] ? (array) $settings['phone_hide'] : array();
		$rows        = $table->rows();
		$header_rows = min( max( 0, (int) $settings['header_rows'] ), count( $rows ) );
		$data_rows   = array_slice( $rows, $header_rows );
		$per_page    = max( 5, (int) $settings['rows_per_page'] );
		$remote      = ! empty( $settings['paging'] ) && count( $data_rows ) > self::SERVER_ROWS;
		$shown_rows  = $remote ? array_slice( $data_rows, 0, $per_page ) : $data_rows;

		$offset = $this->range_offset( $table );
		$spans  = $this->spans( $table, $offset, $columns );

		$classes = array(
			'cokama-st',
			'cokama-st--preset-' . $settings['preset'],
			'cokama-st--phone-' . $settings['phone'],
		);
		if ( ! empty( $settings['sticky_header'] ) ) {
			$classes[] = 'cokama-st--sticky-header';
		}
		if ( ! empty( $settings['sticky_first'] ) ) {
			$classes[] = 'cokama-st--sticky-first';
		}
		if ( ! empty( $settings['borders'] ) ) {
			$classes[] = 'cokama-st--bordered';
		}
		$extra = isset( $overrides['class'] ) ? preg_split( '/\s+/', (string) $overrides['class'] ) : array();
		foreach ( (array) $extra as $class ) {
			$class = sanitize_html_class( (string) $class );
			if ( '' !== $class ) {
				$classes[] = $class;
			}
		}

		/**
		 * Filter the wrapper classes before output.
		 *
		 * @param array<int,string>   $classes  Classes.
		 * @param array<string,mixed> $settings Settings in use.
		 * @param int                 $post_id  Table id.
		 */
		$classes = apply_filters( 'cokama_st_table_classes', $classes, $settings, (int) $post_id );

		$caption = '' !== (string) $settings['caption'] ? (string) $settings['caption'] : $record['title'];

		$features = array(
			'search' => ! empty( $settings['search'] ),
			'sort'   => ! empty( $settings['sort'] ),
			'paging' => ! empty( $settings['paging'] ),
			'remote' => (bool) $remote,
		);

		/**
		 * Filter the front-end features for one table.
		 *
		 * @param array<string,bool>  $features Feature flags.
		 * @param array<string,mixed> $settings Settings in use.
		 * @param int                 $post_id  Table id.
		 */
		$features = apply_filters( 'cokama_st_frontend_features', $features, $settings, (int) $post_id );

		ob_start();
		do_action( 'cokama_st_render_before', (int) $post_id, $settings );

		echo '<div id="' . esc_attr( $wrapper ) . '" class="' . esc_attr( implode( ' ', array_unique( array_filter( $classes ) ) ) ) . '"';
		echo ' data-cokama-table="' . esc_attr( (string) $post_id ) . '"';
		echo ' data-search="' . esc_attr( empty( $features['search'] ) ? '0' : '1' ) . '"';
		echo ' data-sort="' . esc_attr( empty( $features['sort'] ) ? '0' : '1' ) . '"';
		echo ' data-paging="' . esc_attr( empty( $features['paging'] ) ? '0' : '1' ) . '"';
		echo ' data-per-page="' . esc_attr( (string) $per_page ) . '"';
		echo ' data-phone="' . esc_attr( (string) $settings['phone'] ) . '"';
		echo ' data-total="' . esc_attr( (string) count( $data_rows ) ) . '"';
		echo ' data-offset="' . esc_attr( (string) $header_rows ) . '"';
		echo ' data-merges="' . esc_attr( empty( $spans ) ? '0' : '1' ) . '"';
		if ( ! empty( $features['remote'] ) ) {
			echo ' data-remote="' . esc_url( rest_url( 'cokama-st/v1/tables/' . (int) $post_id . '/rows' ) ) . '"';
		}
		echo '>';

		echo '<div class="cokama-st__tools" hidden></div>';
		echo '<div class="cokama-st__scroll" tabindex="0" role="region" aria-label="' . esc_attr( $caption ) . '">';
		echo '<table class="cokama-st__table">';
		echo '<caption class="cokama-st__caption">' . esc_html( $caption ) . '</caption>';

		$this->render_colgroup( $columns );

		if ( $header_rows > 0 ) {
			echo '<thead>';
			for ( $row_index = 0; $row_index < $header_rows; $row_index++ ) {
				$this->render_row(
					isset( $rows[ $row_index ] ) ? $rows[ $row_index ] : array(),
					$row_index,
					$columns,
					$spans,
					true,
					$row_index === $header_rows - 1,
					$offset,
					$hide_keys
				);
			}
			echo '</thead>';
		}

		echo '<tbody>';
		$start = $header_rows;
		foreach ( $shown_rows as $position => $row ) {
			$this->render_row( $row, $start + $position, $columns, $spans, false, false, $offset, $hide_keys );
		}
		echo '</tbody>';
		echo '</table>';
		echo '</div>';

		echo '<p class="cokama-st__hint">' . esc_html__( 'Scroll sideways to see more columns.', 'cokama-spreadsheet-tables' ) . '</p>';

		if ( ! empty( $settings['show_updated'] ) && '' !== (string) $record['updated'] ) {
			echo '<p class="cokama-st__updated">' . esc_html(
				sprintf(
					/* translators: %s: human readable date. */
					__( 'Last updated %s', 'cokama-spreadsheet-tables' ),
					wp_date( (string) get_option( 'date_format' ), strtotime( $record['updated'] . ' UTC' ) )
				)
			) . '</p>';
		}

		if ( ! empty( $settings['search'] ) || ! empty( $settings['paging'] ) ) {
			echo '<noscript><p class="cokama-st__noscript">' . esc_html__( 'All rows are shown. Use your browser find to search this table.', 'cokama-spreadsheet-tables' ) . '</p></noscript>';
		}

		do_action( 'cokama_st_render_after', (int) $post_id, $settings );
		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * Rows for the REST pager.
	 *
	 * @param int                 $post_id Table id.
	 * @param array<string,mixed> $args    page, per_page, search, sort, dir.
	 * @return array<string,mixed>|null
	 */
	public function rows( $post_id, array $args ) {
		$record = $this->tables->get( (int) $post_id );
		if ( null === $record || null === $record['table'] || 'publish' !== $record['status'] ) {
			return null;
		}

		$table    = $record['table'];
		$settings = $this->view_settings( $record['settings'], array(), $table );
		$columns  = $this->visible_columns( $table, $settings );
		$rows     = $table->rows();
		$header   = min( max( 0, (int) $settings['header_rows'] ), count( $rows ) );
		$data     = array_slice( $rows, $header );
		$offset   = $this->range_offset( $table );
		$spans    = $this->spans( $table, $offset, $columns );

		$search = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';
		if ( '' !== $search ) {
			$data = array_values(
				array_filter(
					$data,
					function ( $row ) use ( $search ) {
						foreach ( $row as $cell ) {
							$text  = isset( $cell['f'] ) ? (string) $cell['f'] : (string) ( isset( $cell['v'] ) ? $cell['v'] : '' );
							$found = function_exists( 'mb_stripos' ) ? mb_stripos( $text, $search ) : stripos( $text, $search );
							if ( false !== $found ) {
								return true;
							}
						}

						return false;
					}
				)
			);
		}

		$sort = isset( $args['sort'] ) ? (string) $args['sort'] : '';
		if ( '' !== $sort && isset( $columns[ $sort ] ) ) {
			$position = (int) $columns[ $sort ]['position'];
			$dir      = isset( $args['dir'] ) && 'desc' === strtolower( (string) $args['dir'] ) ? -1 : 1;
			usort(
				$data,
				function ( $a, $b ) use ( $position, $dir ) {
					$left  = isset( $a[ $position ] ) ? $a[ $position ] : array();
					$right = isset( $b[ $position ] ) ? $b[ $position ] : array();
					$one   = isset( $left['v'] ) ? $left['v'] : null;
					$two   = isset( $right['v'] ) ? $right['v'] : null;
					if ( is_numeric( $one ) && is_numeric( $two ) ) {
						return ( (float) $one <=> (float) $two ) * $dir;
					}

					return strnatcasecmp( (string) $one, (string) $two ) * $dir;
				}
			);
		}

		$total    = count( $data );
		$per_page = max( 1, min( 500, isset( $args['per_page'] ) ? (int) $args['per_page'] : 25 ) );
		$page     = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
		$slice    = array_slice( $data, ( $page - 1 ) * $per_page, $per_page );

		$hide_keys = 'hide' === $settings['phone'] ? (array) $settings['phone_hide'] : array();
		ob_start();
		$start = $header + ( ( $page - 1 ) * $per_page );
		foreach ( $slice as $position => $row ) {
			$this->render_row( $row, $start + $position, $columns, $spans, false, false, $offset, $hide_keys );
		}
		$html = (string) ob_get_clean();

		return array(
			'html'  => $html,
			'total' => $total,
			'page'  => $page,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Effective view settings.
	 *
	 * @param array<string,mixed> $stored    Stored settings.
	 * @param array<string,mixed> $overrides Overrides.
	 * @param TableData           $table     Table.
	 * @return array<string,mixed>
	 */
	public function view_settings( array $stored, array $overrides, TableData $table ) {
		$settings = Settings::sanitise( $stored );

		if ( isset( $overrides['columns'] ) && is_string( $overrides['columns'] ) && '' !== trim( $overrides['columns'] ) ) {
			$overrides['columns'] = array_filter( array_map( 'trim', explode( ',', $overrides['columns'] ) ) );
		}

		foreach ( array( 'search', 'sort', 'paging' ) as $key ) {
			$value = isset( $overrides[ $key ] ) ? $overrides[ $key ] : '';
			if ( '' === $value ) {
				continue;
			}
			$settings[ $key ] = $this->to_bool( $value );
		}

		if ( isset( $overrides['rows'] ) && '' !== (string) $overrides['rows'] ) {
			$settings['rows_per_page'] = max( 5, min( 500, (int) $overrides['rows'] ) );
		}

		if ( isset( $overrides['phone'] ) && '' !== (string) $overrides['phone'] ) {
			$phone = sanitize_key( (string) $overrides['phone'] );
			if ( array_key_exists( $phone, Config::phone_modes() ) ) {
				$settings['phone'] = $phone;
			}
		}

		if ( isset( $overrides['theme'] ) && '' !== (string) $overrides['theme'] ) {
			$theme = sanitize_key( (string) $overrides['theme'] );
			$known = array( 'keep' => true );
			foreach ( Config::presets() as $preset_id => $preset ) {
				$known[ (string) $preset_id ] = true;
			}
			if ( isset( $known[ $theme ] ) ) {
				$settings['preset'] = $theme;
			}
		}

		if ( isset( $overrides['columns'] ) && is_array( $overrides['columns'] ) && ! empty( $overrides['columns'] ) ) {
			$settings['columns'] = Columns::match_table( $settings['columns'], $table );
			$wanted              = array();
			foreach ( $overrides['columns'] as $key ) {
				$key = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $key ) );
				if ( '' !== $key ) {
					$wanted[] = $key;
				}
			}
			if ( ! empty( $wanted ) ) {
				$columns = array();
				foreach ( $settings['columns'] as $column ) {
					$column['hidden'] = ! in_array( $column['key'], $wanted, true );
					$columns[]        = $column;
				}
				$settings['columns'] = $columns;
			}
		}

		$settings['header_rows'] = min( max( 0, (int) $settings['header_rows'] ), $table->row_count() );

		return $settings;
	}

	/**
	 * Visible columns keyed by key, with their original positions.
	 *
	 * @param TableData           $table    Table.
	 * @param array<string,mixed> $settings Settings in use.
	 * @return array<string,array<string,mixed>>
	 */
	private function visible_columns( TableData $table, array $settings ) {
		$columns = Columns::match_table( isset( $settings['columns'] ) ? $settings['columns'] : array(), $table );

		$visible = array();
		foreach ( $columns as $position => $column ) {
			if ( ! empty( $column['hidden'] ) ) {
				continue;
			}
			$column['position']        = $position;
			$visible[ $column['key'] ] = $column;
		}

		return $visible;
	}

	/**
	 * Column group so widths come from CSS, not inline styles.
	 *
	 * @param array<string,array<string,mixed>> $columns Columns.
	 * @return void
	 */
	private function render_colgroup( array $columns ) {
		echo '<colgroup>';
		foreach ( $columns as $column ) {
			$classes = array( 'cokama-st-col-' . ( (int) $column['position'] + 1 ) );
			echo '<col class="' . esc_attr( implode( ' ', $classes ) ) . '" />';
		}
		echo '</colgroup>';
	}

	/**
	 * Render one row.
	 *
	 * @param array<mixed>                                                                   $row         Cells.
	 * @param int                                                                            $row_index   Row index in the stored table.
	 * @param array<string,array<string,mixed>>                                              $columns     Visible columns.
	 * @param array{rows: array<int,array<string,int>>, covered: array<int,array<int,bool>>} $spans Span map.
	 * @param bool                                                                           $is_header   Header row.
	 * @param bool                                                                           $sortable_row Add sort buttons.
	 * @param array<string,int>                                                              $offset      Range offset.
	 * @param array<int,string>                                                              $hide_keys   Columns hidden on phones.
	 * @return void
	 */
	private function render_row( array $row, $row_index, array $columns, array $spans, $is_header, $sortable_row, array $offset, array $hide_keys = array() ) {
		$row_number = $row_index + $offset['row'];
		$attributes = isset( $spans['rows'][ $row_number ] ) ? $spans['rows'][ $row_number ] : array();
		$covered    = isset( $spans['covered'][ $row_number ] ) ? $spans['covered'][ $row_number ] : array();

		echo '<tr' . ( $is_header ? '' : ' class="cokama-st__row"' ) . '>';

		foreach ( $columns as $column ) {
			$position  = (int) $column['position'];
			$column_no = $position + $offset['col'];

			if ( isset( $covered[ $column_no ] ) ) {
				continue;
			}

			$span    = isset( $attributes[ $column_no ] ) ? $attributes[ $column_no ] : array();
			$colspan = isset( $span['colspan'] ) ? max( 1, (int) $span['colspan'] ) : 1;
			$rowspan = isset( $span['rowspan'] ) ? max( 1, (int) $span['rowspan'] ) : 1;

			$cell  = isset( $row[ $position ] ) ? $row[ $position ] : array();
			$label = (string) $column['label'];
			$tag   = $is_header ? 'th' : 'td';

			echo '<' . esc_attr( $tag );
			if ( $is_header ) {
				echo ' scope="col"';
				if ( $sortable_row ) {
					echo ' aria-sort="none"';
				}
			}
			if ( $colspan > 1 ) {
				echo ' colspan="' . esc_attr( (string) $colspan ) . '"';
			}
			if ( $rowspan > 1 ) {
				echo ' rowspan="' . esc_attr( (string) $rowspan ) . '"';
			}
			if ( ! $is_header ) {
				echo ' data-label="' . esc_attr( $label ) . '"';
			}
			$value = $this->sort_value( $cell, $column );
			if ( '' !== $value ) {
				echo ' data-value="' . esc_attr( $value ) . '"';
			}
			if ( $is_header && $sortable_row ) {
				echo ' data-key="' . esc_attr( (string) $column['key'] ) . '"';
			}
			$classes = array();
			if ( ! empty( $cell['s'] ) ) {
				$classes[] = 'cokama-st-' . (string) $cell['s'];
			}
			if ( in_array( (string) $column['key'], array_map( 'strval', $hide_keys ), true ) ) {
				$classes[] = 'cokama-st-hide-phone';
			}
			if ( ! empty( $classes ) ) {
				echo ' class="' . esc_attr( implode( ' ', $classes ) ) . '"';
			}
			echo '>';

			if ( $is_header && $sortable_row && 1 === $colspan ) {
				echo '<button type="button" class="cokama-st__sort">' . esc_html( $label ) . '</button>';
			} else {
				echo wp_kses_post( $this->cell_html( $cell, $column ) );
			}

			echo '</' . esc_attr( $tag ) . '>';
		}

		echo '</tr>';
	}

	/**
	 * Cell contents: escaped text, optionally linked.
	 *
	 * @param array<mixed>        $cell   Cell.
	 * @param array<string,mixed> $column Column settings.
	 * @return string
	 */
	public function cell_html( array $cell, array $column ) {
		$text = isset( $cell['f'] ) && '' !== (string) $cell['f'] ? (string) $cell['f'] : '';
		if ( '' === $text && isset( $cell['v'] ) && is_scalar( $cell['v'] ) ) {
			$text = (string) $cell['v'];
		}
		if ( '' === $text ) {
			return '';
		}

		$href = '';
		if ( ! empty( $cell['link'] ) ) {
			$href = (string) $cell['link'];
		} elseif ( ColumnTypes::EMAIL === $column['type'] && is_email( $text ) ) {
			$href = 'mailto:' . $text;
		} elseif ( ColumnTypes::URL === $column['type'] && preg_match( '#^https?://#i', $text ) ) {
			$href = $text;
		} elseif ( ColumnTypes::PHONE === $column['type'] ) {
			$digits = preg_replace( '/[^0-9+]/', '', $text );
			if ( '' !== (string) $digits ) {
				$href = 'tel:' . $digits;
			}
		}

		if ( '' === $href ) {
			return esc_html( $text );
		}

		$safe = esc_url( $href, array( 'http', 'https', 'mailto', 'tel' ) );
		if ( '' === $safe ) {
			return esc_html( $text );
		}

		return sprintf( '<a href="%s">%s</a>', esc_url( $safe ), esc_html( $text ) );
	}

	/**
	 * Sortable value for a cell.
	 *
	 * @param array<mixed>        $cell   Cell.
	 * @param array<string,mixed> $column Column settings.
	 * @return string
	 */
	private function sort_value( array $cell, array $column ) {
		$raw  = isset( $cell['v'] ) && is_scalar( $cell['v'] ) ? $cell['v'] : '';
		$type = isset( $column['type'] ) ? (string) $column['type'] : ColumnTypes::TEXT;

		switch ( $type ) {
			case ColumnTypes::NUMBER:
			case ColumnTypes::MONEY:
			case ColumnTypes::PERCENT:
			case ColumnTypes::DURATION:
				return is_numeric( $raw ) ? (string) $raw : '';
			case ColumnTypes::DATE:
				$stamp = is_string( $raw ) ? strtotime( $raw ) : false;

				return false !== $stamp ? gmdate( 'Y-m-d', $stamp ) : '';
			case ColumnTypes::TIME:
				return is_string( $raw ) ? substr( $raw, 0, 5 ) : '';
			default:
				return isset( $cell['f'] ) && '' !== (string) $cell['f'] ? (string) $cell['f'] : (string) $raw;
		}
	}

	/**
	 * Merge spans keyed by sheet row and column.
	 *
	 * @param TableData                         $table   Table.
	 * @param array<string,int>                 $offset  Range offset.
	 * @param array<string,array<string,mixed>> $columns Visible columns.
	 * @return array<string,mixed>
	 */
	private function spans( TableData $table, array $offset, array $columns ) {
		$out = array(
			'rows'    => array(),
			'covered' => array(),
		);
		if ( empty( $table->merges() ) ) {
			return array();
		}

		$visible = array();
		foreach ( $columns as $column ) {
			$visible[] = (int) $column['position'];
		}
		$visible = array_flip( $visible );

		foreach ( $table->merges() as $merge ) {
			$range = self::parse_range( (string) $merge );
			if ( null === $range ) {
				continue;
			}

			$r1 = $range[0];
			$c1 = $range[1];
			$r2 = $range[2];
			$c2 = $range[3];

			$colspan = 0;
			for ( $col = $c1; $col <= $c2; $col++ ) {
				if ( isset( $visible[ $col - $offset['col'] ] ) ) {
					++$colspan;
				}
			}
			$rowspan = $r2 - $r1 + 1;
			if ( 0 === $colspan || $rowspan < 1 ) {
				continue;
			}
			if ( 1 === $colspan && 1 === $rowspan ) {
				continue;
			}

			$out['rows'][ $r1 ][ $c1 ] = array(
				'rowspan' => $rowspan,
				'colspan' => $colspan,
			);
			for ( $row = $r1; $row <= $r2; $row++ ) {
				for ( $col = $c1; $col <= $c2; $col++ ) {
					if ( $row === $r1 && $col === $c1 ) {
						continue;
					}
					$out['covered'][ $row ][ $col ] = true;
				}
			}
		}

		return empty( $out['rows'] ) ? array() : $out;
	}

	/**
	 * Parse an A1:B2 merge into absolute sheet coordinates.
	 *
	 * @param string $merge Merge.
	 * @return array<int,int>|null start row, start column, end row, end column.
	 */
	private static function parse_range( $merge ) {
		if ( ! preg_match( '/^([A-Z]{1,3})([0-9]{1,7})(?::([A-Z]{1,3})([0-9]{1,7}))?$/', strtoupper( trim( (string) $merge ) ), $matches ) ) {
			return null;
		}

		$start_row = (int) $matches[2];
		$start_col = self::column_number( $matches[1] );
		$end_row   = isset( $matches[4] ) && '' !== $matches[4] ? (int) $matches[4] : $start_row;
		$end_col   = isset( $matches[3] ) && '' !== $matches[3] ? self::column_number( $matches[3] ) : $start_col;

		return array( $start_row, $start_col, $end_row, $end_col );
	}

	/**
	 * One-based column number for letters.
	 *
	 * @param string $letters Letters.
	 * @return int
	 */
	private static function column_number( $letters ) {
		$number = 0;
		foreach ( str_split( strtoupper( $letters ) ) as $letter ) {
			$number = ( $number * 26 ) + ( ord( $letter ) - 64 );
		}

		return max( 1, $number );
	}

	/**
	 * Row and column offset of the stored range, one-based.
	 *
	 * @param TableData $table Table.
	 * @return array<string,int>
	 */
	private function range_offset( TableData $table ) {
		$source = $table->source();
		$range  = isset( $source['range'] ) ? (string) $source['range'] : '';
		$offset = array(
			'row' => 1,
			'col' => 1,
		);
		if ( preg_match( '/^([A-Z]{1,3})([0-9]{1,7})/', strtoupper( trim( $range ) ), $matches ) ) {
			$offset['col'] = self::column_number( $matches[1] );
			$offset['row'] = max( 1, (int) $matches[2] );
		}

		return $offset;
	}

	/**
	 * Unique wrapper id for this render.
	 *
	 * @param int $post_id Table id.
	 * @return string
	 */
	private function wrapper_id( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( $this->rendered[ $post_id ] ) ) {
			$this->rendered[ $post_id ] = 0;
		}
		++$this->rendered[ $post_id ];

		return 1 === $this->rendered[ $post_id ]
			? 'cokama-table-' . $post_id
			: 'cokama-table-' . $post_id . '-' . $this->rendered[ $post_id ];
	}

	/**
	 * Notice for a table that is missing or unreadable (editors only).
	 *
	 * @return string
	 */
	private function empty_notice() {
		if ( ! $this->can_edit() ) {
			return '';
		}

		return '<p class="cokama-st__notice">' . esc_html__( 'This table is missing or could not be read. Edit it in Cokama Tools.', 'cokama-spreadsheet-tables' ) . '</p>';
	}

	/**
	 * Whether the current user can manage tables.
	 *
	 * @return bool
	 */
	private function can_edit() {
		return current_user_can( Config::capability() );
	}

	/**
	 * Read a boolean from shortcode or block attributes.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
