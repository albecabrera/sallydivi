const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const targets = {
  source: 'http://localhost/sallydivi/ueber-uns/',
  preview: 'http://127.0.0.1:8787/ueber-uns/',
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
        if (!response || response.status() !== 200) fail(`${name} ${width}px About route did not return HTTP 200`);
        if (name === 'preview') {
          const accept = page.locator('#bh-cookie-accept');
          if (await accept.count()) await accept.click();
        }
        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        await page.waitForTimeout(300);
        captures[name] = await page.evaluate((isPreview) => {
          const rect = (element) => {
            if (!element) return null;
            const box = element.getBoundingClientRect();
            return { x: Math.round(box.x), y: Math.round(box.y + scrollY), width: Math.round(box.width), height: Math.round(box.height) };
          };
          const findHeading = (text) => [...document.querySelectorAll('h1,h2,h3')].find((heading) => heading.textContent.replace(/\s+/g, ' ').trim() === text);
          const hero = isPreview
            ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:first-child .sally-divi-section')
            : document.querySelector('.et_pb_fullwidth_header_0');
          const heroHeading = findHeading('Klarheit in den Wechseljahren. Verstehen statt nur funktionieren.');
          const storyHeading = findHeading('Meine persönliche Geschichte');
          const servicesHeading = findHeading('So arbeite ich mit dir');
          const storyImage = isPreview
            ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(2) > .sally-divi-column:first-child img')
            : document.querySelector('.social_about_img img');
          return {
            documentWidth: document.documentElement.scrollWidth,
            hero: rect(hero),
            storySection: rect(isPreview ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(2)') : document.querySelector('.et_pb_section_1')),
            heroTitle: { ...rect(heroHeading), fontSize: parseFloat(getComputedStyle(heroHeading).fontSize), lineHeight: getComputedStyle(heroHeading).lineHeight, weight: getComputedStyle(heroHeading).fontWeight },
            storyTitle: { ...rect(storyHeading), fontSize: parseFloat(getComputedStyle(storyHeading).fontSize) },
            servicesTitle: { ...rect(servicesHeading), fontSize: parseFloat(getComputedStyle(servicesHeading).fontSize) },
            storyImage: rect(storyImage),
            images: isPreview ? [...document.querySelectorAll('.sally-divi-placeholder img')].map((image) => ({ loaded: image.complete && image.naturalWidth > 0, sameOrigin: new URL(image.currentSrc || image.src, location.href).origin === location.origin })) : [],
          };
        }, name === 'preview');
        await page.close();
      }

      const { source, preview } = captures;
      const errors = [];
      if (!preview.hero || !preview.heroTitle || !preview.storyTitle || !preview.servicesTitle || !preview.storyImage) errors.push('Preview is missing an expected About hero, heading, or portrait.');
      if (preview.documentWidth > width + 1) errors.push(`Preview overflows ${width}px: ${preview.documentWidth}px`);
      if (preview.images.some((image) => !image.loaded || !image.sameOrigin)) errors.push(`About image failed or left the Preview origin at ${width}px: ${JSON.stringify(preview.images)}`);
      if (Math.abs(preview.heroTitle.fontSize - source.heroTitle.fontSize) > 1) errors.push(`Hero title size differs: source=${source.heroTitle.fontSize}px preview=${preview.heroTitle.fontSize}px`);
      if (Math.abs(preview.hero.height - source.hero.height) > (width === 1200 ? 30 : 40)) errors.push(`Hero height differs: source=${source.hero.height}px preview=${preview.hero.height}px`);
      if (Math.abs(preview.storySection.height - source.storySection.height) > (width === 1200 ? 40 : 60)) errors.push(`Story section height differs: source=${source.storySection.height}px preview=${preview.storySection.height}px`);
      if (Math.abs(preview.storyTitle.fontSize - source.storyTitle.fontSize) > 1) errors.push(`Story heading size differs: source=${source.storyTitle.fontSize}px preview=${preview.storyTitle.fontSize}px`);
      if (Math.abs(preview.servicesTitle.fontSize - source.servicesTitle.fontSize) > 1) errors.push(`Services heading size differs: source=${source.servicesTitle.fontSize}px preview=${preview.servicesTitle.fontSize}px`);
      if (Math.abs(preview.storyImage.width - source.storyImage.width) > 24) errors.push(`Portrait width differs: source=${source.storyImage.width}px preview=${preview.storyImage.width}px`);
      if (width === 1200 && Math.abs(preview.hero.width - source.hero.width) > 40) errors.push(`Desktop hero width differs: source=${source.hero.width}px preview=${preview.hero.width}px`);
      if (width === 390 && preview.hero.width > width + 1) errors.push(`Mobile hero exceeds viewport: ${preview.hero.width}px`);
      console.log(`${width}px source=${JSON.stringify(source)} preview=${JSON.stringify(preview)}`);
      if (errors.length) fail(errors.join('; '));
    }
    console.log('About reference visual smoke passed at 1200px and 390px.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
