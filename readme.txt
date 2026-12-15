=== Cokama Spreadsheet Tables ===
Contributors: littlegreenman
Tags: table, spreadsheet, csv, excel, responsive
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.22
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn Excel, ODS or CSV spreadsheets into responsive, searchable tables that keep your sheet's colours, fonts and borders.

== Description ==

Keep the look of your spreadsheet and put it on a page as a real table. Colours, fonts, borders and merged cells come across. On a phone the table can scroll, turn into cards, or hide the columns you choose.

The Add table wizard walks you through four short steps: pick a file, check the columns, choose a style, copy the shortcode. No page reloads.

What you get:

* Import XLSX, XLS, ODS and CSV files, or fetch a CSV, XLSX or JSON file once from an https address.
* Keep the sheet's colours, fonts and borders, or choose a clean preset.
* Sortable headings, a search box and paging. Sorting understands numbers, money, dates, days and times.
* A sticky header row and a sticky first column.
* Phone modes: scroll sideways, show each row as a card, or hide chosen columns.
* Show the table with the `[cokama_table id="12"]` shortcode, the Cokama Table block, or the Elementor widget.
* Stored in its own database table, so a large sheet does not slow down your posts table.
* Re-import a newer file and either replace the rows or append them. Column names, types and style are kept.

This plugin is complete on its own. Pro adds cell editing, exports, filters and live data through the hooks this plugin provides. See https://cokama.com/plugins/cokama-spreadsheet-tables/

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from Plugins > Add New.
2. Activate it. A **Cokama Tools** menu appears in the admin.
3. Go to Cokama Tools > Tables and choose **Add table**.

== FAQ ==

= Do formulas come across? =

Yes, as the value your spreadsheet last saved. The plugin shows the saved result, not a live formula.

= How big can a file be? =

Uploads are limited to 10 MB. Up to 5,000 rows are printed into the page and paged in the browser. Above that the plugin asks the server for one page at a time.

= Does it work with the block editor? =

Yes. Add the **Cokama Table** block, then choose a table in the sidebar. Each block can override search, sorting, paging and the phone mode for that page.

= Does it work with Elementor? =

Yes. The **Cokama Table** widget appears in the Cokama category. It shows a table you created in the plugin screens, and the table keeps the style you chose for it.

= What happens on a phone? =

You choose per table: scroll sideways, show each row as a labelled card, or hide particular columns. The block and widget can override the choice for one page.

= How do I update the data? =

Open the table row and choose **Re-import**. Upload the newer file or fetch the web address again. Use Replace to swap the rows, or Append to add them.

= Is anything sent to a remote server? =

Only if you use **Import once from a web address** and click Import. See External services below.

= Can I help with translations? =

Yes. The plugin ships with German, French, Spanish, Italian and Dutch. You can suggest or improve translations on translate.wordpress.org.

== Screenshots ==

1. A spreadsheet on a page, keeping its own colours, borders and merged title.
2. The Tables list, with the shortcode and a Copy button.
3. The empty state on a fresh install.
4. Step 1: upload a spreadsheet or import once from a web address.
5. Step 2: check the column names, types and order.
6. Step 3: choose a preset and how the table behaves.
7. Step 4: copy the shortcode.
8. A table on a desktop page with the Striped preset.
9. The same table on a phone, shown as cards.
10. The Cokama Table widget in Elementor.
11. A class timetable on a desktop page.
12. The same timetable on a phone.

== Changelog ==

= 1.2.22 =
* Maintenance release.

= 1.2.21 =
* Translation ready, with German, French, Spanish, Italian and Dutch included.
* First release.

== External services ==

This plugin talks to one external service, and only when you ask it to.

**Import once from a web address.** When you paste an https address and click Import, the plugin fetches that file with WordPress's `wp_safe_remote_get()`. The request carries the address you typed, a 15 second timeout and a 10 MB size limit, and the plugin refuses private and local addresses. No other data is sent, no account is needed, and nothing is fetched in the background or on activation. The fetched file is held briefly in a transient so the preview does not download it twice.

== Privacy ==

This plugin does not collect personal data, set cookies for visitors, or contact any server of its own. Tables are stored in your WordPress database. If you use the URL import, the address is saved with the table so you can fetch it again when you re-import.
