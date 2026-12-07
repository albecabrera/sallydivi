(() => {
  const matchSourcePlaceholders = () => {
    const form = document.querySelector('.site-contact-content .wpforms-form');
    if (!form || form.dataset.contactPlaceholdersMatched === 'true') return;

    form.querySelectorAll('.wpforms-field').forEach((field) => {
      const label = field.querySelector('.wpforms-field-label');
      const input = field.querySelector('input:not([type="hidden"]), textarea');
      if (!label || !input || input.name === 'wpforms[sally_captcha_answer]' || input.placeholder.trim()) return;

      const placeholder = label.textContent
        .replace(/\s+/g, ' ')
        .replace(/\s*\*\s*$/, '')
        .trim();
      if (!placeholder) return;

      input.setAttribute('placeholder', placeholder);
      label.classList.add('site-contact-visually-hidden');
    });

    form.dataset.contactPlaceholdersMatched = 'true';
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', matchSourcePlaceholders, { once: true });
  } else {
    matchSourcePlaceholders();
  }
})();
