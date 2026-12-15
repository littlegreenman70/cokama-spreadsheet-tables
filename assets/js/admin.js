/**
 * Cokama Spreadsheet Tables - admin screen behaviour.
 *
 * Copy buttons, the dismissible Get Pro line and delete confirmation. Nothing
 * here is needed for the plugin to work.
 */
(function () {
	'use strict';

	var __ = window.wp.i18n.__;
	var cfg = window.cokamaStAdmin || {};

	function copyText(value) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(value);
		}
		return new Promise(function (resolve, reject) {
			var area = document.createElement('textarea');
			area.value = value;
			area.setAttribute('readonly', 'readonly');
			area.style.position = 'fixed';
			area.style.left = '-9999px';
			document.body.appendChild(area);
			area.select();
			try {
				document.execCommand('copy');
				resolve();
			} catch (error) {
				reject(error);
			} finally {
				document.body.removeChild(area);
			}
		});
	}

	function bindCopy() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest('.cokama-st-copy');
			if (!button) {
				return;
			}
			event.preventDefault();
			var value = button.getAttribute('data-copy');
			if (!value) {
				var code = button.parentNode.querySelector('code');
				value = code ? code.textContent : '';
			}
			if (!value) {
				return;
			}
			var original = button.textContent;
			copyText(value).then(function () {
				button.textContent = cfg.copied || __('Copied', 'cokama-spreadsheet-tables');
				window.setTimeout(function () {
					button.textContent = original;
				}, 1600);
			}).catch(function () {
				button.textContent = cfg.error || __('Copy failed', 'cokama-spreadsheet-tables');
			});
		});
	}

	function bindDismiss() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest('.cokama-st-pro__dismiss');
			if (!button) {
				return;
			}
			event.preventDefault();
			var line = button.closest('.cokama-st-pro');
			if (line) {
				line.remove();
			}
			if (!cfg.ajaxUrl || !cfg.proNonce) {
				return;
			}
			var data = new FormData();
			data.append('action', 'cokama_st_dismiss_pro');
			data.append('nonce', cfg.proNonce);
			window.fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' }).catch(function () {
				// Dismissal is cosmetic; a failed request just means it comes back next time.
			});
		});
	}

	function bindDelete() {
		document.addEventListener('click', function (event) {
			var link = event.target.closest('.cokama-st-delete');
			if (!link) {
				return;
			}
			var message = link.getAttribute('data-confirm') || __('Delete this table?', 'cokama-spreadsheet-tables');
			if (!window.confirm(message)) {
				event.preventDefault();
			}
		});
	}

	bindCopy();
	bindDismiss();
	bindDelete();
})();
