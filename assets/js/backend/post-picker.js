/**
 * Shared post picker: the Redirects target picker and the llms.txt "Leave a page out" picker.
 *
 * window.sfxPostPicker(o) loads the entries of the chosen type (o.type) into a native
 * <select> (o.results). A search box (o.query, inside o.filter) appears when the list is
 * longer than o.cfg.searchThreshold, was cut, or failed to load; an empty box lists the
 * type's entries, typed text narrows them (debounced, Enter searches at once; nothing is searched
 * while an input method composes). Entries go
 * in via textContent, never innerHTML, and an answer counts only if it answers the latest
 * request. o.entry(item) turns one answer item into {value, text, disabled} or null.
 * Returns {load, reset, cancel}; the caller wires the type select and the result select.
 */
(function () {
	'use strict';

	window.sfxPostPicker = function (o) {
		var cfg = o.cfg;
		// wp_localize_script() sends numbers as strings.
		var threshold = parseInt(cfg.searchThreshold, 10);
		if (isNaN(threshold)) {
			threshold = 20;
		}
		var timer = 0;
		var latest = 0;

		function option(value, text) {
			var el = document.createElement('option');
			el.value = value;
			el.textContent = text;
			return el;
		}

		function message(text) {
			o.results.textContent = '';
			o.results.appendChild(option('', text));
		}

		function render(items, more) {
			// The search box only earns its place on a long list; once someone has
			// typed, it stays so the text can be changed back.
			if (more || items.length > threshold || o.query.value.trim() !== '') {
				o.filter.hidden = false;
			}
			if (items.length === 0 && !more) {
				message(cfg.i18n.noResults);
				return;
			}
			o.results.textContent = '';
			o.results.appendChild(option('', cfg.i18n.choose));
			items.forEach(function (item) {
				var entry = item ? o.entry(item) : null;
				if (entry) {
					var el = option(entry.value, entry.text);
					el.disabled = entry.disabled === true;
					o.results.appendChild(el);
				}
			});
			if (more) {
				var hint = option('', cfg.i18n.more);
				hint.disabled = true;
				o.results.appendChild(hint);
			}
		}

		// Drops a waiting search and any answer still in flight.
		function cancel() {
			window.clearTimeout(timer);
			latest++;
			o.results.textContent = '';
		}

		function load() {
			window.clearTimeout(timer);
			var id = ++latest;
			if (o.type.value === '') {
				o.results.textContent = '';
				return;
			}

			message(cfg.i18n.loading);
			var params = new URLSearchParams({
				action: cfg.action,
				_ajax_nonce: cfg.nonce,
				// Without it Polylang treats admin-ajax as a front-end request: the search only finds the front-end language.
				pll_ajax_backend: '1',
				type: o.type.value,
				q: o.query.value.trim()
			});
			fetch(cfg.ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
				.then(function (response) {
					if (!response.ok) {
						throw new Error(String(response.status));
					}
					return response.json();
				})
				.then(function (body) {
					if (id !== latest) {
						return;
					}
					if (!body || body.success !== true || !body.data || !Array.isArray(body.data.items)) {
						throw new Error('response');
					}
					render(body.data.items, body.data.more === true);
				})
				.catch(function () {
					if (id === latest) {
						message(cfg.i18n.error);
						// Offer the search box as a way to retry, whatever the list length.
						o.filter.hidden = false;
					}
				});
		}

		// A new type starts as a plain list; its length decides about the search box.
		function reset() {
			o.query.value = '';
			o.filter.hidden = true;
		}

		// Results for the old text are no longer valid.
		function typed() {
			cancel();
			timer = window.setTimeout(load, 300);
		}

		// While an input method composes (Japanese, Chinese), the text is unfinished: nothing is
		// searched until the composition ends, and a search still waiting or in flight for the text
		// before it is dropped.
		var composing = false;
		o.query.addEventListener('compositionstart', function () {
			composing = true;
			cancel();
		});
		o.query.addEventListener('compositionend', function () {
			composing = false;
			typed();
		});

		o.query.addEventListener('input', function (event) {
			if (composing || event.isComposing) {
				return;
			}
			typed();
		});

		// Enter in the search box searches now instead of submitting the form around it. An
		// Enter that confirms a composition candidate (Safari reports it as keyCode 229 after
		// compositionend) is left to the input method.
		o.query.addEventListener('keydown', function (event) {
			if (composing || event.isComposing || event.keyCode === 229) {
				return;
			}
			if (event.key === 'Enter') {
				event.preventDefault();
				load();
			}
		});

		return { load: load, reset: reset, cancel: cancel };
	};
}());
