'use strict';
const assert = require('node:assert/strict');
const enhance = require('../assets/home-slider.js');
function element(className = '') {
  const handlers = {};
  return {
    classList: { contains: value => className.split(' ').includes(value) },
    children: [], hidden: false, textContent: '', handlers,
    setAttribute(name, value) { this[name] = value; },
    addEventListener(name, fn) { handlers[name] = fn; },
    append(...items) { this.children.push(...items); },
  };
}
global.document = { createElement: () => element() };
const root = element('sally-home-slider');
const slides = [element('sally-home-slide'), element('sally-home-slide'), element('sally-home-slide')];
root.children = [...slides];
assert.equal(enhance(root), true);
assert.deepEqual(slides.map(slide => slide.hidden), [false, true, true]);
const controls = root.children[3];
assert.equal(controls.children.length, 3);
const [previous, next, status] = controls.children;
assert.equal(status.textContent, '1 / 3');
next.handlers.click();
assert.deepEqual(slides.map(slide => slide.hidden), [true, false, true]);
assert.equal(status.textContent, '2 / 3');
previous.handlers.click();
assert.deepEqual(slides.map(slide => slide.hidden), [false, true, true]);
previous.handlers.click();
assert.deepEqual(slides.map(slide => slide.hidden), [true, true, false]);
root.handlers.keydown({ key: 'ArrowRight', target: { closest: () => false }, preventDefault() { this.prevented = true; } });
assert.deepEqual(slides.map(slide => slide.hidden), [false, true, true]);
const single = element('sally-home-slider'); single.children = [element('sally-home-slide')];
assert.equal(enhance(single), false);
assert.equal(single.children[0].hidden, false);
assert.equal(single.children.length, 1);
console.log('Home slider navigation, keyboard, single-slide and progressive-enhancement tests passed.');
