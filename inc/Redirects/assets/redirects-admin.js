/**
 * Redirects: target picker (spec Addendum A3).
 *
 * Progressive enhancement: the type select ships hidden and is only shown
 * here, so without JavaScript the target stays a plain text field.
 *
 * "Custom URL" shows the target field. Any other type replaces it with a list
 * of that type's entries, loaded right away; picking one writes its address
 * into the (then hidden) target field and shows it below. A search box to
 * narrow the list appears when the list is longer than cfg.searchThreshold,
 * was cut, or failed to load. Loading, searching and the result list are the
 * shared post picker's (assets/js/backend/post-picker.js).
 */
(function () {
	'use strict';

	var cfg = window.sfxRedirectsPicker;
	var picker = document.getElementById('sfx-redirects-picker');
	var target = document.getElementById('sfx-redirects-target');
	if (!cfg || !picker || !target || typeof window.sfxPostPicker !== 'function') {
		return;
	}

	var type = document.getElementById('sfx-redirects-picker-type');
	var searchRow = document.getElementById('sfx-redirects-picker-search');
	var results = document.getElementById('sfx-redirects-picker-results');
	var filter = document.getElementById('sfx-redirects-picker-filter');
	var query = document.getElementById('sfx-redirects-picker-q');
	var help = document.getElementById('sfx-redirects-target-help');
	var address = document.getElementById('sfx-redirects-target-address');
	var addressCode = address ? address.querySelector('code') : null;
	var label = document.getElementById('sfx-redirects-target-label');

	// The address typed (or loaded for editing) under Custom URL, kept while a
	// list type is shown so switching back restores it.
	var customValue = target.value;
	var wasCustom = true;

	var list = window.sfxPostPicker({
		cfg: cfg,
		type: type,
		results: results,
		filter: filter,
		query: query,
		entry: function (item) {
			return typeof item.path === 'string' && typeof item.label === 'string'
				? { value: item.path, text: item.label + ' \u2014 ' + item.path }
				: null;
		}
	});

	function showAddress() {
		if (!address || !addressCode) {
			return;
		}
		addressCode.textContent = target.value;
		address.hidden = target.value === '';
	}

	// "Custom URL" edits the target directly; any other type picks from a list.
	function setMode(custom) {
		target.hidden = !custom;
		// The visible "Target" label points at whichever control is visible.
		if (label) {
			label.htmlFor = custom ? 'sfx-redirects-target' : 'sfx-redirects-picker-results';
		}
		if (help) {
			help.hidden = !custom;
		}
		searchRow.hidden = custom;
		if (custom) {
			filter.hidden = true;
			if (address) {
				address.hidden = true;
			}
		} else {
			showAddress();
		}
	}

	type.addEventListener('change', function () {
		list.reset();
		var custom = type.value === '';
		if (wasCustom && !custom) {
			customValue = target.value;
		}
		// A list type starts with nothing chosen (an address picked under the
		// previous type must not be submitted from the hidden field); Custom URL
		// gets back what was typed there.
		target.value = custom ? customValue : '';
		wasCustom = custom;
		setMode(custom);
		if (custom) {
			list.cancel();
			target.focus();
			return;
		}
		list.load();
	});

	results.addEventListener('change', function () {
		if (results.value !== '') {
			target.value = results.value;
			showAddress();
		}
	});

	picker.hidden = false;
	setMode(true);
}());
