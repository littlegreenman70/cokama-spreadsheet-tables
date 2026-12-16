/**
 * Cokama Table block - editor script.
 *
 * Plain JavaScript against the WordPress globals. No build step, no JSX.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ExternalLink = wp.components.ExternalLink;
	var Placeholder = wp.components.Placeholder;
	var Button = wp.components.Button;
	var ServerSideRender = wp.serverSideRender;
	var apiFetch = wp.apiFetch;

	function edit(props) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var tablesState = useState([]);
		var tables = tablesState[0];
		var setTables = tablesState[1];

		useEffect(function () {
			if (!apiFetch) {
				return;
			}
			apiFetch({ path: '/cokama-st/v1/tables' })
				.then(function (items) {
					setTables(Array.isArray(items) ? items : []);
				})
				.catch(function () {
					setTables([]);
				});
		}, []);

		var options = [{ label: __('Choose a table', 'cokama-spreadsheet-tables'), value: 0 }].concat(tables.map(function (table) {
			return {
				label: table.title + ' (' + table.rows + ' × ' + table.cols + ')',
				value: table.id
			};
		}));

		var sidebar = el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __('Table', 'cokama-spreadsheet-tables'), initialOpen: true },
				el(SelectControl, {
					label: __('Cokama table', 'cokama-spreadsheet-tables'),
					value: String(attributes.tableId || 0),
					options: options,
					onChange: function (value) {
						setAttributes({ tableId: parseInt(value, 10) || 0 });
					}
				}),
				attributes.tableId ? el(ExternalLink, { href: 'admin.php?page=cokama-spreadsheet-tables&action=edit&table=' + attributes.tableId }, __('Edit this table', 'cokama-spreadsheet-tables')) : null,
				el('p', null, el(ExternalLink, { href: 'admin.php?page=cokama-spreadsheet-tables&action=add' }, __('Create a new table', 'cokama-spreadsheet-tables')))
			),
			el(
				PanelBody,
				{ title: __('This page', 'cokama-spreadsheet-tables'), initialOpen: false },
				el(SelectControl, {
					label: __('Search box', 'cokama-spreadsheet-tables'),
					value: attributes.search,
					options: [
						{ label: __('Use the table setting', 'cokama-spreadsheet-tables'), value: '' },
						{ label: __('Show', 'cokama-spreadsheet-tables'), value: '1' },
						{ label: __('Hide', 'cokama-spreadsheet-tables'), value: '0' }
					],
					onChange: function (value) {
						setAttributes({ search: value });
					}
				}),
				el(SelectControl, {
					label: __('Sorting', 'cokama-spreadsheet-tables'),
					value: attributes.sort,
					options: [
						{ label: __('Use the table setting', 'cokama-spreadsheet-tables'), value: '' },
						{ label: __('On', 'cokama-spreadsheet-tables'), value: '1' },
						{ label: __('Off', 'cokama-spreadsheet-tables'), value: '0' }
					],
					onChange: function (value) {
						setAttributes({ sort: value });
					}
				}),
				el(SelectControl, {
					label: __('Paging', 'cokama-spreadsheet-tables'),
					value: attributes.paging,
					options: [
						{ label: __('Use the table setting', 'cokama-spreadsheet-tables'), value: '' },
						{ label: __('On', 'cokama-spreadsheet-tables'), value: '1' },
						{ label: __('Off', 'cokama-spreadsheet-tables'), value: '0' }
					],
					onChange: function (value) {
						setAttributes({ paging: value });
					}
				}),
				el(SelectControl, {
					label: __('On phones', 'cokama-spreadsheet-tables'),
					value: attributes.phone,
					options: [
						{ label: __('Use the table setting', 'cokama-spreadsheet-tables'), value: '' },
						{ label: __('Scroll sideways', 'cokama-spreadsheet-tables'), value: 'scroll' },
						{ label: __('Show as cards', 'cokama-spreadsheet-tables'), value: 'cards' },
						{ label: __('Hide some columns', 'cokama-spreadsheet-tables'), value: 'hide' }
					],
					onChange: function (value) {
						setAttributes({ phone: value });
					}
				}),
				el(SelectControl, {
					label: __('Theme for this placement', 'cokama-spreadsheet-tables'),
					value: attributes.theme,
					options: [
						{ label: __('Use the table setting', 'cokama-spreadsheet-tables'), value: '' },
						{ label: __('Clean', 'cokama-spreadsheet-tables'), value: 'clean' },
						{ label: __('Minimal', 'cokama-spreadsheet-tables'), value: 'minimal' },
						{ label: __('Striped', 'cokama-spreadsheet-tables'), value: 'striped' },
						{ label: __('Bold', 'cokama-spreadsheet-tables'), value: 'bold' },
						{ label: __('Dark', 'cokama-spreadsheet-tables'), value: 'dark' },
						{ label: __('Soft cards', 'cokama-spreadsheet-tables'), value: 'soft' }
					],
					onChange: function (value) {
						setAttributes({ theme: value });
					}
				}),
				el(TextControl, {
					label: __('Rows per page', 'cokama-spreadsheet-tables'),
					type: 'number',
					min: 0,
					value: attributes.rows ? String(attributes.rows) : '',
					help: __('Leave empty to use the table setting.', 'cokama-spreadsheet-tables'),
					onChange: function (value) {
						setAttributes({ rows: parseInt(value, 10) || 0 });
					}
				}),
				el(TextControl, {
					label: __('Columns to show', 'cokama-spreadsheet-tables'),
					value: attributes.columns,
					help: __('Comma-separated column keys. Leave empty to use the table setting.', 'cokama-spreadsheet-tables'),
					onChange: function (value) {
						setAttributes({ columns: value });
					}
				})
			)
		);

		var body;
		if (!attributes.tableId) {
			body = el(
				Placeholder,
				{
					icon: 'editor-table',
					label: __('Cokama Table', 'cokama-spreadsheet-tables'),
					instructions: __('Choose a table in the sidebar, or create one first.', 'cokama-spreadsheet-tables')
				},
				el(
					Button,
					{ variant: 'primary', href: 'admin.php?page=cokama-spreadsheet-tables&action=add' },
					__('Create a table', 'cokama-spreadsheet-tables')
				)
			);
		} else if (ServerSideRender) {
			body = el(ServerSideRender, {
				block: 'cokama/table',
				attributes: attributes
			});
		} else {
			body = el('p', null, __('The preview is not available in this editor.', 'cokama-spreadsheet-tables'));
		}

		return el(
			Fragment,
			null,
			sidebar,
			el('div', useBlockProps(), body)
		);
	}

	registerBlockType('cokama/table', {
		attributes: {
			tableId: { type: 'number', default: 0 },
			search: { type: 'string', default: '' },
			sort: { type: 'string', default: '' },
			paging: { type: 'string', default: '' },
			rows: { type: 'number', default: 0 },
			phone: { type: 'string', default: '' },
			columns: { type: 'string', default: '' }
		},
		edit: edit,
		save: function () {
			return null;
		}
	});
})(window.wp);
