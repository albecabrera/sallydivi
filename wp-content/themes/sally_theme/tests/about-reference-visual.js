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
          const storyTextColumn = isPreview
            ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(2) > .sally-divi-column:nth-child(2)')
            : [...document.querySelectorAll('.et_pb_section_1 .et_pb_column')].filter((column) => column.innerText.includes('Meine persönliche Geschichte') && column.innerText.includes('Ganzheitlich denken. Individuell begleiten.')).sort((a, b) => a.getBoundingClientRect().height - b.getBoundingClientRect().height).pop();
          const experienceColumn = isPreview ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(2) > .sally-divi-column:first-child') : null;
          const experienceCounter = isPreview ? experienceColumn?.querySelector('.sally-divi-column-inner') : document.querySelector('.et_pb_section_1 .et_pb_number_counter');
          const counterValue = isPreview ? experienceCounter?.querySelector('p') : experienceCounter?.querySelector('.percent-value');
          const counterLabel = isPreview ? experienceCounter?.querySelector('p:nth-of-type(2)') : experienceCounter?.querySelector('h3.title');
          const offerSection = isPreview
            ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(3)')
            : document.querySelector('.et_pb_section_2');
          const offerCards = isPreview
            ? [...document.querySelectorAll('.sally-divi-placeholder > .sally-divi-section:nth-child(3) > .sally-divi-row:nth-child(2) > .sally-divi-column')]
            : [...document.querySelectorAll('.et_pb_section_2 .et_pb_blurb')];
          const rawIconArtifacts = isPreview
            ? [...document.querySelectorAll('.sally-divi-placeholder *')].filter((element) => ['N', '5'].includes(element.textContent.trim()) && element.children.length === 0 && element.getBoundingClientRect().width > 0).map((element) => ({ text: element.textContent.trim(), fontSize: parseFloat(getComputedStyle(element).fontSize), replacement: getComputedStyle(element, '::before').content }))
            : [];
          return {
            documentWidth: document.documentElement.scrollWidth,
            hero: rect(hero),
            storySection: rect(isPreview ? document.querySelector('.sally-divi-placeholder > .sally-divi-section:nth-child(2)') : document.querySelector('.et_pb_section_1')),
            heroTitle: { ...rect(heroHeading), fontSize: parseFloat(getComputedStyle(heroHeading).fontSize), lineHeight: getComputedStyle(heroHeading).lineHeight, weight: getComputedStyle(heroHeading).fontWeight },
            storyTitle: { ...rect(storyHeading), fontSize: parseFloat(getComputedStyle(storyHeading).fontSize) },
            servicesTitle: { ...rect(servicesHeading), fontSize: parseFloat(getComputedStyle(servicesHeading).fontSize) },
            storyImage: rect(storyImage),
            storyTextColumn: rect(storyTextColumn),
            experienceCounter: {
              box: rect(experienceCounter),
              value: { box: rect(counterValue), display: counterValue ? getComputedStyle(counterValue).display : 'missing', text: counterValue?.textContent.trim() ?? '' },
              label: { box: rect(counterLabel), display: counterLabel ? getComputedStyle(counterLabel).display : 'missing', text: counterLabel?.textContent.trim() ?? '' },
            },
            offerSection: rect(offerSection),
            offerCards: offerCards.map((card) => ({ ...rect(card), background: getComputedStyle(card).backgroundColor, borderBottom: getComputedStyle(card).borderBottomWidth })),
            rawIconArtifacts,
            images: isPreview ? [...document.querySelectorAll('.sally-divi-placeholder img')].map((image) => ({ loaded: image.complete && image.naturalWidth > 0, sameOrigin: new URL(image.currentSrc || image.src, location.href).origin === location.origin })) : [],
          };
        }, name === 'preview');
        await page.close();
      }

      const homePage = await browser.newPage({ viewport: { width, height: 900 } });
      await homePage.route('**/*', (route) => {
        const hostname = new URL(route.request().url()).hostname;
        return ['localhost', '127.0.0.1'].includes(hostname) ? route.continue() : route.abort();
      });
      const homeResponse = await homePage.goto('http://127.0.0.1:8787/', { waitUntil: 'networkidle' });
      if (!homeResponse || homeResponse.status() !== 200) fail(`Home ${width}px route did not return HTTP 200`);
      const homeCookieAccept = homePage.locator('#bh-cookie-accept');
      if (await homeCookieAccept.count()) await homeCookieAccept.click();
      captures.home = await homePage.evaluate(() => {
        const rect = (element) => {
          if (!element) return null;
          const box = element.getBoundingClientRect();
          return { x: Math.round(box.x), y: Math.round(box.y + scrollY), width: Math.round(box.width), height: Math.round(box.height) };
        };
        const section = [...document.querySelectorAll('.sally-divi-placeholder > .sally-divi-section')].find((item) => item.innerText.includes('Die Wechseljahre sind mehr als nur Hormone'));
        const [imageColumn, copyColumn] = [...(section?.querySelectorAll(':scope > .sally-divi-column') ?? [])];
        const headline = [...(copyColumn?.querySelectorAll('h1,h2,h3') ?? [])][0];
        return { section: rect(section), image: rect(imageColumn?.querySelector('img')), copy: rect(copyColumn), headline: headline ? { ...rect(headline), fontSize: parseFloat(getComputedStyle(headline).fontSize) } : null };
      });
      await homePage.close();

      const { source, preview, home } = captures;
      const errors = [];
      if (!preview.hero || !preview.heroTitle || !preview.storyTitle || !preview.servicesTitle || !preview.storyImage) errors.push('Preview is missing an expected About hero, heading, or portrait.');
      if (preview.documentWidth > width + 1) errors.push(`Preview overflows ${width}px: ${preview.documentWidth}px`);
      if (preview.images.some((image) => !image.loaded || !image.sameOrigin)) errors.push(`About image failed or left the Preview origin at ${width}px: ${JSON.stringify(preview.images)}`);
      if (Math.abs(preview.heroTitle.fontSize - source.heroTitle.fontSize) > 1) errors.push(`Hero title size differs: source=${source.heroTitle.fontSize}px preview=${preview.heroTitle.fontSize}px`);
      if (Math.abs(preview.hero.height - source.hero.height) > (width === 1200 ? 30 : 40)) errors.push(`Hero height differs: source=${source.hero.height}px preview=${preview.hero.height}px`);
      if (!home.section || !home.image || !home.copy || !home.headline) errors.push('Home image/text reference layout is missing.');
      if (home.section && Math.abs(preview.storySection.width - home.section.width) > 4) errors.push(`About story width differs from Home: Home=${home.section.width}px About=${preview.storySection.width}px`);
      if (home.image && (Math.abs(preview.storyImage.width - home.image.width) > 4 || Math.abs(preview.storyImage.height - home.image.height) > 8)) errors.push(`About portrait proportions differ from Home: Home=${JSON.stringify(home.image)} About=${JSON.stringify(preview.storyImage)}`);
      if (home.copy && Math.abs(preview.storyTextColumn.width - home.copy.width) > 4) errors.push(`About text width differs from Home: Home=${home.copy.width}px About=${preview.storyTextColumn.width}px`);
      if (home.headline && Math.abs(preview.storyTitle.fontSize - home.headline.fontSize) > 1) errors.push(`About story heading size differs from Home: Home=${home.headline.fontSize}px About=${preview.storyTitle.fontSize}px`);
      if (width === 1200 && Math.abs(preview.storyTextColumn.height - preview.storyImage.height) > 60) errors.push(`Desktop story text/image heights differ: image=${preview.storyImage.height}px text=${preview.storyTextColumn.height}px`);
      if (Math.abs(preview.servicesTitle.fontSize - source.servicesTitle.fontSize) > 1) errors.push(`Services heading size differs: source=${source.servicesTitle.fontSize}px preview=${preview.servicesTitle.fontSize}px`);
      if (!preview.experienceCounter.value.box?.width || preview.experienceCounter.value.display === 'none' || !preview.experienceCounter.value.text.includes('10')) errors.push('The About experience count is missing or hidden.');
      if (Math.abs(preview.experienceCounter.box.y - preview.storyImage.y - 24) > 12) errors.push('The About experience badge overlaps the portrait at the wrong offset.');
      if (!preview.experienceCounter.label.box?.width || preview.experienceCounter.label.display === 'none' || !preview.experienceCounter.label.text.includes('Jahre Erfahrung') || preview.experienceCounter.label.box.x < preview.experienceCounter.box.x || preview.experienceCounter.label.box.x + preview.experienceCounter.label.box.width > preview.experienceCounter.box.x + preview.experienceCounter.box.width) errors.push(`The About experience label is clipped or hidden: ${JSON.stringify(preview.experienceCounter)}`);
      if (preview.servicesTitle.y - (preview.storyTextColumn.y + preview.storyTextColumn.height) > 220) errors.push(`Excessive gap between the story layout and next section: ${preview.servicesTitle.y - (preview.storyTextColumn.y + preview.storyTextColumn.height)}px`);
      if (Math.abs(preview.offerSection.height - source.offerSection.height) > (width === 1200 ? 100 : 140)) errors.push(`Offer section height differs: source=${source.offerSection.height}px preview=${preview.offerSection.height}px`);
      if (preview.offerCards.length !== 3) errors.push(`Expected three About offer cards, found ${preview.offerCards.length}`);
      if (preview.offerCards.some((card) => card.background === 'rgba(0, 0, 0, 0)' || card.borderBottom === '0px')) errors.push('About offer cards are missing their visible surface/bottom accent.');
      if (home.image && home.copy && Math.abs((preview.storyTextColumn.y - preview.storyImage.y) - (home.copy.y - home.image.y)) > 6 && width === 1200) errors.push('Desktop About text top offset differs from the Home image/text layout.');
      if (home.image && home.copy && Math.abs(preview.storyTextColumn.y - preview.storyImage.y - preview.storyImage.height - (home.copy.y - home.image.y - home.image.height)) > 6 && width === 390) errors.push('Mobile About text/image gap differs from the Home image/text layout.');
      if (preview.offerCards.length === source.offerCards.length) for (let index = 0; index < source.offerCards.length; index += 1) {
        if (Math.abs((preview.offerCards[index].y - preview.offerSection.y) - (source.offerCards[index].y - source.offerSection.y)) > 12) errors.push(`Offer card ${index + 1} is vertically misaligned within its section.`);
        if (Math.abs(preview.offerCards[index].width - source.offerCards[index].width) > 12) errors.push(`Offer card ${index + 1} width differs from source.`);
      }
      if (preview.rawIconArtifacts.length !== 5 || preview.rawIconArtifacts.some((icon) => icon.fontSize !== 0 || icon.replacement !== (icon.text === 'N' ? '"✓"' : '"›"'))) errors.push(`About Preview has raw icon glyphs or missing replacements: ${JSON.stringify(preview.rawIconArtifacts)}`);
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
