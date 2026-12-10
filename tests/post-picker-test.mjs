/**
 * Pin the shared post picker's search box (assets/js/backend/post-picker.js), used by the
 * Redirects target picker and the llms.txt "Leave a page out" picker: typing searches once
 * after a 300 ms pause, newer typing cancels the waiting search and drops an answer still in
 * flight, and Enter searches at once without submitting the form (Gate B cycle llexpb8w3v
 * pass 1, quality finding 1).
 *
 * WHAT THIS PROVES, AND WHAT IT DOES NOT. A wiring test: the script runs in a vm context with
 * a stand-in DOM, a cancellable fake clock and a stubbed fetch the test answers. It cannot
 * catch layout or browser differences.
 *
 * Run: node tests/post-picker-test.mjs
 */

import { strict as assert } from 'node:assert';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SCRIPT = readFileSync(join(dirname(dirname(fileURLToPath(import.meta.url))), 'assets/js/backend/post-picker.js'), 'utf8');

class El {
  constructor() { this.hidden = false; this.value = ''; this.disabled = false; this.children = []; this.listeners = {}; this._text = ''; }
  set textContent(v) { this._text = String(v); this.children = []; }
  get textContent() { return this._text; }
  appendChild(c) { this.children.push(c); return c; }
  addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
  dispatch(type, extra = {}) {
    const ev = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...extra };
    (this.listeners[type] || []).forEach((fn) => fn(ev));
    return ev;
  }
}

function setup() {
  const timers = new Map();
  let next = 1;
  const requests = [];
  const ctx = {
    window: {
      setTimeout: (fn, ms) => { timers.set(next, { fn, ms }); return next++; },
      clearTimeout: (id) => { timers.delete(id); },
    },
    document: { createElement: () => new El() },
    URLSearchParams,
    fetch: (url) => new Promise((resolve) => requests.push({ url: String(url), resolve })),
    Array, Error, String, parseInt, isNaN,
  };
  ctx.window.window = ctx.window;
  createContext(ctx);
  runInContext(SCRIPT, ctx);
  const o = {
    cfg: { ajaxUrl: 'https://ex.test/a', action: 'act', nonce: 'n', searchThreshold: '20', i18n: { loading: 'L', noResults: 'N', choose: 'C', more: 'M', error: 'E' } },
    type: new El(), results: new El(), filter: new El(), query: new El(),
    entry: (item) => ({ value: String(item.id), text: item.t }),
  };
  o.type.value = 'page';
  const picker = ctx.window.sfxPostPicker(o);
  const run = () => { const due = [...timers.values()]; timers.clear(); due.forEach((t) => t.fn()); return due.map((t) => t.ms); };
  return { o, picker, requests, timers, run };
}

const ok = (items) => ({ ok: true, json: async () => ({ success: true, data: { items, more: false } }) });
const flush = async () => { for (let i = 0; i < 3; i++) { await new Promise((r) => setImmediate(r)); } };

// Typing waits 300 ms, then searches once with the encoded term; newer typing cancels the wait.
{
  const { o, requests, timers, run } = setup();
  o.query.value = 'Ka';
  o.query.dispatch('input');
  o.query.value = 'R&D #1';
  o.query.dispatch('input');
  assert.equal(timers.size, 1, 'newer typing cancels the waiting search');
  assert.equal(requests.length, 0, 'nothing sent while typing');
  assert.deepEqual(run(), [300], 'one search after 300 ms');
  assert.equal(requests.length, 1);
  assert.match(requests[0].url, /action=act&_ajax_nonce=n&pll_ajax_backend=1&type=page&q=R%26D\+%231$/, 'Polylang must see an admin request, or it filters the search to the front-end language');
}

// An answer for older text is dropped once the text changes.
{
  const { o, requests, run } = setup();
  o.query.value = 'Alt';
  o.query.dispatch('input');
  run();
  o.query.value = 'Neu';
  o.query.dispatch('input');
  assert.equal(o.results.children.length, 0, 'typing clears the old results at once');
  requests[0].resolve(ok([{ id: 1, t: 'Alt' }]));
  await flush();
  assert.equal(o.results.children.length, 0, 'the late answer for the old text is dropped');
  run();
  requests[1].resolve(ok([{ id: 2, t: 'Neu' }]));
  await flush();
  assert.deepEqual(o.results.children.map((c) => c.textContent), ['C', 'Neu']);
}

// Enter searches at once and never submits the form around the box.
{
  const { o, requests, timers } = setup();
  o.query.value = 'Kontakt';
  o.query.dispatch('input');
  const ev = o.query.dispatch('keydown', { key: 'Enter' });
  assert.equal(ev.defaultPrevented, true, 'Enter does not submit');
  assert.equal(requests.length, 1, 'one search, at once');
  assert.equal(timers.size, 0, 'the waiting search is cancelled');
  assert.match(requests[0].url, /q=Kontakt$/);
  assert.equal(o.query.dispatch('keydown', { key: 'a' }).defaultPrevented, false, 'other keys are left alone');
}

// While an input method composes, nothing is searched; the finished text is, once (todos.md,
// Gate B cycle llexpb8w3v risk pass 3).
{
  const { o, requests, timers, run } = setup();
  o.query.value = 'Ka';
  o.query.dispatch('input');
  run();
  assert.equal(requests.length, 1, 'a search before the composition');
  o.query.dispatch('compositionstart');
  o.query.value = 'かい';
  o.query.dispatch('input', { isComposing: true });
  assert.equal(timers.size, 0, 'no search waits for unfinished text');
  const enter = o.query.dispatch('keydown', { key: 'Enter', isComposing: true, keyCode: 229 });
  assert.equal(enter.defaultPrevented, false, 'the Enter that confirms a candidate is left to the input method');
  assert.equal(requests.length, 1, 'confirming a candidate does not search');
  o.query.value = '会社';
  o.query.dispatch('compositionend');
  // Safari sends the confirming Enter after compositionend, marked only by keyCode 229.
  o.query.dispatch('keydown', { key: 'Enter', isComposing: false, keyCode: 229 });
  assert.equal(requests.length, 1, 'the late Safari Enter does not search');
  assert.deepEqual(run(), [300], 'the finished text is searched once, after the pause');
  assert.equal(requests.length, 2);
  assert.match(requests[1].url, new RegExp('q=' + encodeURIComponent('会社') + '$'));
  // An input without composition still searches.
  o.query.value = 'Kontakt';
  o.query.dispatch('input', { isComposing: false });
  assert.equal(timers.size, 1);
}

// A composition that starts while a search waits or is in flight drops both (Gate B cycle
// pkimeg7x2q pass 1): neither the unfinished text is searched nor an older answer shown.
{
  const { o, requests, timers, run } = setup();
  o.query.value = 'Alt';
  o.query.dispatch('input');
  run();
  o.query.value = 'Alte';
  o.query.dispatch('input');
  assert.equal(timers.size, 1, 'a search waits');
  o.query.dispatch('compositionstart');
  assert.equal(timers.size, 0, 'the waiting search is dropped when the composition starts');
  o.query.value = 'Alteか';
  o.query.dispatch('input', { isComposing: true });
  assert.equal(requests.length, 1, 'nothing was searched for the unfinished text');
}

// An answer still in flight when a composition starts (no typing in between) is not shown.
{
  const { o, requests, run } = setup();
  o.query.value = 'Alt';
  o.query.dispatch('input');
  run();
  o.query.dispatch('compositionstart');
  requests[0].resolve(ok([{ id: 1, t: 'Alt' }]));
  await flush();
  assert.equal(o.results.children.length, 0, 'the answer in flight is not shown during the composition');
}

console.log('PASS: shared post picker search box');
