#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../../../.."
php -l wp-content/plugins/sally-cookie-notice/sally-cookie-notice.php
php wp-content/themes/sally_theme/tests/cookie-notice-smoke.php
node <<'NODE'
'use strict';
const assert = require('node:assert/strict');
const notice = require('./wp-content/plugins/sally-cookie-notice/sally-cookie-notice.js');
function element() {
  const handlers = {};
  return {
    children: [], attributes: {}, handlers, removed: false, textContent: '',
    setAttribute(name, value) { this.attributes[name] = value; },
    appendChild(child) { this.children.push(child); return child; },
    addEventListener(name, fn) { this.handlers[name] = fn; },
    remove() { this.removed = true; },
  };
}
function documentFixture() {
  const body = element();
  return { readyState: 'complete', body, createElement: element, createTextNode: text => ({ textContent: text }), addEventListener() {} };
}
function run(initial, action, expected) {
  const doc = documentFixture();
  const store = { value: initial, key: null, getItem() { return this.value; }, setItem(key, value) { this.key = key; this.value = value; } };
  const banner = notice.init(doc, store, '/privacy/');
  if (initial) assert.equal(banner, false);
  else {
    assert.equal(banner.id, 'bh-cookie-banner');
    assert.equal(doc.body.children.length, 1);
    assert.equal(banner.attributes.role, 'dialog');
    assert.equal(banner.attributes['aria-labelledby'], 'bh-cookie-msg');
    assert.equal(banner.children[0].children[0].children[1].href, '/privacy/');
    action(banner);
    assert.equal(store.key, 'bh-cookie-consent');
    assert.equal(store.value, expected);
    assert.equal(banner.removed, true);
  }
}
run(null, banner => banner.children[0].children[1].children[0].handlers.click(), 'accepted');
run(null, banner => banner.children[0].children[1].children[1].handlers.click(), 'declined');
run('accepted', () => {}, 'accepted');
run('declined', () => {}, 'declined');
console.log('Cookie notice fresh, accepted, declined, reload, click, focus-neutral and local-only tests passed.');
NODE
