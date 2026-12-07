const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const targets = {
  source: 'http://localhost/sallydivi/contact-us/',
  preview: 'http://127.0.0.1:8787/contact-us/',
};
const fail = (message) => { throw new Error(message); };
const compareBox = (label, source, preview, fields, tolerance) => {
  if (!source || !preview) return `${label} missing: source=${JSON.stringify(source)} Preview=${JSON.stringify(preview)}`;
  for (const field of fields) {
    if (Math.abs(source[field] - preview[field]) > tolerance) {
      return `${label} ${field} differs: source=${source[field]} Preview=${preview[field]}`;
    }
  }
  return null;
};

(async () => {
  const browser = await chromium.launch({
    headless: true,
    executablePath: '/tmp/sally-browser-qa/browsers/chromium-1255/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing',
  });
  try {
    for (const width of [1200, 390]) {
      const captures = {};
      for (const [name, url] of Object.entries(targets)) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        await page.route('**/*', (route) => {
          const hostname = new URL(route.request().url()).hostname;
          return ['localhost', '127.0.0.1'].includes(hostname) ? route.continue() : route.abort();
        });
        const response = await page.goto(url, { waitUntil: 'networkidle' });
        if (!response || response.status() !== 200) fail(`${name} ${width}px Contact route did not return HTTP 200`);
        if (name === 'preview') {
          const accept = page.locator('#bh-cookie-accept');
          if (await accept.count()) await accept.click();
        }
        await page.evaluate(() => document.fonts.ready);
        captures[name] = await page.evaluate((isPreview) => {
          const rect = (element, relativeTo = null) => {
            if (!element) return null;
            const box = element.getBoundingClientRect();
            const origin = relativeTo?.getBoundingClientRect() ?? { x: 0, y: 0 };
            return {
              x: Math.round(box.x - origin.x),
              y: Math.round(box.y - origin.y),
              width: Math.round(box.width),
              height: Math.round(box.height),
            };
          };
          const text = (element) => element?.innerText.replace(/\s+/g, ' ').trim() ?? '';
          const main = document.querySelector(isPreview ? 'main.site-main' : '#main-content');
          const sourceRow = isPreview ? null : main?.querySelector('.et_pb_row_0');
          const card = isPreview ? main?.querySelector('.site-contact-card') : sourceRow;
          const heading = isPreview
            ? card?.querySelector('.site-contact-title')
            : sourceRow?.querySelector('h1');
          const form = isPreview
            ? card?.querySelector('form.wpforms-form')
            : sourceRow?.querySelector('form.et_pb_contact_form');
          const sourceColumns = sourceRow ? [...sourceRow.querySelectorAll(':scope > .et_pb_column')] : [];
          const imageBackground = sourceRow
            ? [sourceRow, ...sourceRow.querySelectorAll('*')].flatMap((element) => [
                getComputedStyle(element).backgroundImage,
                getComputedStyle(element, '::before').backgroundImage,
                getComputedStyle(element, '::after').backgroundImage,
              ]).find((value) => value.includes('Sally-1.jpeg')) ?? ''
            : '';
          const portrait = isPreview ? card?.querySelector('.site-contact-portrait img') : null;
          const panel = isPreview ? card?.querySelector('.site-contact-panel') : sourceColumns[1];
          const fields = form
            ? [...form.querySelectorAll('input:not([type="hidden"]), textarea, select')].map((field) => ({
                type: field.type || field.tagName.toLowerCase(),
                name: field.name,
                required: field.required,
                placeholder: field.placeholder,
                box: rect(field, form),
              }))
            : [];
          const submit = form?.querySelector('.wpforms-submit, input[type="submit"], button[type="submit"]')
            ?? form?.querySelector('button');
          const formUrl = form ? new URL(form.action, location.href) : null;
          const labelText = form ? text(form) : '';
          return {
            documentWidth: document.documentElement.scrollWidth,
            bodyHasContactClass: document.body.classList.contains('page-contact-us'),
            main: rect(main),
            cardBox: rect(card, main),
            headingText: text(heading),
            headingBox: rect(heading, card),
            sourcePortraitBackground: imageBackground,
            sourceImageColumn: sourceColumns[0] ? rect(sourceColumns[0], sourceRow) : null,
            previewPortraitBox: rect(portrait, card),
            previewPortraitSrc: portrait?.currentSrc ?? null,
            previewPortraitLoaded: Boolean(portrait?.complete && portrait.naturalWidth > 0),
            panelBox: rect(panel, card),
            formBox: rect(form, card),
            formSameOrigin: formUrl?.origin === location.origin,
            formMethod: form?.method.toLowerCase(),
            formFieldCount: fields.length,
            fields,
            visuallyHiddenLabels: form ? [...form.querySelectorAll('.wpforms-field-label')].map((label) => ({
              text: text(label),
              hidden: label.classList.contains('site-contact-visually-hidden'),
              box: rect(label, form),
            })) : [],
            formText: labelText,
            submitText: submit?.value || text(submit),
            submitBox: rect(submit, card),
          };
        }, name === 'preview');
        await page.close();
      }

      const { source, preview } = captures;
      const errors = [];
      const tolerance = width === 1200 ? 8 : 10;
      if (source.documentWidth > width + 1 || preview.documentWidth > width + 1) errors.push(`Horizontal overflow at ${width}px: source=${source.documentWidth}px Preview=${preview.documentWidth}px`);
      if (source.headingText !== 'Kontakt' || preview.headingText !== source.headingText) errors.push(`Contact heading differs: source=${source.headingText} Preview=${preview.headingText}`);
      if (!source.sourcePortraitBackground.includes('Sally-1.jpeg')) errors.push(`Source Contact portrait background is missing: ${source.sourcePortraitBackground}`);
      if (!preview.previewPortraitLoaded || !preview.previewPortraitSrc || new URL(preview.previewPortraitSrc).origin !== new URL(targets.preview).origin) errors.push(`Preview portrait is missing, broken, or off-origin: ${preview.previewPortraitSrc}`);
      if (source.formFieldCount !== 5 || preview.formFieldCount !== 5) errors.push(`Expected four contact fields plus arithmetic CAPTCHA: source=${source.formFieldCount} Preview=${preview.formFieldCount}`);
      for (let index = 0; index < 4; index += 1) {
        if (source.fields[index]?.placeholder !== preview.fields[index]?.placeholder) errors.push(`Preview field ${index + 1} placeholder differs from the source label.`);
        if (!preview.visuallyHiddenLabels[index]?.hidden || preview.visuallyHiddenLabels[index].box.width > 1 || preview.visuallyHiddenLabels[index].box.height > 1) errors.push(`Preview field ${index + 1} lost its accessible, visually-hidden label while matching source placeholders.`);
      }
      if (preview.visuallyHiddenLabels[4]?.hidden) errors.push('The arithmetic CAPTCHA question label must remain visible.');
      if (!source.formSameOrigin || !preview.formSameOrigin || preview.formMethod !== 'post') errors.push('Contact form must retain its same-origin POST behavior.');
      const expectedPreviewFields = [
        ['text', 'wpforms[fields][1]', true],
        ['email', 'wpforms[fields][2]', true],
        ['text', 'wpforms[fields][3]', false],
        ['textarea', 'wpforms[fields][4]', true],
        ['number', 'wpforms[sally_captcha_answer]', true],
      ];
      expectedPreviewFields.forEach(([type, fieldName, required], index) => {
        const field = preview.fields[index];
        if (!field || field.type !== type || field.name !== fieldName || field.required !== required) errors.push(`Preview form behavior changed for field ${fieldName}.`);
      });
      for (const label of ['Name', 'E-Mail Adresse', 'Betreff (optional)', 'Nachricht', 'Senden']) {
        if (!source.formText.includes(label) && !source.fields.some((field) => field.placeholder.includes(label))) errors.push(`Source form is missing ${label}.`);
        if (!preview.formText.includes(label) && !preview.fields.some((field) => field.placeholder.includes(label))) errors.push(`Preview form is missing ${label}.`);
      }
      if (!/\d+\s*\+\s*\d+\s*=/.test(source.formText) || !preview.formText.includes('Sicherheitsfrage')) errors.push('The source arithmetic CAPTCHA and migrated Preview CAPTCHA must both remain visible.');
      const boxComparisons = [
        ['Contact card', source.cardBox, preview.cardBox, ['x', 'y', 'width']],
      ];
      if (width === 1200) {
        boxComparisons.push(
          ['portrait column', source.sourceImageColumn, preview.previewPortraitBox, ['x', 'width']],
          ['Contact form panel', source.panelBox, preview.panelBox, ['x', 'width']],
        );
      }
      for (const [label, expected, actual, fields] of boxComparisons) {
        const difference = compareBox(label, expected, actual, fields, tolerance);
        if (difference) errors.push(difference);
      }
      if (width === 1200) {
        const difference = compareBox('desktop Contact card height', source.cardBox, preview.cardBox, ['height'], 80);
        if (difference) errors.push(difference);
      } else {
        if (!preview.panelBox || !preview.previewPortraitBox || preview.panelBox.y < preview.previewPortraitBox.y + preview.previewPortraitBox.height - 1) errors.push('The mobile Contact form must stack after the portrait without clipping.');
        const button = preview.submitBox;
        if (!button || button.x < 0 || button.x + button.width > (preview.cardBox?.width ?? 0)) errors.push(`The mobile submit button is clipped: ${JSON.stringify(button)}`);
      }
      console.log(`${width}px: source card ${source.cardBox?.width}x${source.cardBox?.height}, Preview ${preview.cardBox?.width}x${preview.cardBox?.height}; ${preview.formFieldCount} fields.`);
      if (errors.length) fail(errors.join('; '));
    }
    console.log('Contact reference visual smoke passed at 1200px and 390px; no forms were submitted.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
