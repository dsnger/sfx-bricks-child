/**
 * llms.txt "Leave a page out" (spec § 1a, amended 2026-12-05): the shared post picker
 * (assets/js/backend/post-picker.js), built like the Redirects target picker.
 *
 * The controls ship hidden and are shown here, so without JavaScript only the note about the
 * checkbox on the edit screen remains. Choosing a type lists its entries at once; already left-out
 * entries are listed but cannot be chosen. "Leave out" posts the chosen entry with its own
 * nonce, the same one-post write as the buttons in the list.
 */
(function () {
	'use strict';

	var cfg = window.sfxLlmsExclude;
	var form = document.getElementById('sfx-llms-pick');
	var controls = document.getElementById('sfx-llms-pick-controls');
	var submit = document.getElementById('sfx-llms-pick-submit');
	if (!cfg || !form || !controls || !submit || typeof window.sfxPostPicker !== 'function') {
		return;
	}

	var type = document.getElementById('sfx-llms-pick-type');
	var results = document.getElementById('sfx-llms-pick-results');
	var nonces = {};

	var list = window.sfxPostPicker({
		cfg: cfg,
		type: type,
		results: results,
		filter: document.getElementById('sfx-llms-pick-filter'),
		query: document.getElementById('sfx-llms-pick-q'),
		entry: function (item) {
			if (typeof item.id !== 'number' || typeof item.title !== 'string' || typeof item.details !== 'string') {
				return null;
			}
			var text = item.title + ' — ' + item.details;
			if (item.left_out === true) {
				return { value: String(item.id), text: text + ' (' + cfg.i18n.leftOut + ')', disabled: true };
			}
			if (typeof item.nonce !== 'string') {
				return null;
			}
			nonces[item.id] = item.nonce;
			return { value: String(item.id), text: text };
		}
	});

	type.addEventListener('change', function () {
		list.reset();
		list.load();
	});

	// Nothing chosen (or a list still loading): "Leave out" sends nothing and points at the list.
	form.addEventListener('submit', function (event) {
		var id = results.value;
		if (id === '' || !nonces[id]) {
			event.preventDefault();
			results.focus();
			return;
		}
		form.elements.post_id.value = id;
		form.elements._wpnonce.value = nonces[id];
	});

	controls.hidden = false;
	submit.hidden = false;
	list.load();
}());
