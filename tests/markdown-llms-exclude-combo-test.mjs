/**
 * Pin the "Leave a page out" combobox's client behaviour (spec § 1a; Gate B cycle llexgb7r4t):
 * leaving the field drops a pending answer (spec 2), an empty answer with more matches says both
 * (spec 4), only the primary mouse button picks (quality 1), and nothing is suggested or picked
 * while an input method composes (risk 3, finding 1).
 *
 * WHAT THIS PROVES, AND WHAT IT DOES NOT. A wiring test: the script runs in a vm context against
 * a small stand-in DOM, a stubbed fetch whose answers the test releases, and timers the test runs.
 * Layout, focus and screen-reader output are covered by the browser check in the PR.
 *
 * Run: node tests/markdown-llms-exclude-combo-test.mjs
 */

import { strict as assert } from 'node:assert';
import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SCRIPT = readFileSync(
  join(dirname(dirname(fileURLToPath(import.meta.url))), 'inc/Markdown/assets/llms-exclude.js'),
  'utf8'
);

class El {
  constructor(tag, id = '') {
    this.tagName = tag;
    this.id = id;
    this.hidden = false;
    this.value = '';
    this.children = [];
    this.parentNode = null;
    this.attrs = {};
    this.listeners = {};
    this._text = '';
  }
  set textContent(v) { this._text = String(v); this.children = []; }
  get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
  setAttribute(k, v) { this.attrs[k] = String(v); }
  getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
  removeAttribute(k) { delete this.attrs[k]; }
  appendChild(c) { this.insertBefore(c, null); return c; }
  insertBefore(c, ref) {
    if (c.parentNode) { c.parentNode.children = c.parentNode.children.filter((x) => x !== c); }
    c.parentNode = this;
    const i = ref ? this.children.indexOf(ref) : -1;
    if (i < 0) { this.children.push(c); } else { this.children.splice(i, 0, c); }
    return c;
  }
  get nextSibling() { const s = this.parentNode.children; return s[s.indexOf(this) + 1] || null; }
  closest(sel) { let e = this; while (e && e.attrs.role !== 'option') { e = e.parentNode; } return sel === '[role="option"]' ? e : null; }
  scrollIntoView() {}
  addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
  dispatch(type, extra = {}) {
    const ev = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, target: this, ...extra };
    (this.listeners[type] || []).forEach((fn) => fn(ev));
    return ev;
  }
}

function setup() {
  const form = new El('form');
  const row = form.appendChild(new El('p'));
  const input = row.appendChild(new El('input', 'sfx-llms-find-term'));
  const pick = new El('form', 'sfx-llms-pick');
  pick.elements = { post_id: {}, _wpnonce: {}, sfx_llms_find: {}, sfx_llms_find_page: {} };
  pick.submitted = 0;
  pick.submit = () => { pick.submitted++; };
  const els = { 'sfx-llms-find-term': input, 'sfx-llms-pick': pick };
  const requests = [];
  const timers = [];
  const spoken = [];
  const ctx = {
    window: {
      sfxLlmsExclude: {
        ajaxUrl: 'https://ex.test/wp-admin/admin-ajax.php', action: 'sfx_markdown_llms_find', nonce: 'n',
        i18n: { found: ['0 found', '1 found', '2 found'], none: 'None.', more: 'More.', error: 'Error.', leftOut: 'already' },
      },
      setTimeout: (fn) => { timers.push(fn); return timers.length; },
      clearTimeout: (id) => { if (id) { timers[id - 1] = null; } },
      wp: { a11y: { speak: (t) => spoken.push(t) } },
      fetch: true,
    },
    document: { getElementById: (id) => els[id] || null, createElement: (tag) => new El(tag), createTextNode: (t) => { const n = new El('#text'); n._text = t; return n; } },
    URLSearchParams,
    fetch: (url) => new Promise((resolve) => requests.push({ url: String(url), resolve })),
    Array, Error, String,
  };
  ctx.window.window = ctx.window;
  createContext(ctx);
  runInContext(SCRIPT, ctx);
  const list = input.parentNode.children.find((c) => c.id === 'sfx-llms-find-list');
  const status = form.children.find((c) => c.tagName === 'p' && c !== row);
  const type = (text, extra = {}) => { input.value = text; input.dispatch('input', extra); };
  const runTimers = () => { timers.splice(0).forEach((fn) => fn && fn()); };
  return { input, pick, list, status, requests, spoken, type, runTimers };
}

const answer = (items, more = false) => ({ ok: true, json: async () => ({ success: true, data: { items, more } }) });
const flush = async () => { for (let i = 0; i < 4; i++) { await new Promise((r) => setImmediate(r)); } };
const item = (id, title, extra = {}) => ({ id, title, details: `/p${id}/ · Seiten`, left_out: false, nonce: `n${id}`, ...extra });

// Suggestions arrive and a primary click picks; a right-click does not (quality 1).
{
  const t = setup();
  t.type('Kar');
  t.runTimers();
  assert.equal(t.requests.length, 1, 'one request after the pause');
  t.requests[0].resolve(answer([item(7, 'Karte'), item(8, 'Kartentest')]));
  await flush();
  assert.equal(t.list.hidden, false, 'list opens');
  assert.equal(t.input.getAttribute('aria-expanded'), 'true');
  t.list.dispatch('mousedown', { button: 2, target: t.list.children[1] });
  assert.equal(t.pick.submitted, 0, 'right-click writes nothing');
  t.list.dispatch('mousedown', { button: 0, target: t.list.children[1] });
  assert.equal(t.pick.submitted, 1, 'primary click picks');
  assert.equal(t.pick.elements.post_id.value, '8');
  assert.equal(t.pick.elements._wpnonce.value, 'n8');
}

// Leaving the field drops a pending answer (spec 2): neither a waiting timer nor a late answer reopens the list.
{
  const t = setup();
  t.type('Kar');
  t.input.dispatch('blur');
  t.runTimers();
  assert.equal(t.requests.length, 0, 'blur cancels the waiting request');
  t.type('Karte');
  t.runTimers();
  t.input.dispatch('blur');
  t.requests.at(-1).resolve(answer([item(7, 'Karte')]));
  await flush();
  assert.equal(t.list.hidden, true, 'a late answer does not reopen the list');
  assert.equal(t.input.getAttribute('aria-expanded'), 'false');
  assert.deepEqual(t.spoken, [], 'a late answer is not announced');
}

// No usable item but more matches: both texts shown and announced (spec 4).
{
  const t = setup();
  t.type('Kar');
  t.runTimers();
  t.requests[0].resolve(answer([], true));
  await flush();
  assert.equal(t.status.hidden, false);
  assert.equal(t.status.textContent, 'None. More.', 'empty answer keeps the more-results text');
  assert.deepEqual(t.spoken, ['None. More.']);
  assert.equal(t.list.hidden, true);
}

// While an input method composes, nothing is suggested and no key picks (risk 3, finding 1).
{
  const t = setup();
  t.type('Kar');
  t.runTimers();
  t.requests[0].resolve(answer([item(7, 'Karte')]));
  await flush();
  t.input.dispatch('keydown', { key: 'ArrowDown' });
  assert.equal(t.input.getAttribute('aria-activedescendant'), 'sfx-llms-opt-0', 'arrow keys work outside composition');
  t.input.dispatch('compositionstart');
  assert.equal(t.list.hidden, true, 'composition closes the shown suggestions');
  t.type('Karて', { isComposing: true });
  t.runTimers();
  assert.equal(t.requests.length, 1, 'no request while composing');
  const enter = t.input.dispatch('keydown', { key: 'Enter', isComposing: true, keyCode: 229 });
  assert.equal(t.pick.submitted, 0, 'Enter confirming a candidate picks nothing');
  assert.equal(enter.defaultPrevented, false, 'the input method keeps its Enter');
  t.input.dispatch('keydown', { key: 'ArrowDown', isComposing: true });
  assert.equal(t.input.getAttribute('aria-activedescendant'), null, 'arrow keys during composition move nothing');
  t.input.value = 'Karte';
  t.input.dispatch('compositionend');
  t.runTimers();
  assert.equal(t.requests.length, 2, 'suggesting resumes after composition');
  assert.match(t.requests[1].url, /q=Karte/);
}

console.log('PASS: llms.txt exclude combobox');
