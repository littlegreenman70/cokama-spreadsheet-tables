# Cokama Spreadsheet Tables hooks

The free plugin works on its own. A Pro add-on can extend it through the hooks
below without editing the free code. No Pro feature is registered here.

## Capability

### `cokama_st_capability`

Filters the capability needed to manage tables and open the plugin screens.

```php
add_filter( 'cokama_st_capability', function () {
	return 'manage_options';
} );
```

Default: `edit_pages`.

## Wizard

### `cokama_st_wizard_steps`

Filters the step labels in the Add table wizard.

```php
add_filter( 'cokama_st_wizard_steps', function ( array $steps ) {
	$steps[3] = __( 'Style and data', 'my-pro' );
	return $steps;
} );
```

### `cokama_st_data_sources`

Runs in step 1 after the built-in file and URL choices. Pro can print another
source control here.

```php
add_action( 'cokama_st_data_sources', function ( $editing, $record ) {
	// Print a Google Sheets or OneDrive control.
}, 10, 2 );
```

### `cokama_st_editor_panels`

Runs in step 3 after the built-in style and behaviour fields. Pro can add
panels such as per-cell styling or exports.

```php
add_action( 'cokama_st_editor_panels', function ( $editing, $record ) {
	// Print extra editing panels.
}, 10, 2 );
```

### `cokama_st_style_presets`

Filters the preset cards offered in step 3 and used by the renderer.

```php
add_filter( 'cokama_st_style_presets', function ( array $presets ) {
	$presets['brand'] = array(
		'label' => __( 'Brand', 'my-pro' ),
		'dot'   => '#0f766e',
	);
	return $presets;
} );
```

## Tables list

### `cokama_st_table_actions`

Filters the row actions on the Tables list. Values are ready-to-print HTML.

```php
add_filter( 'cokama_st_table_actions', function ( array $actions, $post ) {
	$actions['duplicate'] = '<a href="#">Duplicate</a>';
	return $actions;
}, 10, 2 );
```

## Front end

### `cokama_st_table_classes`

Filters the wrapper classes for one rendered table.

```php
add_filter( 'cokama_st_table_classes', function ( array $classes, array $settings, $table_id ) {
	$classes[] = 'my-brand-table';
	return $classes;
}, 10, 3 );
```

### `cokama_st_render_before` / `cokama_st_render_after`

Run immediately before and after the table wrapper. Use them for a toolbar or a
chart that belongs with the table.

```php
add_action( 'cokama_st_render_before', function ( $table_id, array $settings ) {
	// Print a wrapper that sits outside the table.
}, 10, 2 );
```

### `cokama_st_frontend_features`

Filters the feature flags written to the wrapper and read by
`assets/js/cokama-table.js`.

```php
add_filter( 'cokama_st_frontend_features', function ( array $features, array $settings, $table_id ) {
	$features['live'] = true;
	return $features;
}, 10, 3 );
```

### `cokama_st_rest_fields`

Filters the payload of the server-side pager route
(`/wp-json/cokama-st/v1/tables/<id>/rows`).

```php
add_filter( 'cokama_st_rest_fields', function ( array $rows, $table_id, $request ) {
	$rows['chart'] = my_pro_chart_data( $table_id );
	return $rows;
}, 10, 3 );
```

## Elementor

### `cokama_st_elementor_controls`

Runs while the Cokama Table widget registers its controls. Pro adds style
controls here. The free widget has no style controls.

```php
add_action( 'cokama_st_elementor_controls', function ( $widget ) {
	// $widget->start_controls_section( ... );
} );
```

## PHP API

Stable for the 1.x line. Add-ons should use `Cokama\SpreadsheetTables\Api` and
nothing else; if a method is missing, ask for it here rather than reaching into
another class.

```php
use Cokama\SpreadsheetTables\Api;

Api::version();                          // plugin version string
Api::capability();                       // capability needed to manage tables
Api::can_manage();                       // current user check
Api::importer();                         // object with read_file(), read_url(), column_settings()
Api::table( $id );                       // id, title, status, updated, table, settings, or null
Api::settings( $id );                    // cleaned settings, defaults when missing
Api::sanitise_settings( $settings );     // same cleaning the admin screens use
Api::save( $id, $title, $table, $settings ); // create (id 0) or update; returns the id
Api::delete( $id );                      // force delete, rows included
Api::posts( $args );                     // WP_Post list for a picker
Api::blank( $rows, $columns );           // an empty table to fill in
Api::from_array( $data );                // a table from a stored payload
Api::columns( $table );                  // column settings with guessed types
Api::render( $id, $overrides );          // the same markup the shortcode prints
Api::csv( $table, $settings, $only );    // CSV bytes, formula-injection guarded
Api::xlsx( $table, $settings, $only );   // XLSX bytes
Api::export_columns( $table, $settings );
Api::export_rows( $table, $settings, $only );
```

`$only` is a list of data-row positions (0 is the first row under the header),
or an empty array for every row. `$table` is the object returned in
`Api::table()['table']`; add-ons pass it around and do not construct it.

## Browser API

`assets/js/cokama-table.js` publishes `window.CokamaST` for add-ons that change
cells or add filters.

```js
var root = document.getElementById( 'cokama-table-123' );

// Only show rows that pass this test. It is combined with the built-in search.
CokamaST.addRowFilter( root, function ( row ) {
	return row.cells[ 2 ].text.indexOf( 'apple' ) !== -1;
} );

// Re-read the cells and repaint. Call this after changing cell text.
CokamaST.refresh( root );

// Data-row positions (0-based) that currently pass search and every filter.
var indexes = CokamaST.filtered( root );
```

Every render dispatches `cokama-st:rendered` on the wrapper with
`detail = { matches, page, pages, shown }`.

`Api::from_array( $data, $limits )` accepts the engine's optional caps
(`max_cells`, `max_columns`, `max_styles`) so an editor can save a table larger
than the defaults. Omit `$limits` for the engine defaults.

Scheduled add-ons can report through the engine's cron health helper:

```php
Api::cron_health( 'cokama_stp' ); // message, last_run, curl_command, wget_command, looks_ok
Api::cron_beat( 'cokama_stp' );   // call once per cron run
```

Row filters from the engine are available without reaching into its classes:

```php
$filtered = Api::apply_row_filter( $table, array(
	'match' => 'and',
	'rules' => array(
		array( 'column' => 'symbol', 'operator' => 'one_of', 'value' => array( 'AAPL', 'TSLA' ) ),
	),
) );
```
