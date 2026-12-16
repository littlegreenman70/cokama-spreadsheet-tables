'use strict';

const path = require('path');
const { wp, captureGerman } = require('./helpers/german');

(async () => {
	const fixture = path.join(__dirname, '..', 'fixtures', 'sortable.csv');
	const out = wp(['eval-file', path.join(__dirname, 'helpers', 'make-tables.php')], {
		env: Object.assign({}, process.env, {
			COKAMA_CAPTURE_TABLES: JSON.stringify([
				{
					title: 'German demo table',
					file: fixture,
					settings: { search: true, sort: true, paging: true },
				},
			]),
		}),
	});
	const tableId = Number(JSON.parse(out)[0]);
	const content = '[cokama_table id="' + tableId + '" search="1" sort="1" paging="1"]';
	const existing = wp(['post', 'list', '--post_type=page', '--name=cokama-german-table', '--field=ID', '--format=ids']);
	let pageId;
	if (existing) {
		pageId = Number(existing.split(/\s+/)[0]);
		wp(['post', 'update', String(pageId), '--post_content=' + content, '--post_status=publish']);
	} else {
		pageId = Number(wp([
			'post', 'create', '--post_type=page', '--post_status=publish',
			'--post_title=German demo table', '--post_name=cokama-german-table',
			'--post_content=' + content, '--porcelain',
		]));
	}
	const pageUrl = wp(['eval', 'echo get_permalink(' + pageId + ');']);
	await captureGerman({
		domain: 'cokama-spreadsheet-tables',
		auth: path.join(__dirname, '.auth', 'state.json'),
		outDir: path.join(__dirname, '..', '..', 'docs', 'screenshots'),
		adminPath: '/wp-admin/admin.php?page=cokama-spreadsheet-tables',
		adminWait: '.cokama-st-list',
		adminFile: '15-german-admin.png',
		frontPath: pageUrl,
		frontWait: '#cokama-table-' + tableId,
		frontFile: '16-german-frontend.png',
	});
})().catch((error) => {
	console.error(error.message);
	process.exit(1);
});
