const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const targets = {
  source: 'http://localhost/sallydivi/blog/',
  preview: 'http://127.0.0.1:8787/blog/',
};
const emptyTitle = 'Keine Ergebnisse gefunden';
const emptyCopy = 'Die angeforderte Seite konnte nicht gefunden werden. Versuche, deine Suche zu verfeinern, oder nutze die Navigation oben, um den Beitrag zu finden.';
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
const compareStyle = (label, source, preview) => JSON.stringify(source) === JSON.stringify(preview)
  ? null
  : `${label} style differs: source=${JSON.stringify(source)} Preview=${JSON.stringify(preview)}`;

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
        if (!response || response.status() !== 200) fail(`${name} ${width}px Blog route did not return HTTP 200`);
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
              padding: value.padding,
              background: value.backgroundColor,
              borderRadius: value.borderRadius,
            };
          };
          const main = document.querySelector(isPreview ? 'main.site-main' : '#main-content');
          const heading = main?.querySelector('h1');
          const description = [...(main?.querySelectorAll('p') ?? [])].find((item) => text(item).startsWith('Die angeforderte Seite'));
          const sidebar = document.querySelector(isPreview ? '.site-blog-sidebar' : '#sidebar');
          const search = sidebar?.querySelector('form[role="search"]');
          const searchField = search?.querySelector('input[name="s"]');
          const searchLabel = search?.querySelector('.wp-block-search__label, label');
          const submit = search?.querySelector('button[type="submit"],input[type="submit"]');
          const widgetHeadingElements = [...(sidebar?.querySelectorAll('h2') ?? [])];
          const widgetHeadings = widgetHeadingElements.map(text);
          const commentsMessage = [...(sidebar?.querySelectorAll('*') ?? [])].find((item) => text(item) === 'Es sind keine Kommentare vorhanden.');
          const formUrl = search ? new URL(search.action, location.href) : null;
          const searchFieldBox = rect(searchField, search);
          const submitBox = rect(submit, search);
          const searchFieldVisibleBox = searchFieldBox && submitBox
            ? { ...searchFieldBox, width: Math.max(0, Math.min(searchFieldBox.x + searchFieldBox.width, submitBox.x) - searchFieldBox.x) }
            : null;
          return {
            documentWidth: document.documentElement.scrollWidth,
            articleCount: main?.querySelectorAll('article').length ?? -1,
            main: rect(main),
            headingText: text(heading),
            headingBox: rect(heading, main),
            headingStyle: style(heading),
            descriptionText: text(description),
            descriptionBox: rect(description, main),
            descriptionStyle: style(description),
            sidebarBox: rect(sidebar, main),
            sidebarStyle: style(sidebar),
            searchBox: rect(search, sidebar),
            searchFieldVisibleBox,
            searchLabelBox: rect(searchLabel, search),
            submitBox,
            searchAction: formUrl ? `${formUrl.origin}${formUrl.pathname}` : null,
            searchSameOrigin: formUrl?.origin === location.origin,
            searchMethod: search?.method.toLowerCase(),
            searchFieldName: searchField?.name,
            submitText: submit?.value || text(submit),
            submitStyle: style(submit),
            widgetHeadings,
            widgetHeadingBoxes: widgetHeadingElements.map((item) => rect(item, sidebar)),
            widgetHeadingStyles: widgetHeadingElements.map(style),
            commentsText: text(commentsMessage),
            commentsBox: rect(commentsMessage, sidebar),
            commentsStyle: style(commentsMessage),
          };
        }, name === 'preview');
        await page.close();
      }

      const { source, preview } = captures;
      const errors = [];
      const tolerance = width === 1200 ? 8 : 10;
      if (source.documentWidth > width + 1 || preview.documentWidth > width + 1) errors.push(`Horizontal overflow at ${width}px: source=${source.documentWidth}px Preview=${preview.documentWidth}px`);
      if (source.articleCount !== 0 || preview.articleCount !== 0) errors.push(`Expected empty archives: source=${source.articleCount} Preview=${preview.articleCount}`);
      if (source.headingText !== emptyTitle || preview.headingText !== emptyTitle) errors.push(`Empty-state title differs: source=${source.headingText} Preview=${preview.headingText}`);
      if (source.descriptionText !== emptyCopy || preview.descriptionText !== emptyCopy) errors.push('Empty-state explanatory copy differs from the source.');
      if (JSON.stringify(source.widgetHeadings) !== JSON.stringify(['Neueste Beiträge', 'Neueste Kommentare']) || JSON.stringify(preview.widgetHeadings) !== JSON.stringify(source.widgetHeadings)) errors.push(`Blog sidebar headings differ: source=${JSON.stringify(source.widgetHeadings)} Preview=${JSON.stringify(preview.widgetHeadings)}`);
      if (source.commentsText !== 'Es sind keine Kommentare vorhanden.' || preview.commentsText !== source.commentsText) errors.push(`Recent-comments empty state differs: source=${source.commentsText} Preview=${preview.commentsText}`);
      if (!source.searchSameOrigin || !preview.searchSameOrigin || source.searchMethod !== 'get' || preview.searchMethod !== 'get' || source.searchFieldName !== 's' || preview.searchFieldName !== 's') errors.push('Blog search must remain a local GET search form.');
      if ((source.submitText || '').trim() !== 'Suchen' || (preview.submitText || '').trim() !== source.submitText) errors.push(`Search button differs: source=${source.submitText} Preview=${preview.submitText}`);
      for (const [label, expected, actual, fields] of [
        ['empty-state heading', source.headingBox, preview.headingBox, ['x', 'y', 'width', 'height']],
        ['empty-state copy', source.descriptionBox, preview.descriptionBox, ['x', 'y', 'width', 'height']],
        ['Blog sidebar', source.sidebarBox, preview.sidebarBox, ['x', 'y', 'width', 'height']],
        ['sidebar search', source.searchBox, preview.searchBox, ['x', 'y', 'width', 'height']],
        ['visible search input', source.searchFieldVisibleBox, preview.searchFieldVisibleBox, ['x', 'y', 'width', 'height']],
        ['search button', source.submitBox, preview.submitBox, ['x', 'y', 'width', 'height']],
      ]) {
        const difference = compareBox(label, expected, actual, fields, tolerance);
        if (difference) errors.push(difference);
      }
      if (!preview.searchLabelBox || preview.searchLabelBox.width > 1 || preview.searchLabelBox.height > 1) errors.push(`Search label is visible: ${JSON.stringify(preview.searchLabelBox)}`);
      for (let index = 0; index < source.widgetHeadingBoxes.length; index += 1) {
        const difference = compareBox(`sidebar heading ${index + 1}`, source.widgetHeadingBoxes[index], preview.widgetHeadingBoxes[index], ['x', 'y', 'width', 'height'], tolerance);
        if (difference) errors.push(difference);
        const headingStyleDifference = compareStyle(`sidebar heading ${index + 1}`, source.widgetHeadingStyles[index], preview.widgetHeadingStyles[index]);
        if (headingStyleDifference) errors.push(headingStyleDifference);
      }
      const commentsBoxDifference = compareBox('comments empty state', source.commentsBox, preview.commentsBox, ['x', 'y', 'width', 'height'], tolerance);
      if (commentsBoxDifference) errors.push(commentsBoxDifference);
      for (const [label, expected, actual] of [
        ['empty-state heading', source.headingStyle, preview.headingStyle],
        ['empty-state copy', source.descriptionStyle, preview.descriptionStyle],
        ['sidebar search button', source.submitStyle, preview.submitStyle],
        ['comments empty state', source.commentsStyle, preview.commentsStyle],
      ]) {
        const difference = compareStyle(label, expected, actual);
        if (difference) errors.push(difference);
      }
      console.log(`${width}px: ${preview.headingBox?.width}px content, ${preview.sidebarBox?.width}px sidebar, ${preview.widgetHeadings.length} sidebar widgets.`);
      if (errors.length) fail(errors.join('; '));
    }
    console.log('Blog reference visual smoke passed at 1200px and 390px; no forms were submitted.');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error.message);
  process.exitCode = 1;
});
