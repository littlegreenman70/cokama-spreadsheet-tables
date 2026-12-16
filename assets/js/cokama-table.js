/**
 * Cokama Spreadsheet Tables - sorting, searching and paging.
 *
 * Plain JavaScript, no dependencies. Everything degrades: without this file the
 * full table is visible and the search and pager controls are never shown.
 */
(function () {
	'use strict';

	var __ = window.wp.i18n.__;
	var sprintf = window.wp.i18n.sprintf;
	var strings = window.cokamaStTable || {};

	/**
	 * Documented extension surface for add-ons.
	 *
	 * Add-ons register row filters and ask for a refresh after changing cells.
	 * Kept in one object so nothing else has to be global.
	 */
	var api = window.CokamaST = window.CokamaST || {};
	api.filters = api.filters || [];

	api.addRowFilter = function (root, filter) {
		if (root && typeof filter === 'function') {
			api.filters.push({ root: root, fn: filter });
		}
	};

	api.refresh = function (root) {
		if (root && root.cokamaStTable) {
			root.cokamaStTable.collect();
			root.cokamaStTable.render();
		}
	};

	api.filtered = function (root) {
		var table = root && root.cokamaStTable;
		if (!table || !table.filtered) {
			return [];
		}
		return table.filtered.map(function (row) {
			return parseInt(row.element.getAttribute('data-original-index'), 10);
		});
	};

	function text(value, fallback) {
		return typeof value === 'string' && value ? value : fallback;
	}

	function each(list, callback) {
		Array.prototype.slice.call(list).forEach(callback);
	}

	function create(tag, className, label) {
		var element = document.createElement(tag);
		if (className) {
			element.className = className;
		}
		if (label) {
			element.textContent = label;
		}
		return element;
	}

	function Table(root) {
		this.root = root;
		this.table = root.querySelector('.cokama-st__table');
		this.body = this.table ? this.table.querySelector('tbody') : null;
		this.scroller = root.querySelector('.cokama-st__scroll');
		this.tools = root.querySelector('.cokama-st__tools');
		if (!this.table || !this.body || !this.tools) {
			return;
		}

		this.search = root.getAttribute('data-search') === '1';
		this.sortable = root.getAttribute('data-sort') === '1' && root.getAttribute('data-merges') !== '1';
		this.paging = root.getAttribute('data-paging') === '1';
		this.perPage = parseInt(root.getAttribute('data-per-page'), 10) || 25;
		this.remote = root.getAttribute('data-remote') || '';
		this.total = parseInt(root.getAttribute('data-total'), 10) || 0;
		this.originals = new Map();
		this.rows = [];
		this.page = 1;
		this.pages = 1;
		this.term = '';
		this.sortKey = '';
		this.direction = 1;
		this.timer = null;
		this.filtered = [];

		this.root.cokamaStTable = this;

		this.collect();
		this.buildTools();
		this.bindSort();
		this.watchScroll();
		this.render();
	}

	Table.prototype.collect = function () {
		var self = this;
		this.headerKeys = [];
		each(this.table.querySelectorAll('thead th[data-key]'), function (header) {
			self.headerKeys.push(header.getAttribute('data-key'));
		});
		this.rows = [];
		each(this.body.querySelectorAll('tr'), function (row) {
			var cells = [];
			var values = {};
			each(row.querySelectorAll('td, th'), function (cell, index) {
				self.originals.set(cell, cell.innerHTML);
				var key = self.headerKeys[index] || '';
				var value = cell.getAttribute('data-value');
				if (value === null) {
					value = cell.textContent || '';
				}
				if (key) {
					values[key] = value;
				}
				cells.push({
					cell: cell,
					text: (cell.textContent || '').toLowerCase(),
					value: value
				});
			});
			row.setAttribute('data-original-index', String(self.rows.length));
			self.rows.push({ element: row, cells: cells, values: values });
		});
	};

	Table.prototype.buildTools = function () {
		var self = this;
		var searchWrap;
		var input;

		if (this.search) {
			searchWrap = create('div', 'cokama-st__search');
			input = create('input');
			input.type = 'search';
			input.setAttribute('aria-label', text(strings.searchLabel, __('Search this table', 'cokama-spreadsheet-tables')));
			input.placeholder = text(strings.searchLabel, __('Search this table', 'cokama-spreadsheet-tables'));
			input.addEventListener('input', function () {
				window.clearTimeout(self.timer);
				self.timer = window.setTimeout(function () {
					self.term = input.value.trim().toLowerCase();
					self.page = 1;
					self.render();
				}, 220);
			});
			input.addEventListener('search', function () {
				if (input.value === '') {
					self.term = '';
					self.page = 1;
					self.render();
				}
			});
			searchWrap.appendChild(input);
			this.tools.appendChild(searchWrap);
		}

		this.count = create('span', 'cokama-st__count');
		this.count.setAttribute('role', 'status');
		this.count.setAttribute('aria-live', 'polite');
		this.tools.appendChild(this.count);

		if (this.paging && !this.remote) {
			this.pager = create('div', 'cokama-st__pager');
			this.previous = create('button', '', text(strings.previous, __('Previous page', 'cokama-spreadsheet-tables')));
			this.previous.type = 'button';
			this.next = create('button', '', text(strings.next, __('Next page', 'cokama-spreadsheet-tables')));
			this.next.type = 'button';
			this.pageLabel = create('span', 'cokama-st__page');

			this.previous.addEventListener('click', function () {
				if (self.page > 1) {
					self.page -= 1;
					self.render();
				}
			});
			this.next.addEventListener('click', function () {
				if (self.page < self.pages) {
					self.page += 1;
					self.render();
				}
			});

			this.pager.appendChild(this.previous);
			this.pager.appendChild(this.pageLabel);
			this.pager.appendChild(this.next);
			this.tools.appendChild(this.pager);
		}

		if (this.paging && this.remote) {
			this.pager = create('div', 'cokama-st__pager');
			this.previous = create('button', '', text(strings.previous, __('Previous page', 'cokama-spreadsheet-tables')));
			this.previous.type = 'button';
			this.next = create('button', '', text(strings.next, __('Next page', 'cokama-spreadsheet-tables')));
			this.next.type = 'button';
			this.pageLabel = create('span', 'cokama-st__page');
			this.previous.addEventListener('click', function () {
				if (self.page > 1) {
					self.page -= 1;
					self.loadRemote();
				}
			});
			this.next.addEventListener('click', function () {
				if (self.page < self.pages) {
					self.page += 1;
					self.loadRemote();
				}
			});
			this.pager.appendChild(this.previous);
			this.pager.appendChild(this.pageLabel);
			this.pager.appendChild(this.next);
			this.tools.appendChild(this.pager);
		}

		this.tools.hidden = false;
	};

	Table.prototype.bindSort = function () {
		var self = this;
		if (!this.sortable) {
			return;
		}

		each(this.table.querySelectorAll('th[data-key] .cokama-st__sort'), function (button) {
			button.addEventListener('click', function () {
				var header = button.closest('th');
				var key = header ? header.getAttribute('data-key') : '';
				if (!key) {
					return;
				}
				if (self.sortKey === key) {
					self.direction = self.direction === 1 ? -1 : 1;
				} else {
					self.sortKey = key;
					self.direction = 1;
				}
				self.page = 1;
				if (self.remote) {
					self.loadRemote();
				} else {
					self.render();
				}
			});
		});
	};

	Table.prototype.sortRows = function (rows) {
		if (!this.sortKey) {
			return rows;
		}
		var key = this.sortKey;
		var direction = this.direction;
		return rows.slice().sort(function (left, right) {
			return Table.compare(left.values[key] || '', right.values[key] || '') * direction;
		});
	};

	Table.compare = function (left, right) {
		var leftNumber = parseFloat(left);
		var rightNumber = parseFloat(right);
		var leftIsNumber = left !== '' && !isNaN(leftNumber) && /^-?[\d.,]+$/.test(String(left).replace(/,/g, ''));
		var rightIsNumber = right !== '' && !isNaN(rightNumber) && /^-?[\d.,]+$/.test(String(right).replace(/,/g, ''));
		if (leftIsNumber && rightIsNumber) {
			return leftNumber - rightNumber;
		}
		return String(left).localeCompare(String(right), undefined, { numeric: true, sensitivity: 'base' });
	};

	Table.prototype.render = function () {
		var self = this;
		var visible = this.rows;

		if (this.term) {
			visible = visible.filter(function (row) {
				return row.cells.some(function (cell) {
					return cell.text.indexOf(self.term) !== -1;
				});
			});
		}

		each(api.filters, function (entry) {
			if (entry.root !== self.root) {
				return;
			}
			visible = visible.filter(function (row) {
				return entry.fn(row, self) !== false;
			});
		});

		visible = this.sortRows(visible);
		this.filtered = visible;
		this.matches = visible.length;

		if (this.paging && !this.remote) {
			this.pages = Math.max(1, Math.ceil(visible.length / this.perPage));
			this.page = Math.min(this.page, this.pages);
			var start = (this.page - 1) * this.perPage;
			visible = visible.slice(start, start + this.perPage);
		} else {
			this.pages = 1;
		}

		var shown = new Set(visible.map(function (row) {
			return row.element;
		}));

		this.rows.forEach(function (row) {
			row.element.classList.toggle('cokama-st__row--hidden', !shown.has(row.element));
		});

		if (this.sortKey) {
			var fragment = document.createDocumentFragment();
			visible.forEach(function (row) {
				fragment.appendChild(row.element);
			});
			var emptyRow = this.body.querySelector('.cokama-st__no-results');
			if (emptyRow) {
				this.body.insertBefore(fragment, emptyRow);
			} else {
				this.body.appendChild(fragment);
			}
		}

		this.restore();
		if (this.term) {
			this.highlight(visible);
		}

		this.updateCount();
		this.updateAria();
		this.updatePager();
		this.showEmptyRow(visible.length === 0);

		if (typeof window.CustomEvent === 'function') {
			this.root.dispatchEvent(new CustomEvent('cokama-st:rendered', {
				detail: {
					matches: this.matches,
					page: this.page,
					pages: this.pages,
					shown: visible.length
				}
			}));
		}
	};

	Table.prototype.restore = function () {
		this.originals.forEach(function (html, cell) {
			if (cell.innerHTML !== html) {
				cell.innerHTML = html;
			}
		});
		this.rows.forEach(function (row) {
			row.cells.forEach(function (entry) {
				entry.text = (entry.cell.textContent || '').toLowerCase();
			});
		});
	};

	Table.prototype.highlight = function (rows) {
		var term = this.term;
		rows.forEach(function (row) {
			row.cells.forEach(function (entry) {
				if (entry.text.indexOf(term) === -1) {
					return;
				}
				var walker = document.createTreeWalker(entry.cell, NodeFilter.SHOW_TEXT, null);
				var nodes = [];
				while (walker.nextNode()) {
					nodes.push(walker.currentNode);
				}
				nodes.forEach(function (node) {
					var index = node.nodeValue.toLowerCase().indexOf(term);
					if (index === -1) {
						return;
					}
					var range = document.createRange();
					range.setStart(node, index);
					range.setEnd(node, index + term.length);
					var mark = document.createElement('mark');
					try {
						range.surroundContents(mark);
					} catch (error) {
						// A range that crosses element boundaries is left unhighlighted.
					}
				});
			});
		});
	};

	Table.prototype.updateCount = function () {
		if (!this.count) {
			return;
		}
		var total = this.matches === undefined ? this.rows.length : this.matches;
		if (total === 0) {
			this.count.textContent = '';
			return;
		}
		if (total === 1) {
			this.count.textContent = text(strings.oneRow, __('1 row', 'cokama-spreadsheet-tables'));
			return;
		}
		var template = text(strings.rows, __('%s rows', 'cokama-spreadsheet-tables'));
		this.count.textContent = template.replace('%s', String(total));
	};

	Table.prototype.updateAria = function () {
		var self = this;
		each(this.table.querySelectorAll('th[aria-sort]'), function (header) {
			header.setAttribute('aria-sort', header.getAttribute('data-key') === self.sortKey ? (self.direction === 1 ? 'ascending' : 'descending') : 'none');
		});
	};

	Table.prototype.updatePager = function () {
		if (!this.pager) {
			return;
		}
		var template = text(strings.page, __('Page {page} of {pages}', 'cokama-spreadsheet-tables'));
		this.pageLabel.textContent = template.replace('{page}', String(this.page)).replace('{pages}', String(this.pages));
		this.previous.disabled = this.page <= 1;
		this.next.disabled = this.page >= this.pages;

		// A single page needs no Previous / Page 1 of 1 / Next furniture. The row
		// count stays visible either way.
		var single = this.pages <= 1;
		this.pager.hidden = single;
		this.pager.setAttribute('aria-hidden', single ? 'true' : 'false');
	};

	Table.prototype.showEmptyRow = function (empty) {
		var row = this.body.querySelector('.cokama-st__no-results');
		if (empty) {
			if (!row) {
				row = create('tr', 'cokama-st__no-results');
				var cell = create('td', '', text(strings.noResults, __('No rows match that search.', 'cokama-spreadsheet-tables')));
				cell.colSpan = this.table.querySelectorAll('thead th').length || 1;
				row.appendChild(cell);
				this.body.appendChild(row);
			}
			row.hidden = false;
			return;
		}
		if (row) {
			row.hidden = true;
		}
	};

	Table.prototype.loadRemote = function () {
		var self = this;
		if (!this.remote || typeof window.fetch !== 'function') {
			return;
		}

		var url = new URL(this.remote, window.location.origin);
		url.searchParams.set('page', String(this.page));
		url.searchParams.set('per_page', String(this.perPage));
		url.searchParams.set('search', this.term);
		url.searchParams.set('sort', this.sortKey);
		url.searchParams.set('dir', this.direction === 1 ? 'asc' : 'desc');

		if (this.count) {
			this.count.textContent = '';
		}

		window.fetch(url.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error('bad response');
				}
				return response.json();
			})
			.then(function (payload) {
				self.body.innerHTML = payload.html || '';
				self.matches = payload.total || 0;
				self.pages = payload.pages || 1;
				self.page = payload.page || 1;
				self.originals = new Map();
				self.collect();
				self.updateCount();
				self.updateAria();
				self.updatePager();
				self.showEmptyRow(self.matches === 0);
			})
			.catch(function () {
				if (self.count) {
					self.count.textContent = text(strings.error, __('That page could not be loaded. Please try again.', 'cokama-spreadsheet-tables'));
				}
			});
	};

	Table.prototype.watchScroll = function () {
		var self = this;
		if (!this.scroller) {
			return;
		}

		function measure() {
			var scrollable = self.scroller.scrollWidth > self.scroller.clientWidth + 4;
			self.scroller.setAttribute('data-scrollable', scrollable ? '1' : '0');
		}

		measure();
		window.addEventListener('resize', measure);
	};

	function start() {
		var roots = document.querySelectorAll('.cokama-st');
		each(roots, function (root) {
			if (!root.getAttribute('data-ready')) {
				root.setAttribute('data-ready', '1');
				new Table(root);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}

	window.cokamaStInit = start;
})();
