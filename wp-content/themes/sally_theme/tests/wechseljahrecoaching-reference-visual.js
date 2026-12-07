const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const targets = {
  source: 'http://localhost/sallydivi/wechseljahrecoaching/',
  preview: 'http://127.0.0.1:8787/wechseljahrecoaching/',
};
const fail = (message) => { throw new Error(message); };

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
        await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
        await page.waitForTimeout(200);
        captures[name] = await page.evaluate((isPreview) => {
          const rect = (element, relativeTo) => {
            if (!element) return null;
            const box = element.getBoundingClientRect();
            const origin = relativeTo ? relativeTo.getBoundingClientRect() : { x: 0, y: -scrollY };
            return {
              x: Math.round(box.x - origin.x),
              y: Math.round(box.y + scrollY - (origin.y + scrollY)),
              width: Math.round(box.width),
              height: Math.round(box.height),
            };
          };
          const heading = [...document.querySelectorAll('h1')].find((item) => item.textContent.replace(/\s+/g, ' ').trim() === 'Dein 1:1 Wechseljahrecoaching');
          const row = heading?.closest(isPreview ? '.sally-divi-row' : '.et_pb_row');
          const columns = [...(row?.querySelectorAll(isPreview ? ':scope > .sally-divi-column' : ':scope .et_pb_column') ?? [])];
          const imageColumn = columns.find((column) => column.querySelector('img'));
          const textColumn = heading?.closest(isPreview ? '.sally-divi-column' : '.et_pb_column');
          const images = [...(row?.querySelectorAll('img') ?? [])];
          const bodyCopy = [...(textColumn?.querySelectorAll('p') ?? [])].find((item) => item.textContent.startsWith('Die Wechseljahre sind mehr'));
          const bodyCopyStyle = bodyCopy ? getComputedStyle(bodyCopy) : null;
          const secondHeading = [...(row?.querySelectorAll('h2') ?? [])].find((item) => item.textContent.trim() === 'So begleite ich dich');
          const cta = [...(row?.querySelectorAll('a') ?? [])].find((link) => link.innerText.trim() === 'Termin anfragen');
          const ctaStyle = cta ? getComputedStyle(cta) : null;
          return {
            documentWidth: document.documentElement.scrollWidth,
            row: rect(row),
            imageColumn: rect(imageColumn, row),
            textColumn: rect(textColumn, row),
            heading: heading ? {
              ...rect(heading, row),
              fontSize: parseFloat(getComputedStyle(heading).fontSize),
              fontFamily: getComputedStyle(heading).fontFamily.trim(),
            } : null,
            bodyCopyStyle: bodyCopyStyle ? {
              family: bodyCopyStyle.fontFamily,
              size: parseFloat(bodyCopyStyle.fontSize),
              weight: bodyCopyStyle.fontWeight,
              lineHeight: parseFloat(bodyCopyStyle.lineHeight),
              color: bodyCopyStyle.color,
            } : null,
            images: images.map((image) => ({
              ...rect(image, row),
              loaded: image.complete && image.naturalWidth > 0,
              sameOrigin: new URL(image.currentSrc || image.src, location.href).origin === location.origin,
            })),
            secondHeading: secondHeading ? {
              ...rect(secondHeading, row),
              fontSize: parseFloat(getComputedStyle(secondHeading).fontSize),
              fontFamily: getComputedStyle(secondHeading).fontFamily.trim()
            } : null,
            cta: cta ? {
              ...rect(cta, row),
              visible: ctaStyle.display !== 'none',
              style: {
                fontFamily: ctaStyle.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
                fontSize: ctaStyle.fontSize,
                fontWeight: ctaStyle.fontWeight,
                lineHeight: ctaStyle.lineHeight,
                borderRadius: ctaStyle.borderRadius,
                backgroundColor: ctaStyle.backgroundColor,
                boxShadow: ctaStyle.boxShadow,
                padding: ctaStyle.padding,
              },
            } : null,
          };
        }, name === 'preview');
        await page.close();
      }

      const { source, preview } = captures;
      const errors = [];
      const tolerance = width === 1200 ? 12 : 10;
      if (!source.row || !preview.row || !preview.heading) errors.push('The reference or Preview coaching layout is missing its content row or title.');
      if (preview.documentWidth > width + 1) errors.push(`Preview overflows ${width}px: ${preview.documentWidth}px`);
      if (source.images.length !== 2 || preview.images.length !== 2) errors.push(`Expected two coaching portraits; source=${source.images.length} Preview=${preview.images.length}`);
      if (preview.images.some((image) => !image.loaded || !image.sameOrigin)) errors.push(`A Preview portrait failed or left the Preview origin: ${JSON.stringify(preview.images)}`);
      if (source.row && preview.row && Math.abs(source.row.width - preview.row.width) > tolerance) errors.push(`Coaching row width differs: source=${source.row.width}px Preview=${preview.row.width}px`);
      if (source.imageColumn && preview.imageColumn && Math.abs(source.imageColumn.y - preview.imageColumn.y) > tolerance) errors.push(`Portrait column top offset differs: source=${source.imageColumn.y}px Preview=${preview.imageColumn.y}px`);
      if (source.textColumn && preview.textColumn && (Math.abs(source.textColumn.y - preview.textColumn.y) > tolerance || Math.abs(source.textColumn.width - preview.textColumn.width) > tolerance)) errors.push(`Copy column geometry differs: source=${JSON.stringify(source.textColumn)} Preview=${JSON.stringify(preview.textColumn)}`);
      if (source.images.length === 2 && preview.images.length === 2) for (let index = 0; index < 2; index += 1) {
        for (const dimension of ['x', 'y', 'width', 'height']) {
          if (Math.abs(source.images[index][dimension] - preview.images[index][dimension]) > tolerance) errors.push(`Portrait ${index + 1} ${dimension} differs: source=${source.images[index][dimension]}px Preview=${preview.images[index][dimension]}px`);
        }
      }
      if (Math.abs(preview.heading.fontSize - source.heading.fontSize) > 2 || Math.abs(preview.heading.height - source.heading.height) > tolerance || preview.heading.fontFamily !== source.heading.fontFamily) errors.push(`Coaching title geometry or font differs: source=${JSON.stringify(source.heading)} Preview=${JSON.stringify(preview.heading)}`);
      if (!source.bodyCopyStyle || !preview.bodyCopyStyle || JSON.stringify(source.bodyCopyStyle) !== JSON.stringify(preview.bodyCopyStyle)) errors.push(`Coaching body typography differs: source=${JSON.stringify(source.bodyCopyStyle)} Preview=${JSON.stringify(preview.bodyCopyStyle)}`);
      if (!source.secondHeading || !preview.secondHeading || Math.abs(source.secondHeading.height - preview.secondHeading.height) > tolerance || source.secondHeading.fontFamily !== preview.secondHeading.fontFamily) errors.push(`Coaching section heading differs: source=${JSON.stringify(source.secondHeading)} Preview=${JSON.stringify(preview.secondHeading)}`);
      if (!source.cta || !preview.cta?.visible || ['x', 'y', 'width', 'height'].some((dimension) => Math.abs(source.cta[dimension] - preview.cta[dimension]) > tolerance) || JSON.stringify(source.cta.style) !== JSON.stringify(preview.cta.style)) errors.push(`Appointment CTA geometry or style differs: source=${JSON.stringify(source.cta)} Preview=${JSON.stringify(preview.cta)}`);
      console.log(`${width}px source=${JSON.stringify(source)} preview=${JSON.stringify(preview)}`);
      if (errors.length) fail(errors.join('; '));
    }
    console.log('Wechseljahrecoaching reference visual smoke passed at 1200px and 390px.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
