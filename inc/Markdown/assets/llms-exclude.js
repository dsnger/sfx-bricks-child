/**
 * Markdown settings: "Leave a page out" combobox (spec § 1a, WAI-ARIA combobox with listbox popup).
 *
 * Progressive enhancement of the GET search field: without this script the field still searches.
 * Picking a post submits the one-post form #sfx-llms-pick (admin-post, nonce per post). Every
 * input change invalidates what is shown and in flight, so a pick always belongs to the current
 * text. Suggestions are written with textContent, never innerHTML.
 */
(function () {
	'use strict';

	var cfg = window.sfxLlmsExclude;
	var input = document.getElementById('sfx-llms-find-term');
	var pick = document.getElementById('sfx-llms-pick');
	if (!cfg || !input || !pick || !window.fetch) {
		return;
	}

	var list = document.createElement('ul');
	list.id = 'sfx-llms-find-list';
	list.className = 'sfx-llms-combo-list';
	list.setAttribute('role', 'listbox');
	list.setAttribute('aria-labelledby', 'sfx-llms-find-label');
	list.hidden = true;
	var status = document.createElement('p');
	status.className = 'sfx-llms-combo-status description';
	status.hidden = true;

	var wrap = document.createElement('div');
	wrap.className = 'sfx-llms-combo';
	input.parentNode.insertBefore(wrap, input);
	wrap.appendChild(input);
	wrap.appendChild(list);
	var row = wrap.parentNode; // the form's <p> with label, field and button
	row.parentNode.insertBefore(status, row.nextSibling);

	input.setAttribute('role', 'combobox');
	input.setAttribute('aria-autocomplete', 'list');
	input.setAttribute('aria-expanded', 'false');
	input.setAttribute('aria-controls', list.id);

	var items = [];
	var active = -1;
	var generation = 0;
	var timer = 0;

	function speak(text) {
		if (window.wp && window.wp.a11y && window.wp.a11y.speak) {
			window.wp.a11y.speak(text);
		}
	}

	function setStatus(text) {
		status.textContent = text;
		status.hidden = text === '';
	}

	function setActive(index) {
		var options = list.children;
		if (active >= 0 && options[active]) {
			options[active].setAttribute('aria-selected', 'false');
		}
		active = index;
		if (active >= 0 && options[active]) {
			options[active].setAttribute('aria-selected', 'true');
			input.setAttribute('aria-activedescendant', options[active].id);
			options[active].scrollIntoView({ block: 'nearest' });
		} else {
			input.removeAttribute('aria-activedescendant');
		}
	}

	function close() {
		setActive(-1);
		list.hidden = true;
		input.setAttribute('aria-expanded', 'false');
	}

	function open() {
		if (items.length > 0) {
			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}
	}

	// Drops everything shown and anything still in flight: nothing from an earlier text can be picked.
	function reset() {
		window.clearTimeout(timer);
		generation++;
		close();
		items = [];
		list.textContent = '';
		setStatus('');
	}

	function render(data) {
		items = data.items.filter(function (item) {
			return item && typeof item.id === 'number' && typeof item.title === 'string' && typeof item.details === 'string';
		});
		list.textContent = '';
		items.forEach(function (item, i) {
			var li = document.createElement('li');
			li.id = 'sfx-llms-opt-' + i;
			li.setAttribute('role', 'option');
			li.setAttribute('aria-selected', 'false');
			var title = document.createElement('span');
			title.className = 'sfx-llms-combo-title';
			title.textContent = item.title;
			var details = document.createElement('span');
			details.className = 'sfx-llms-combo-details';
			details.textContent = item.details + (item.left_out ? ' · ' + cfg.i18n.leftOut : '');
			li.appendChild(title);
			li.appendChild(document.createTextNode(' '));
			li.appendChild(details);
			if (item.left_out || typeof item.nonce !== 'string') {
				li.setAttribute('aria-disabled', 'true');
			}
			list.appendChild(li);
		});
		var more = data.more === true ? cfg.i18n.more : '';
		if (items.length === 0) {
			setStatus(more ? cfg.i18n.none + ' ' + more : cfg.i18n.none);
			speak(status.textContent);
			return;
		}
		setStatus(more);
		// Plural forms come from WordPress (_n), one text per possible count (at most 20).
		var found = cfg.i18n.found[items.length] || String(items.length);
		speak(more ? found + ' ' + more : found);
		open();
	}

	function failed() {
		close();
		items = [];
		list.textContent = '';
		setStatus(cfg.i18n.error);
		speak(cfg.i18n.error);
	}

	function load() {
		var id = generation;
		var params = new URLSearchParams({ action: cfg.action, _ajax_nonce: cfg.nonce, q: input.value.trim() });
		fetch(cfg.ajaxUrl + '?' + params.toString(), { credentials: 'same-origin' })
			.then(function (response) {
				if (!response.ok) {
					throw new Error(String(response.status));
				}
				return response.json();
			})
			.then(function (body) {
				if (id !== generation) {
					return;
				}
				if (!body || body.success !== true || !body.data || !Array.isArray(body.data.items)) {
					throw new Error('response');
				}
				render(body.data);
			})
			.catch(function () {
				if (id === generation) {
					failed();
				}
			});
	}

	function choose(index) {
		var item = items[index];
		if (!item || item.left_out || typeof item.nonce !== 'string') {
			return false;
		}
		pick.elements.post_id.value = String(item.id);
		pick.elements._wpnonce.value = item.nonce;
		pick.elements.sfx_llms_find.value = input.value.trim();
		pick.elements.sfx_llms_find_page.value = '1';
		pick.submit();
		return true;
	}

	// While an input method composes (e.g. Japanese, Chinese), nothing is suggested and no key picks.
	var composing = false;

	function suggest() {
		reset();
		if (composing || input.value.trim().length < 2) {
			return;
		}
		var id = generation;
		timer = window.setTimeout(function () {
			if (id === generation) {
				load();
			}
		}, 300);
	}

	input.addEventListener('input', suggest);
	input.addEventListener('compositionstart', function () {
		composing = true;
		reset();
	});
	input.addEventListener('compositionend', function () {
		composing = false;
		suggest();
	});

	input.addEventListener('keydown', function (event) {
		if (composing || event.isComposing || event.keyCode === 229) {
			return;
		}
		var count = items.length;
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			if (count === 0) {
				return;
			}
			event.preventDefault();
			open();
			var step = event.key === 'ArrowDown' ? 1 : -1;
			setActive(active < 0 ? (step > 0 ? 0 : count - 1) : (active + step + count) % count);
		} else if (event.key === 'Enter') {
			// An enabled active option is left out; otherwise the native submit runs the GET search.
			if (!list.hidden && active >= 0 && choose(active)) {
				event.preventDefault();
			}
		} else if (event.key === 'Escape') {
			if (!list.hidden) {
				event.preventDefault();
				close();
			}
		}
	});

	// Leaving the field also drops a pending request, so no answer reopens the list behind the focus.
	input.addEventListener('blur', function () {
		window.clearTimeout(timer);
		generation++;
		close();
	});

	// mousedown keeps the focus in the field; only the primary button picks, and a disabled option does nothing.
	list.addEventListener('mousedown', function (event) {
		if (event.button !== 0) {
			return;
		}
		event.preventDefault();
		var li = event.target.closest('[role="option"]');
		if (li) {
			choose(Array.prototype.indexOf.call(list.children, li));
		}
	});
}());
