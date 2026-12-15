/**
 * Cokama Spreadsheet Tables - the Add table wizard.
 *
 * Four steps on one screen. Steps 1 to 3 talk to WordPress over AJAX; the
 * wizard works with JavaScript off only as far as the server-rendered form
 * (the free plugin asks people to enable it for the picker).
 */
(function () {
	'use strict';

	var __ = window.wp.i18n.__;
	var sprintf = window.wp.i18n.sprintf;
	var cfg = window.cokamaStWizard || {};
	var root = document.getElementById('cokama-st-wizard');
	if (!root) {
		return;
	}

	var sections = root.querySelectorAll('.cokama-st-step');
	var chips = root.querySelectorAll('.cokama-st-steps__item');
	var errors = document.getElementById('cokama-st-errors');
	var columnsBox = document.getElementById('cokama-st-columns');
	var totalBox = document.getElementById('cokama-st-total');
	var titleInput = document.getElementById('cokama-st-title');
	var previewTwo = document.getElementById('cokama-st-preview-2');
	var previewThree = document.getElementById('cokama-st-preview-3');
	var spinner = root.querySelector('.cokama-st-spinner');
	var state = {
		preview: null,
		columns: [],
		rows: [],
		headerRows: 1,
		tableId: 0,
		file: null,
		source: { path: '', name: '', url: '', type: 'file' },
		settings: copy(cfg.defaults || {})
	};

	function copy(value) {
		return JSON.parse(JSON.stringify(value));
	}

	function str(key) {
		return (cfg.strings && cfg.strings[key]) || '';
	}

	function find(selector) {
		return root.querySelector(selector);
	}

	function all(selector) {
		return Array.prototype.slice.call(root.querySelectorAll(selector));
	}

	function checkedValue(name, fallback) {
		var input = root.querySelector('input[name="' + name + '"]:checked');
		return input ? input.value : fallback;
	}

	function checkbox(id) {
		var input = document.getElementById(id);
		return !!(input && input.checked);
	}

	function currentDevice() {
		var active = root.querySelector('.cokama-st-device.is-active');
		return active ? active.getAttribute('data-device') : 'desktop';
	}

	function showError(message) {
		if (!errors) {
			return;
		}
		errors.textContent = message || str('error') || __('Something went wrong. Please try again.', 'cokama-spreadsheet-tables');
		errors.hidden = false;
		errors.focus();
	}

	function clearError() {
		if (errors) {
			errors.textContent = '';
			errors.hidden = true;
		}
	}

	function busy(on, message) {
		if (spinner) {
			spinner.hidden = !on;
			if (on && message) {
				spinner.textContent = message;
			}
		}
		all('.cokama-st-next').forEach(function (button) {
			button.disabled = on;
		});
		all('.cokama-st-back').forEach(function (button) {
			button.disabled = on;
		});
	}

	function show(step) {
		Array.prototype.forEach.call(sections, function (section) {
			section.hidden = String(step) !== section.getAttribute('data-step');
		});

		Array.prototype.forEach.call(chips, function (chip) {
			var number = parseInt(chip.getAttribute('data-step'), 10);
			chip.classList.toggle('is-active', number === step);
			chip.classList.toggle('is-complete', number < step);
			if (number === step) {
				chip.setAttribute('aria-current', 'step');
			} else {
				chip.removeAttribute('aria-current');
			}
		});

		var current = root.querySelector('.cokama-st-step[data-step="' + step + '"]');
		if (current) {
			var heading = current.querySelector('h2');
			if (heading) {
				heading.setAttribute('tabindex', '-1');
				heading.focus();
			}
			window.scrollTo({ top: 0, behavior: 'smooth' });
		}
	}

	function request(url, data) {
		return window.fetch(url, {
			method: 'POST',
			body: data,
			credentials: 'same-origin'
		}).then(function (response) {
			return response.json().then(function (payload) {
				if (!payload || !payload.success) {
					var message = payload && payload.data && payload.data.message ? payload.data.message : str('error');
					throw new Error(message);
				}
				return payload.data || {};
			});
		});
	}

	function formData() {
		var data = new FormData();
		data.append('action', 'cokama_st_preview');
		data.append('nonce', cfg.nonce || '');
		data.append('keep_styles', keepLook() ? '1' : '0');
		data.append('range', (document.getElementById('cokama-st-range') || {}).value || '');
		data.append('sheet', (document.getElementById('cokama-st-sheet') || {}).value || '');
		data.append('header_rows', String(headerSelect()));
		return data;
	}

	function keepLook() {
		var input = document.getElementById('cokama-st-keep-look');
		return !!(input && input.checked);
	}

	function headerSelect() {
		var input = document.getElementById('cokama-st-header-rows');
		return input ? parseInt(input.value, 10) : 1;
	}

	function readColumns() {
		var output = [];
		all('.cokama-st-column').forEach(function (row) {
			var key = row.getAttribute('data-key');
			var label = row.querySelector('.cokama-st-column__label');
			var type = row.querySelector('.cokama-st-column__type');
			var show = row.querySelector('.cokama-st-column__show');
			output.push({
				key: key,
				label: label ? label.value.trim() || key : key,
				type: type ? type.value : 'text',
				hidden: !(show && show.checked),
				width: null
			});
		});
		return output;
	}

	function normaliseColumns(columns) {
		return (columns || []).map(function (column) {
			return {
				key: String(column.key || ''),
				label: String(column.label || column.key || ''),
				type: String(column.type || 'text'),
				hidden: !!column.hidden,
				width: column.width === undefined ? null : column.width
			};
		});
	}

	function mergeColumns(fresh) {
		var previous = {};
		readColumns().forEach(function (column) {
			previous[column.key] = column;
		});
		return normaliseColumns(fresh).map(function (column) {
			if (previous[column.key]) {
				column.label = previous[column.key].label;
				column.type = previous[column.key].type;
				column.hidden = previous[column.key].hidden;
			}
			return column;
		});
	}

	function adoptPreview(payload, keepEdits) {
		state.preview = payload;
		state.rows = payload.rows || [];
		state.headerRows = typeof payload.header_rows === 'number' ? payload.header_rows : 1;
		state.columns = keepEdits ? mergeColumns(payload.columns) : normaliseColumns(payload.columns);
		state.file = null;
		state.source = {
			path: payload.path || '',
			name: payload.name || '',
			url: payload.url || '',
			type: payload.source === 'url' || payload.url ? 'url' : 'file'
		};
		renderSheets(payload.sheets || [], (payload.source && payload.source.sheet) || '');
		if (titleInput && !titleInput.value.trim()) {
			titleInput.value = defaultTitle();
		}
		renderColumns();
		renderPreview();
	}

	function defaultTitle() {
		if (state.source.name) {
			return state.source.name.replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ');
		}
		if (state.source.url) {
			try {
				var url = new URL(state.source.url);
				var file = url.pathname.split('/').filter(Boolean).pop() || url.hostname;
				return file.replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ');
			} catch (error) {
				return 'Table';
			}
		}
		return 'Table';
	}

	function renderSheets(sheets, selected) {
		var wrap = root.querySelector('.cokama-st-sheet-wrap');
		var select = document.getElementById('cokama-st-sheet');
		if (!wrap || !select) {
			return;
		}
		select.textContent = '';
		if (!sheets.length || sheets.length < 2) {
			wrap.hidden = true;
			return;
		}
		sheets.forEach(function (sheet) {
			var name = typeof sheet === 'string' ? sheet : String(sheet.name || sheet.title || '');
			if (!name) {
				return;
			}
			var option = document.createElement('option');
			option.value = name;
			option.textContent = name;
			if (name === String(selected)) {
				option.selected = true;
			}
			select.appendChild(option);
		});
		wrap.hidden = false;
	}

	function renderColumns() {
		if (!columnsBox) {
			return;
		}
		columnsBox.textContent = '';

		state.columns.forEach(function (column, index) {
			var row = document.createElement('div');
			row.className = 'cokama-st-column';
			row.setAttribute('data-key', column.key);

			var label = document.createElement('label');
			label.className = 'cokama-st-column__name';
			var span = document.createElement('span');
			span.className = 'screen-reader-text';
			span.textContent = str('rename');
			label.appendChild(span);
			var input = document.createElement('input');
			input.type = 'text';
			input.className = 'cokama-st-column__label';
			input.value = column.label;
			label.appendChild(input);

			var type = document.createElement('select');
			type.className = 'cokama-st-column__type';
			type.setAttribute('aria-label', str('type'));
			(cfg.types || []).forEach(function (choice) {
				var option = document.createElement('option');
				option.value = choice.id;
				option.textContent = choice.label;
				option.selected = choice.id === column.type;
				type.appendChild(option);
			});

			var show = document.createElement('label');
			show.className = 'cokama-st-column__toggle';
			var box = document.createElement('input');
			box.type = 'checkbox';
			box.className = 'cokama-st-column__show';
			box.checked = !column.hidden;
			box.addEventListener('change', function () {
				column.hidden = !box.checked;
				renderPreview();
			});
			show.appendChild(box);
			show.appendChild(document.createTextNode(' ' + str('show')));

			var up = document.createElement('button');
			up.type = 'button';
			up.className = 'button-link';
			up.textContent = '↑';
			up.setAttribute('aria-label', str('moveUp') + ' ' + column.label);
			up.disabled = index === 0;

			var down = document.createElement('button');
			down.type = 'button';
			down.className = 'button-link';
			down.textContent = '↓';
			down.setAttribute('aria-label', str('moveDown') + ' ' + column.label);
			down.disabled = index === state.columns.length - 1;

			var move = function (delta) {
				state.columns = readColumns();
				var target = index + delta;
				if (target < 0 || target >= state.columns.length) {
					return;
				}
				var moved = state.columns.splice(index, 1)[0];
				state.columns.splice(target, 0, moved);
				renderColumns();
				renderPreview();
			};

			up.addEventListener('click', function () {
				move(-1);
			});
			down.addEventListener('click', function () {
				move(1);
			});

			input.addEventListener('change', function () {
				state.columns = readColumns();
				renderPreview();
			});
			type.addEventListener('change', function () {
				state.columns = readColumns();
				renderPreview();
			});

			row.appendChild(label);
			row.appendChild(type);
			row.appendChild(show);
			row.appendChild(up);
			row.appendChild(down);
			columnsBox.appendChild(row);
		});

		renderHideList();
	}

	function renderHideList() {
		var list = document.getElementById('cokama-st-hide-list');
		var wrap = document.getElementById('cokama-st-hide-columns');
		if (!list) {
			return;
		}
		var telephone = checkedValue('cokama-st-phone', 'scroll');
		if (wrap) {
			wrap.hidden = telephone !== 'hide';
		}
		if (telephone !== 'hide') {
			return;
		}
		var chosen = (state.settings.phone_hide || []).map(String);
		list.textContent = '';
		state.columns.forEach(function (column) {
			var label = document.createElement('label');
			label.className = 'cokama-st-toggle';
			var box = document.createElement('input');
			box.type = 'checkbox';
			box.value = column.key;
			box.checked = chosen.indexOf(column.key) !== -1;
			label.appendChild(box);
			label.appendChild(document.createTextNode(' ' + column.label));
			list.appendChild(label);
		});
	}

	function visibleColumns() {
		var columns = state.columns.length ? state.columns : normaliseColumns(state.settings.columns);
		return columns.filter(function (column) {
			return !column.hidden;
		});
	}

	function buildPreviewTable() {
		var columns = visibleColumns();
		var wrap = document.createElement('div');
		var table = document.createElement('table');
		table.className = 'cokama-st__table';
		var caption = document.createElement('caption');
		caption.className = 'cokama-st__caption';
		caption.textContent = (titleInput && titleInput.value.trim()) || __('Table', 'cokama-spreadsheet-tables');
		table.appendChild(caption);

		if (state.headerRows > 0) {
			var thead = document.createElement('thead');
			var headRow = document.createElement('tr');
			columns.forEach(function (column) {
				var th = document.createElement('th');
				th.scope = 'col';
				th.textContent = column.label;
				headRow.appendChild(th);
			});
			thead.appendChild(headRow);
			table.appendChild(thead);
		}

		var tbody = document.createElement('tbody');
		state.rows.slice(0, 10).forEach(function (row) {
			var tr = document.createElement('tr');
			tr.className = 'cokama-st__row';
			columns.forEach(function (column) {
				var index = state.columns.indexOf(column);
				var td = document.createElement('td');
				td.setAttribute('data-label', column.label);
				td.textContent = row[index] === undefined ? '' : String(row[index]);
				tr.appendChild(td);
			});
			tbody.appendChild(tr);
		});
		table.appendChild(tbody);
		wrap.appendChild(table);
		return wrap;
	}

	function accent() {
		var input = document.getElementById('cokama-st-accent');
		return input && input.value ? input.value : (state.settings.accent || '#2271b1');
	}

	function readable(hex) {
		return contrast(hex, '#ffffff') >= 4.5 ? '#ffffff' : '#1d2327';
	}

	function themeVars(preset) {
		var themes = cfg.themes || {};
		return themes[preset] || null;
	}

	function applyThemeVars(node, preset) {
		var tokens = themeVars(preset);
		if (!tokens) {
			node.style.setProperty('--cst-accent', accent());
			return;
		}
		var colour = accent();
		var text = tokens.text || '#1d2327';
		Object.keys(tokens).forEach(function (key) {
			var value = tokens[key];
			if (value === 'accent') {
				value = colour;
			} else if (value === 'accent-text') {
				value = readable(colour);
			} else if (value === 'text' && key !== 'text') {
				value = text;
			}
			if (value !== '') {
				node.style.setProperty('--cst-' + key, value);
			}
		});
		node.style.setProperty('--cst-accent', colour);
	}

	function deviceClass() {
		return 'cokama-st-preview--' + currentDevice();
	}

	function renderPreview() {
		var preset = checkedValue('cokama-st-preset', state.settings.preset || 'keep');
		var telephone = checkedValue('cokama-st-phone', state.settings.phone || 'scroll');
		var classes = [
			'cokama-st',
			'cokama-st--preset-' + preset,
			'cokama-st--phone-' + telephone
		];
		if (checkbox('cokama-st-sticky-header')) {
			classes.push('cokama-st--sticky-header');
		}
		if (checkbox('cokama-st-sticky-first')) {
			classes.push('cokama-st--sticky-first');
		}
		if (checkbox('cokama-st-borders')) {
			classes.push('cokama-st--bordered');
		}

		[previewTwo, previewThree].forEach(function (host) {
			if (!host) {
				return;
			}
			host.textContent = '';
			var shell = document.createElement('div');
			shell.className = 'cokama-st-preview__shell';
			var wrapper = document.createElement('div');
			wrapper.className = classes.join(' ');
			applyThemeVars(wrapper, preset);
			wrapper.appendChild(buildPreviewTable());
			shell.appendChild(wrapper);
			if (checkbox('cokama-st-updated')) {
				var updated = document.createElement('p');
				updated.className = 'cokama-st__updated';
				updated.textContent = __('Last updated today', 'cokama-spreadsheet-tables');
				shell.appendChild(updated);
			}
			host.appendChild(shell);
		});

		if (previewThree) {
			previewThree.className = 'cokama-st-preview ' + deviceClass();
		}

		if (totalBox) {
			var total = state.preview && typeof state.preview.total_rows === 'number' ? state.preview.total_rows : state.rows.length;
			var shown = Math.min(state.rows.length, 20);
			/* translators: 1: rows shown, 2: total rows. */
			totalBox.textContent = sprintf(__('%1$d of %2$d rows shown in this preview.', 'cokama-spreadsheet-tables'), shown, total);
		}

		checkContrast();
		renderHideList();
	}

	function luminance(hex) {
		var value = String(hex).replace('#', '');
		if (value.length === 3) {
			value = value.split('').map(function (part) {
				return part + part;
			}).join('');
		}
		var parts = [0, 2, 4].map(function (offset) {
			var channel = parseInt(value.substr(offset, 2), 16) / 255;
			return channel <= 0.03928 ? channel / 12.92 : Math.pow((channel + 0.055) / 1.055, 2.4);
		});
		return 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
	}

	function contrast(first, second) {
		var a = luminance(first);
		var b = luminance(second);
		var lighter = Math.max(a, b);
		var darker = Math.min(a, b);
		return (lighter + 0.05) / (darker + 0.05);
	}

	function checkContrast() {
		var output = document.getElementById('cokama-st-contrast');
		if (!output) {
			return;
		}
		var preset = checkedValue('cokama-st-preset', state.settings.preset || 'keep');
		var tokens = themeVars(preset) || { bg: '#ffffff' };
		var background = tokens.bg && tokens.bg !== 'transparent' ? tokens.bg : '#ffffff';
		var ratio = contrast(accent(), background);
		if (ratio >= 4.5) {
			output.textContent = '';
			output.classList.remove('is-warning');
			return;
		}
		output.textContent = str('contrast');
		output.classList.add('is-warning');
	}

	function collect() {
		var settings = copy(state.settings);
		settings.columns = readColumns();
		settings.header_rows = state.headerRows;
		settings.preset = checkedValue('cokama-st-preset', settings.preset || 'keep');
		settings.phone = checkedValue('cokama-st-phone', settings.phone || 'scroll');
		settings.accent = accent();
		settings.sticky_header = checkbox('cokama-st-sticky-header');
		settings.sticky_first = checkbox('cokama-st-sticky-first');
		settings.borders = checkbox('cokama-st-borders');
		settings.sort = checkbox('cokama-st-sort');
		settings.search = checkbox('cokama-st-search');
		settings.paging = checkbox('cokama-st-paging');
		settings.show_updated = checkbox('cokama-st-updated');
		var rows = parseInt((document.getElementById('cokama-st-rows') || {}).value, 10);
		settings.rows_per_page = isNaN(rows) ? 25 : Math.max(5, Math.min(500, rows));
		settings.phone_hide = Array.prototype.slice.call(all('#cokama-st-hide-list input:checked')).map(function (input) {
			return input.value;
		});
		settings.keep_styles = keepLook();
		return settings;
	}

	function save() {
		clearError();
		var settings = collect();
		if (!settings.columns.length) {
			showError(str('noColumns'));
			return;
		}
		if (!settings.columns.some(function (column) {
			return !column.hidden;
		})) {
			showError(str('noColumns'));
			return;
		}

		var editing = cfg.mode === 'edit' && state.tableId > 0;
		var data = new FormData();
		data.append('action', editing ? 'cokama_st_update' : 'cokama_st_create');
		data.append('nonce', cfg.nonce || '');
		data.append('title', titleInput ? titleInput.value : '');
		data.append('settings', btoa(unescape(encodeURIComponent(JSON.stringify(settings)))));
		data.append('source', state.source.type === 'url' ? 'url' : 'file');
		data.append('range', (document.getElementById('cokama-st-range') || {}).value || '');
		data.append('sheet', (document.getElementById('cokama-st-sheet') || {}).value || '');
		if (editing) {
			data.append('table', String(state.tableId));
		}
		if (state.source.type === 'url') {
			data.append('url', state.source.url);
		} else {
			data.append('path', state.source.path);
			data.append('name', state.source.name);
		}

		busy(true, str('saving'));
		request(cfg.ajaxUrl, data)
			.then(function (payload) {
				busy(false);
				state.tableId = payload.id || state.tableId;
				var code = document.getElementById('cokama-st-done-shortcode');
				var copyButton = root.querySelector('.cokama-st-copy');
				if (code) {
					code.textContent = payload.shortcode || '';
				}
				if (copyButton) {
					copyButton.setAttribute('data-copy', payload.shortcode || '');
				}
				var link = root.querySelector('.cokama-st-edit-settings');
				if (link) {
					link.href = payload.editUrl || '#';
				}
				show(4);
			})
			.catch(function (error) {
				busy(false);
				showError(error.message);
			});
	}

	function preview() {
		clearError();
		var telephone = root.querySelector('input[name="cokama-st-source"]:checked');
		var source = telephone ? telephone.value : 'file';

		if (source === 'url' && !state.source.url) {
			var urlInput = document.getElementById('cokama-st-url');
			state.source.url = urlInput ? urlInput.value.trim() : '';
			if (!state.source.url) {
				showError(str('noUrl'));
				return;
			}
		}
		if (source === 'file' && !state.file && !state.source.path) {
			showError(str('noFile'));
			return;
		}

		var data = formData();
		if (state.file && source === 'file') {
			data.append('file', state.file);
		} else if (state.source.path) {
			data.append('path', state.source.path);
			data.append('name', state.source.name);
			data.append('url', state.source.url);
		} else {
			data.append('url', state.source.url);
		}

		busy(true, str('reading'));
		request(cfg.ajaxUrl, data)
			.then(function (payload) {
				busy(false);
				adoptPreview(payload, false);
				show(2);
			})
			.catch(function (error) {
				busy(false);
				showError(error.message);
			});
	}

	function refresh() {
		if (!state.source.path && !state.source.url) {
			return;
		}
		clearError();
		var data = formData();
		if (state.source.path) {
			data.append('path', state.source.path);
			data.append('name', state.source.name);
		} else {
			data.append('url', state.source.url);
		}

		busy(true, str('reading'));
		request(cfg.ajaxUrl, data)
			.then(function (payload) {
				busy(false);
				adoptPreview(payload, true);
			})
			.catch(function (error) {
				busy(false);
				showError(error.message);
			});
	}

	function bind() {
		var drops = all('input[name="cokama-st-source"]');
		drops.forEach(function (radio) {
			radio.addEventListener('change', function () {
				var fileBox = root.querySelector('.cokama-st-drop');
				var urlBox = root.querySelector('.cokama-st-url');
				var isUrl = radio.value === 'url' && radio.checked;
				if (urlBox) {
					urlBox.hidden = !isUrl;
				}
				if (fileBox) {
					fileBox.hidden = isUrl;
				}
			});
		});

		var input = document.getElementById('cokama-st-file');
		var drop = document.getElementById('cokama-st-drop');
		var name = root.querySelector('.cokama-st-drop__name');

		var take = function (file) {
			if (!file) {
				return;
			}
			if (file.size > 10 * 1024 * 1024) {
				showError(__('That file is larger than 10 MB. Remove some rows and try again.', 'cokama-spreadsheet-tables'));
				return;
			}
			if (!/\.(xlsx|xls|ods|csv|json)$/i.test(file.name)) {
				showError(__('Use an XLSX, XLS, ODS, CSV or JSON file.', 'cokama-spreadsheet-tables'));
				return;
			}
			clearError();
			state.file = file;
			state.source.path = '';
			state.source.url = '';
			if (name) {
				name.textContent = file.name;
			}
			if (drop) {
				drop.classList.add('has-file');
			}
		};

		if (input) {
			input.addEventListener('change', function () {
				take(input.files && input.files[0]);
			});
		}

		if (drop) {
			['dragenter', 'dragover'].forEach(function (event) {
				drop.addEventListener(event, function (evt) {
					evt.preventDefault();
					drop.classList.add('is-dragging');
				});
			});
			['dragleave', 'drop'].forEach(function (event) {
				drop.addEventListener(event, function (evt) {
					evt.preventDefault();
					drop.classList.remove('is-dragging');
				});
			});
			drop.addEventListener('drop', function (evt) {
				var files = evt.dataTransfer && evt.dataTransfer.files;
				take(files && files[0]);
			});
		}

		all('.cokama-st-next').forEach(function (button) {
			button.addEventListener('click', function () {
				var next = parseInt(button.getAttribute('data-next'), 10);
				if (next === 2) {
					preview();
					return;
				}
				if (next === 3) {
					if (!readColumns().some(function (column) {
						return !column.hidden;
					})) {
						showError(str('noColumns'));
						return;
					}
					clearError();
					renderPreview();
					show(3);
					return;
				}
				if (next === 4) {
					save();
				}
			});
		});

		all('.cokama-st-back').forEach(function (button) {
			button.addEventListener('click', function () {
				show(parseInt(button.getAttribute('data-back'), 10));
			});
		});

		['cokama-st-preset', 'cokama-st-phone', 'cokama-st-sticky-header', 'cokama-st-sticky-first', 'cokama-st-borders', 'cokama-st-updated'].forEach(function (name) {
			all('input[name="' + name + '"], #' + name).forEach(function (input) {
				input.addEventListener('change', renderPreview);
			});
		});

		all('.cokama-st-device').forEach(function (button) {
			button.addEventListener('click', function () {
				all('.cokama-st-device').forEach(function (other) {
					other.classList.toggle('is-active', other === button);
				});
				if (previewThree) {
					previewThree.className = 'cokama-st-preview ' + deviceClass();
				}
			});
		});

		var accentInput = document.getElementById('cokama-st-accent');
		if (accentInput) {
			accentInput.addEventListener('input', renderPreview);
		}

		if (titleInput) {
			titleInput.addEventListener('input', renderPreview);
		}

		var sheet = document.getElementById('cokama-st-sheet');
		if (sheet) {
			sheet.addEventListener('change', refresh);
		}

		var header = document.getElementById('cokama-st-header-rows');
		if (header) {
			header.addEventListener('change', function () {
				state.headerRows = headerSelect();
				if (state.source.path || state.source.url) {
					refresh();
				} else {
					renderPreview();
				}
			});
		}

		var range = document.getElementById('cokama-st-range');
		if (range) {
			range.addEventListener('change', function () {
				if (state.source.path || state.source.url) {
					refresh();
				}
			});
		}
	}

	function begin() {
		if (cfg.mode === 'edit' && cfg.initial) {
			var initial = cfg.initial;
			state.tableId = initial.tableId || 0;
			state.settings = Object.assign({}, cfg.defaults || {}, initial.settings || {});
			state.rows = initial.rows || [];
			state.headerRows = initial.header_rows || 1;
			state.columns = normaliseColumns(initial.columns);
			state.preview = initial;
			if (titleInput) {
				titleInput.value = initial.title || '';
			}
			var accentInput = document.getElementById('cokama-st-accent');
			if (accentInput && state.settings.accent) {
				accentInput.value = state.settings.accent;
			}
			var link = root.querySelector('.cokama-st-edit-settings');
			if (link) {
				link.href = cfg.listUrl + '&action=edit&table=' + String(state.tableId);
			}
			renderColumns();
			renderPreview();
			show(2);
		} else {
			show(1);
		}
	}

	bind();
	begin();
})();
