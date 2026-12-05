/* Progressive enhancement for editable native Home slides; no auto-play or remote assets. */
(function () {
  'use strict';

  function enhance(root) {
    if (!root || root.__sallySliderReady) return false;
    const slides = Array.from(root.children).filter(child => child.classList.contains('sally-home-slide'));
    if (slides.length < 2) return false; // No-JS and one-slide layouts remain fully readable.
    let index = 0;
    const controls = document.createElement('div');
    controls.className = 'sally-home-slider-controls';
    controls.setAttribute('role', 'group');
    controls.setAttribute('aria-label', 'Foliennavigation');
    const previous = document.createElement('button');
    previous.type = 'button'; previous.textContent = 'Zurück';
    const next = document.createElement('button');
    next.type = 'button'; next.textContent = 'Weiter';
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    const show = value => {
      index = (value + slides.length) % slides.length;
      slides.forEach((slide, position) => { slide.hidden = position !== index; });
      status.textContent = `${index + 1} / ${slides.length}`;
    };
    previous.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    root.addEventListener('keydown', event => {
      if (event.target.closest('input, textarea, select, [contenteditable="true"]')) return;
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault(); show(index + (event.key === 'ArrowRight' ? 1 : -1));
      }
    });
    root.setAttribute('aria-label', 'Startseiten-Slider');
    root.tabIndex = 0;
    controls.append(previous, next, status);
    root.append(controls);
    show(0);
    root.__sallySliderReady = true;
    return true;
  }

  if (typeof module !== 'undefined' && module.exports) module.exports = enhance;
  if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
    document.addEventListener('DOMContentLoaded', () => {
      document.querySelectorAll('.sally-home-slider').forEach(enhance);
    });
  }
}());
