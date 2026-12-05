/**
 * Pin the llms.txt "Leave a page out" picker's client behaviour (spec § 1a, amended 2026-12-05):
 * it runs on the shared post picker like the Redirects target picker, lists the first type's
 * entries at once, marks left-out entries and keeps them from being chosen, and "Leave out"
 * posts only a chosen entry, with that entry's own nonce.
 *
 * WHAT THIS PROVES, AND WHAT IT DOES NOT. A wiring test: both scripts run in a vm context
 * against a small stand-in DOM and a stubbed fetch whose answers the test releases. Layout
 * is covered by the browser check in the PR; the shared list and search behaviour by
 * tests/redirects-picker-test.mjs.
 *
 * Run: node tests/markdown-llms-exclude-picker-test.mjs
 */

import { strict as assert } from 'node:assert';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = dirname(dirname(fileURLToPath(import.meta.url)));
const SCRIPT = ['assets/js/backend/post-picker.js', 'inc/Markdown/assets/llms-exclude.js']
  .map((f) => readFileSync(join(ROOT, f), 'utf8')).join('\n');

class El {
  constructor(id) {
    this.id = id;
    this.hidden = false;
    this.value = '';
    this.disabled = false;
    this.children = [];
    this.listeners = {};
    this._text = '';
  }
  set textContent(v) { this._text = String(v); this.children = []; }
  get textContent() { return this._text; }
  appendChild(c) { this.children.push(c); return c; }
  addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
  dispatch(type, extra = {}) {
    const ev = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...extra };
    (this.listeners[type] || []).forEach((fn) => fn(ev));
    return ev;
  }
  focus() { this.focused = true; }
}

function setup() {
  const ids = ['sfx-llms-pick', 'sfx-llms-pick-controls', 'sfx-llms-pick-submit', 'sfx-llms-pick-type', 'sfx-llms-pick-results', 'sfx-llms-pick-filter', 'sfx-llms-pick-q'];
  const els = Object.fromEntries(ids.map((id) => [id, new El(id)]));
  els['sfx-llms-pick-controls'].hidden = true;
  els['sfx-llms-pick-submit'].hidden = true;
  els['sfx-llms-pick-filter'].hidden = true;
  els['sfx-llms-pick-type'].value = 'page';
  const form = els['sfx-llms-pick'];
  form.elements = { post_id: { value: '' }, _wpnonce: { value: '' } };
  const pending = [];
  const ctx = {
    window: {
      sfxLlmsExclude: {
        ajaxUrl: 'https://ex.test/wp-admin/admin-ajax.php', action: 'sfx_markdown_llms_find', nonce: 'n', searchThreshold: '20',
        i18n: { loading: 'L', noResults: 'N', choose: 'C', more: 'M', error: 'E', leftOut: 'already left out' },
      },
      setTimeout: (fn) => { pending.push({ timer: fn }); return pending.length; },
      clearTimeout() {},
    },
    document: { getElementById: (id) => els[id] || null, createElement: () => new El('option') },
    URLSearchParams,
    fetch: (url) => new Promise((resolve) => pending.push({ url: String(url), resolve })),
    Array, Error, String, parseInt, isNaN,
  };
  ctx.window.window = ctx.window;
  createContext(ctx);
  runInContext(SCRIPT, ctx);
  return { els, form, results: els['sfx-llms-pick-results'], pending };
}

const ok = (items, more = false) => ({ ok: true, json: async () => ({ success: true, data: { items, more } }) });
const flush = async () => { for (let i = 0; i < 3; i++) { await new Promise((r) => setImmediate(r)); } };
const item = (id, title, extra = {}) => ({ id, title, details: `/p${id}/ · Pages`, left_out: false, nonce: `n${id}`, ...extra });

// The form is shown and the first type's entries load at once, without typing.
{
  const { els, results, pending } = setup();
  assert.equal(els['sfx-llms-pick-controls'].hidden, false, 'the script shows the picker controls');
  assert.equal(els['sfx-llms-pick-submit'].hidden, false, 'and the Leave out button');
  assert.equal(pending.length, 1, 'the list loads on page load');
  assert.match(pending[0].url, /action=sfx_markdown_llms_find/);
  assert.match(pending[0].url, /type=page/);
  assert.match(pending[0].url, /q=(&|$)/, 'a list request, no term');
  pending[0].resolve(ok([item(7, 'Karte'), item(8, 'Kontakt', { left_out: true, nonce: undefined })]));
  await flush();
  const opts = results.children;
  assert.deepEqual(opts.map((o) => o.textContent), ['C', 'Karte — /p7/ · Pages', 'Kontakt — /p8/ · Pages (already left out)']);
  assert.deepEqual(opts.map((o) => o.disabled), [false, false, true], 'a left-out entry cannot be chosen');
}

// "Leave out" sends only a chosen entry, with its own nonce.
{
  const { form, results, pending } = setup();
  pending[0].resolve(ok([item(7, 'Karte'), item(8, 'Kontakt', { left_out: true, nonce: undefined })]));
  await flush();
  let ev = form.dispatch('submit');
  assert.equal(ev.defaultPrevented, true, 'nothing chosen: nothing sent');
  assert.equal(results.focused, true, 'the list gets the focus');
  results.value = '8';
  ev = form.dispatch('submit');
  assert.equal(ev.defaultPrevented, true, 'a left-out entry is never sent');
  results.value = '7';
  ev = form.dispatch('submit');
  assert.equal(ev.defaultPrevented, false, 'a chosen entry is sent');
  assert.equal(form.elements.post_id.value, '7');
  assert.equal(form.elements._wpnonce.value, 'n7');
}

// Another type reloads its list, and an entry without a nonce or with a wrong shape is skipped.
{
  const { els, results, pending } = setup();
  els['sfx-llms-pick-type'].value = 'post';
  els['sfx-llms-pick-type'].dispatch('change');
  assert.equal(pending.length, 2);
  assert.match(pending[1].url, /type=post/);
  pending[0].resolve(ok([item(1, 'Old')]));
  pending[1].resolve(ok([item(9, 'News'), { id: '10', title: 'x', details: '' }, item(11, 'NoNonce', { nonce: undefined })]));
  await flush();
  assert.deepEqual(results.children.map((o) => o.textContent), ['C', 'News — /p9/ · Pages'], 'only the latest answer, only well-formed entries');
}

console.log('PASS: llms.txt exclude picker');
