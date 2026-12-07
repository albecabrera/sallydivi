const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const targets = {
  source: 'http://localhost/sallydivi/onlinekurs/',
  preview: 'http://127.0.0.1:8787/onlinekurs/',
};
const fail = (message) => { throw new Error(message); };
const closeEnough = (label, source, preview, fields, tolerance) => {
  if (!source || !preview) return `${label} is missing: source=${JSON.stringify(source)} Preview=${JSON.stringify(preview)}`;
  for (const field of fields) {
    if (Math.abs(source[field] - preview[field]) > tolerance) {
      return `${label} ${field} differs: source=${source[field]} Preview=${preview[field]}`;
    }
  }
  return null;
};
const sameStyle = (label, source, preview) => JSON.stringify(source) === JSON.stringify(preview)
  ? null
  : `${label} typography differs: source=${JSON.stringify(source)} Preview=${JSON.stringify(preview)}`;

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
        if (!response || response.status() !== 200) fail(`${name} ${width}px route did not return HTTP 200`);
        if (name === 'preview') {
          const accept = page.locator('#bh-cookie-accept');
          if (await accept.count()) await accept.click();
        }
        await page.evaluate(() => document.fonts.ready);
        captures[name] = await page.evaluate((isPreview) => {
          const sectionSelector = isPreview ? '.sally-divi-section' : '.et_pb_section';
          const rowSelector = isPreview ? '.sally-divi-row' : '.et_pb_row';
          const columnSelector = isPreview ? '.sally-divi-column' : '.et_pb_column';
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
          const text = (element) => element?.textContent.replace(/\s+/g, ' ').trim() ?? '';
          const byText = (root, selector, expected) => [...root.querySelectorAll(selector)].find((element) => text(element) === expected);
          const style = (element) => {
            if (!element) return null;
            const value = getComputedStyle(element);
            return {
              family: value.fontFamily,
              size: parseFloat(value.fontSize),
              weight: value.fontWeight,
              lineHeight: parseFloat(value.lineHeight),
              color: value.color,
              textAlign: value.textAlign,
              background: value.backgroundColor,
              borderRadius: value.borderRadius,
              padding: value.padding,
              boxShadow: value.boxShadow,
            };
          };
          const sectionFor = (element) => element?.closest(sectionSelector);
          const rowFor = (element) => element?.closest(rowSelector);
          const columnFor = (element) => element?.closest(columnSelector);
          const metrics = (element, relativeTo = null) => ({ box: rect(element, relativeTo), style: style(element) });
          const heroTitle = byText(document, 'h1', 'Der Hormonclub');
          const featureTitle = byText(document, 'h2', 'Das bekommst du im Hormonclub');
          const connectTitle = byText(document, 'h2', 'Bleib in Verbindung');
          const heroColumn = columnFor(heroTitle);
          const featureHeaderColumn = columnFor(featureTitle);
          const connectColumn = columnFor(connectTitle);
          const heroSection = sectionFor(heroTitle);
          const featureSection = sectionFor(featureTitle);
          const connectSection = sectionFor(connectTitle);
          const featureRows = [...featureSection.querySelectorAll(`:scope > ${rowSelector}`)];
          const cardRow = featureRows[1];
          const cardTitles = ['Fundiertes Wissen', 'Ganzheitlicher Blick', 'Community & Austausch'];
          const cards = cardTitles.map((label) => {
            const heading = byText(cardRow, 'h3', label);
            const column = columnFor(heading);
            const copy = [...column.querySelectorAll('p')].find((item) => text(item).startsWith(label === 'Fundiertes Wissen' ? 'Sachliche Einordnung' : label === 'Ganzheitlicher Blick' ? 'Schlaf, Stress' : 'Ein Raum für Frauen'));
            return {
              box: rect(column, cardRow),
              style: style(column),
              heading: metrics(heading, column),
              copy: metrics(copy, column),
              copyText: text(copy),
            };
          });
          const heroRows = [...heroSection.querySelectorAll(`:scope > ${rowSelector}`)];
          const connectRow = rowFor(connectTitle);
          const label = byText(heroColumn, 'p', 'Hormonclub');
          const heroCopy = [...heroColumn.querySelectorAll('p')].find((item) => text(item).startsWith('Fundierte Informationen'));
          const featureLabel = byText(featureHeaderColumn, 'p', 'Was dich erwartet');
          const connectCopy = [...connectColumn.querySelectorAll('p')].find((item) => text(item).startsWith('Folge mir für regelmäßige Tipps'));
          const cta = (label) => [...document.querySelectorAll('a')].find((link) => text(link) === label);
          const featureStyle = getComputedStyle(featureSection);
          return {
            documentWidth: document.documentElement.scrollWidth,
            viewportWidth: innerWidth,
            heroSection: { box: rect(heroSection), background: getComputedStyle(heroSection).backgroundColor },
            heroRow: rect(heroRows[0]),
            heroColumn: rect(heroColumn, heroRows[0]),
            heroLabel: metrics(label, heroColumn),
            heroTitle: metrics(heroTitle, heroColumn),
            heroCopy: metrics(heroCopy, heroColumn),
            heroCopyText: text(heroCopy),
            heroCta: metrics(cta('Jetzt dabei sein'), heroColumn),
            heroCtaHref: cta('Jetzt dabei sein')?.getAttribute('href'),
            featureSection: { box: rect(featureSection), background: featureStyle.backgroundColor },
            featureHeaderRow: rect(featureRows[0]),
            featureHeaderColumn: rect(featureHeaderColumn, featureRows[0]),
            featureLabel: metrics(featureLabel, featureHeaderColumn),
            featureTitle: metrics(featureTitle, featureHeaderColumn),
            cardRow: rect(cardRow),
            cards,
            connectSection: { box: rect(connectSection), background: getComputedStyle(connectSection).backgroundColor },
            connectRow: rect(connectRow),
            connectColumn: rect(connectColumn, connectRow),
            connectTitle: metrics(connectTitle, connectColumn),
            connectCopy: metrics(connectCopy, connectColumn),
            connectCopyText: text(connectCopy),
            connectLinks: [...connectCopy.querySelectorAll('a')].map((link) => ({ text: text(link), href: link.getAttribute('href') })),
            connectCta: metrics(cta('Kontakt aufnehmen'), connectColumn),
            connectCtaHref: cta('Kontakt aufnehmen')?.getAttribute('href'),
          };
        }, name === 'preview');
        for (const [key, label] of [['heroCtaHover', 'Jetzt dabei sein'], ['connectCtaHover', 'Kontakt aufnehmen']]) {
          const button = page.getByRole('link', { name: label });
          if (await button.count()) {
            await button.hover();
            await page.waitForTimeout(300);
            captures[name][key] = await button.evaluate((element) => {
              const value = getComputedStyle(element);
              return { background: value.backgroundColor, color: value.color, transform: value.transform };
            });
          }
        }
        await page.close();
      }

      const { source, preview } = captures;
      const errors = [];
      const tolerance = width === 1200 ? 8 : 10;
      if (preview.documentWidth > width + 1) errors.push(`Preview overflows ${width}px: ${preview.documentWidth}px`);
      for (const [label, expected, actual] of [
        ['hero section', source.heroSection, preview.heroSection],
        ['feature section', source.featureSection, preview.featureSection],
        ['contact section', source.connectSection, preview.connectSection],
      ]) {
        const difference = closeEnough(label, expected.box, actual.box, ['x', 'width'], 1);
        if (difference) errors.push(difference);
      }
      for (const [label, expected, actual, fields] of [
        ['hero row', source.heroRow, preview.heroRow, ['x', 'width', 'height']],
        ['hero column', source.heroColumn, preview.heroColumn, ['x', 'y', 'width', 'height']],
        ['hero title', source.heroTitle.box, preview.heroTitle.box, ['x', 'y', 'width', 'height']],
        ['hero copy', source.heroCopy.box, preview.heroCopy.box, ['x', 'y', 'width', 'height']],
        ['join CTA', source.heroCta.box, preview.heroCta.box, ['x', 'y', 'width', 'height']],
        ['feature header row', source.featureHeaderRow, preview.featureHeaderRow, ['x', 'width', 'height']],
        ['feature title', source.featureTitle.box, preview.featureTitle.box, ['x', 'y', 'width', 'height']],
        ['card row', source.cardRow, preview.cardRow, ['x', 'width', 'height']],
        ['contact row', source.connectRow, preview.connectRow, ['x', 'width', 'height']],
        ['contact title', source.connectTitle.box, preview.connectTitle.box, ['x', 'y', 'width', 'height']],
        ['contact copy', source.connectCopy.box, preview.connectCopy.box, ['x', 'y', 'width', 'height']],
        ['contact CTA', source.connectCta.box, preview.connectCta.box, ['x', 'y', 'width', 'height']],
      ]) {
        const difference = closeEnough(label, expected, actual, fields, tolerance);
        if (difference) errors.push(difference);
      }
      for (const [label, expected, actual] of [
        ['hero eyebrow', source.heroLabel.style, preview.heroLabel.style],
        ['hero heading', source.heroTitle.style, preview.heroTitle.style],
        ['hero copy', source.heroCopy.style, preview.heroCopy.style],
        ['join CTA', source.heroCta.style, preview.heroCta.style],
        ['feature eyebrow', source.featureLabel.style, preview.featureLabel.style],
        ['feature heading', source.featureTitle.style, preview.featureTitle.style],
        ['contact heading', source.connectTitle.style, preview.connectTitle.style],
        ['contact copy', source.connectCopy.style, preview.connectCopy.style],
        ['contact CTA', source.connectCta.style, preview.connectCta.style],
      ]) {
        const difference = sameStyle(label, expected, actual);
        if (difference) errors.push(difference);
      }
      if (source.featureSection.background !== preview.featureSection.background) errors.push(`Feature section surface differs: source=${source.featureSection.background} Preview=${preview.featureSection.background}`);
      for (const [label, sourceSection, previewSection] of [
        ['hero-to-features', source.heroSection, preview.heroSection],
        ['features-to-contact', source.featureSection, preview.featureSection],
      ]) {
        const sourceGap = (label === 'hero-to-features' ? source.featureSection : source.connectSection).box.y - (sourceSection.box.y + sourceSection.box.height);
        const previewGap = (label === 'hero-to-features' ? preview.featureSection : preview.connectSection).box.y - (previewSection.box.y + previewSection.box.height);
        if (Math.abs(sourceGap - previewGap) > 1) errors.push(`${label} section gap differs: source=${sourceGap}px Preview=${previewGap}px`);
      }
      if (source.heroCopyText !== preview.heroCopyText || source.connectCopyText !== preview.connectCopyText) errors.push('Hormonclub page copy differs from the reference.');
      if (source.heroCtaHref !== preview.heroCtaHref || source.connectCtaHref !== preview.connectCtaHref) errors.push('Hormonclub CTA destinations differ from the reference.');
      if (JSON.stringify(source.connectLinks) !== JSON.stringify(preview.connectLinks)) errors.push('Hormonclub social link text or destinations differ from the reference.');
      if (source.cards.length !== 3 || preview.cards.length !== 3) errors.push(`Expected three feature cards; source=${source.cards.length} Preview=${preview.cards.length}`);
      for (let index = 0; index < Math.min(source.cards.length, preview.cards.length); index += 1) {
        const a = source.cards[index];
        const b = preview.cards[index];
        for (const [label, expected, actual, fields] of [
          [`card ${index + 1}`, a.box, b.box, ['x', 'y', 'width', 'height']],
          [`card ${index + 1} title`, a.heading.box, b.heading.box, ['x', 'y', 'width', 'height']],
          [`card ${index + 1} copy`, a.copy.box, b.copy.box, ['x', 'y', 'width', 'height']],
        ]) {
          const difference = closeEnough(label, expected, actual, fields, tolerance);
          if (difference) errors.push(difference);
        }
        if (a.copyText !== b.copyText) errors.push(`Card ${index + 1} copy differs from the reference.`);
        for (const [label, expected, actual] of [
          [`card ${index + 1} surface`, a.style, b.style],
          [`card ${index + 1} heading`, a.heading.style, b.heading.style],
          [`card ${index + 1} copy`, a.copy.style, b.copy.style],
        ]) {
          const difference = sameStyle(label, expected, actual);
          if (difference) errors.push(difference);
        }
      }
      for (const key of ['heroCtaHover', 'connectCtaHover']) {
        if (JSON.stringify(source[key]) !== JSON.stringify(preview[key])) errors.push(`${key} behavior differs: source=${JSON.stringify(source[key])} Preview=${JSON.stringify(preview[key])}`);
      }
      console.log(`${width}px: ${preview.heroRow.width}px hero, ${preview.cards.length} feature cards, ${preview.connectRow.width}px contact; reference geometry, copy and styles match.`);
      if (errors.length) fail(errors.join('; '));
    }
    console.log('Hormonclub reference visual smoke passed at 1200px and 390px.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
