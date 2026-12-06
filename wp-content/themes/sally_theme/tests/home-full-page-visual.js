const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

(async () => {
  const browser = await chromium.launch({
    headless: true,
    executablePath: '/tmp/sally-browser-qa/browsers/chromium-1255/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing',
  });
  try {
    for (const width of [1200, 390]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const response = await page.goto('http://127.0.0.1:8787/', { waitUntil: 'networkidle' });
      if (!response || response.status() !== 200) throw new Error(`${width}px Home did not return HTTP 200`);
      const cookie = page.locator('#bh-cookie-accept');
      if (await cookie.count()) await cookie.click();
      await page.waitForTimeout(1500);
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
      await page.waitForTimeout(500);
      await page.evaluate(() => window.scrollTo(0, 0));
      const result = await page.evaluate(() => {
        const q = (selector) => document.querySelector(selector);
        const sections = [...document.querySelectorAll('.sally-divi-placeholder > .sally-divi-section')];
        const hero = q('.sally-home-slide');
        const cards = sections[3]?.querySelectorAll(':scope > .sally-divi-row:nth-child(2) > .sally-divi-column').length || 0;
        return {
          heroHeight: hero?.getBoundingClientRect().height || 0,
          heroColor: hero ? getComputedStyle(hero).backgroundColor : '',
          sectionCount: sections.length,
          cards,
          form: Boolean(q('.wpforms-container')),
          contactForm: (() => { const section = sections[5]; const row = section?.querySelector(':scope > .sally-divi-row'); const field = section?.querySelector('input'); const title = section?.querySelector('h2, .wpforms-title'); return { rowHeight: row?.getBoundingClientRect().height || 0, radius: field ? parseFloat(getComputedStyle(field).borderTopLeftRadius) : 0, title: title?.textContent.trim() || '' }; })(),
          contactPhoto: (() => { const image = sections[5]?.querySelector(':scope > .sally-divi-row > .sally-divi-column:first-child img'); return image ? { sameOrigin: new URL(image.currentSrc || image.src, location.href).origin === location.origin, loaded: Boolean(image.naturalWidth), width: image.getBoundingClientRect().width, height: image.getBoundingClientRect().height } : null; })(),
          overflow: document.documentElement.scrollWidth > window.innerWidth + 1,
          heroImageVisible: Boolean(hero?.querySelector('.wp-block-image') && getComputedStyle(hero.querySelector('.wp-block-image')).display !== 'none'),
          heroImageLoaded: Boolean(hero?.querySelector('.wp-block-image img')?.naturalWidth),
          heroImageRight: hero?.querySelector('.wp-block-image')?.getBoundingClientRect().right || 0,
          heroTextLeft: hero?.querySelector('h1')?.getBoundingClientRect().left || 0,
          sectionHeadingSize: parseFloat(getComputedStyle(sections[3]?.querySelector('h2')).fontSize || '0'),
          editorialHeadingSize: parseFloat(getComputedStyle(sections[1]?.querySelector(':scope > .sally-divi-column:nth-child(2) > .sally-divi-row-inner:first-child h3')).fontSize || '0'),
          bulletHeadingSizes: [...(sections[1]?.querySelectorAll(':scope > .sally-divi-column:nth-child(2) > .sally-divi-row-inner:nth-child(2) h3') || [])].map((e) => parseFloat(getComputedStyle(e).fontSize)),
          checks: [...document.querySelectorAll('.sally-home-check')].map((check) => ({ visible: getComputedStyle(check).display !== 'none' && check.getBoundingClientRect().width > 0, parentGrid: getComputedStyle(check.parentElement.parentElement).display === 'grid', labelSize: parseFloat(getComputedStyle(check.parentElement.parentElement.querySelector('h3')).fontSize) })),
          offerCardHeight: sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) > .sally-divi-column')?.getBoundingClientRect().height || 0,
          offerImageVisible: Boolean(sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) img') && getComputedStyle(sections[3].querySelector(':scope > .sally-divi-row:nth-child(2) img')).display !== 'none'),
          offerImageLoaded: Boolean(sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) img')?.naturalWidth),
          arrows: [...document.querySelectorAll('.sally-home-arrow a')].map((link) => { const r = link.getBoundingClientRect(); return { local: new URL(link.href, location.href).origin === location.origin, visible: getComputedStyle(link).display !== 'none' && r.width > 0 && r.height > 0, round: Math.abs(r.width - r.height) < 1 }; }),
          contactHeading: sections[5]?.querySelector('h2')?.textContent.trim() || '',
          editorialImageHeight: sections[1]?.querySelector(':scope > .sally-divi-column:first-child img')?.getBoundingClientRect().height || 0,
        };
      });
      if (result.sectionCount < 6 || !result.form || result.cards !== 3 || !result.contactPhoto?.sameOrigin || !result.contactPhoto.loaded) throw new Error(`${width}px Home content/contact photo/form incomplete: ${JSON.stringify(result)}`);
      if (result.heroColor !== 'rgb(196, 162, 167)') throw new Error(`${width}px Home hero rose surface mismatch: ${result.heroColor}`);
      if (!result.heroImageVisible || !result.heroImageLoaded) throw new Error(`${width}px Home portrait is not visible and loaded: ${JSON.stringify(result)}`);
      if (result.heroHeight < 520 || result.heroHeight > (width === 390 ? 700 : 560)) throw new Error(`${width}px hero height mismatch: ${result.heroHeight}`);
      if (width === 1200 && result.heroTextLeft <= result.heroImageRight) throw new Error(`Desktop hero text overlaps portrait: text=${result.heroTextLeft}, imageRight=${result.heroImageRight}`);
      if (width === 1200 && result.sectionHeadingSize < 30) throw new Error(`Desktop section heading remains too small: ${result.sectionHeadingSize}px`);
      if (width === 1200 && result.editorialHeadingSize < 36) throw new Error(`Desktop editorial heading remains too small: ${result.editorialHeadingSize}px`);
      if (width === 1200 && result.bulletHeadingSizes.some((size) => size > 24)) throw new Error(`Desktop bullet headings are oversized: ${result.bulletHeadingSizes.join(',')}px`);
      if (result.checks.length !== 2 || result.checks.some((check) => !check.visible || !check.parentGrid || check.labelSize > 16)) throw new Error(`Home checks are misaligned or labels oversized: ${JSON.stringify(result.checks)}`);
      if (width === 1200 && result.offerCardHeight < 700) throw new Error(`Desktop offer cards remain too short: ${result.offerCardHeight}px`);
      if (width === 1200 && (!result.offerImageVisible || !result.offerImageLoaded)) throw new Error('Desktop offer image is not visible and loaded');
      if (result.arrows.length !== 3 || result.arrows.some((arrow) => !arrow.local || !arrow.visible || !arrow.round)) throw new Error(`Home arrows are not visible, round, and local: ${JSON.stringify(result.arrows)}`);
      if (result.contactHeading !== 'Kontakt') throw new Error(`Contact heading mismatch: ${result.contactHeading}`);
      if (width === 1200 && result.contactForm.radius < 12) throw new Error(`Contact fields are not compact rounded controls: ${result.contactForm.radius}px`);
      if (width === 1200 && result.contactForm.rowHeight > 620) throw new Error(`Contact card remains too tall: ${result.contactForm.rowHeight}px`);
      if (width === 1200 && result.editorialImageHeight < 500) throw new Error(`First editorial image remains too short: ${result.editorialImageHeight}px`);
      if (!result.contactForm.title) throw new Error('Contact form heading is missing');
      if (width === 390 && result.overflow) throw new Error('Mobile Home overflows horizontally');
      const focusVisible = await page.evaluate(() => { const link = document.querySelector('.sally-home-arrow a'); link.focus({ focusVisible: true }); const style = getComputedStyle(link); return style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) >= 2; });
      if (!focusVisible) throw new Error('Home arrow focus-visible treatment is missing');
      const editorSafe = await page.evaluate(() => {
        const hero = document.querySelector('.sally-home-slide');
        const button = document.createElement('div'); button.className = 'wp-block-button'; button.innerHTML = '<a class="wp-block-button__link" href="/editor-added">Added CTA</a>'; hero.append(button);
        const widgets = document.querySelector('.site-footer .footer-widgets');
        const widget = document.createElement('div'); widget.className = 'footer-widget'; widget.textContent = 'Configured widget'; widgets.append(widget);
        const fallbackRoot = document.createElement('div'); fallbackRoot.className = 'sally-divi-placeholder';
        for (let i = 0; i < 5; i++) fallbackRoot.append(document.createElement('section'));
        const section = document.createElement('section'); const row = document.createElement('div'); row.className = 'sally-divi-row'; const column = document.createElement('div'); column.className = 'sally-divi-column'; const icon = document.createElement('div'); icon.className = 'contact-mail-icon'; column.append(icon); row.append(column); section.append(row); fallbackRoot.append(section); document.body.append(fallbackRoot);
        const result = { button: getComputedStyle(button).display !== 'none', widget: getComputedStyle(widget).display !== 'none', fallbackIcon: getComputedStyle(icon).display !== 'none' };
        button.remove(); widget.remove(); fallbackRoot.remove(); return result;
      });
      if (!editorSafe.button || !editorSafe.widget || !editorSafe.fallbackIcon) throw new Error(`Editor-safe visibility regression: ${JSON.stringify(editorSafe)}`);
      const menuLinks = page.locator('.site-navigation .site-menu > li > a');
      if (width === 1200) {
        if (await menuLinks.count() < 4 || !(await page.locator('.site-navigation').isVisible())) throw new Error('Desktop primary menu is not visible');
      } else {
        const toggle = page.locator('.site-menu-toggle');
        await toggle.click();
        if (!(await page.locator('.site-navigation').isVisible())) throw new Error('Mobile primary menu did not open');
        await page.keyboard.press('Escape');
        if (await page.locator('.site-navigation').isVisible()) throw new Error('Mobile primary menu did not close on Escape');
      }
      await page.screenshot({ path: `/tmp/sally-browser-qa/home-full-${width}.png`, fullPage: true });
      console.log(`${width}px: sections=${result.sectionCount}, cards=${result.cards}, form=yes, hero=${result.heroHeight}px, overflow=${result.overflow}`);
      await page.close();
    }
  } finally { await browser.close(); }
})().catch((error) => { console.error(error.message); process.exitCode = 1; });
