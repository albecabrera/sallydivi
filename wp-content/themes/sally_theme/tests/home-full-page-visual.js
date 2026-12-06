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
        const footer = q('.site-footer');
        const signature = (root) => root ? {
          branding: root.querySelector('.footer-branding')?.textContent.trim() || '',
          newsletter: root.querySelector('.newsletter-cta')?.textContent.trim() || '',
          navigation: root.querySelector('.footer-navigation')?.textContent.trim() || '',
          social: [...root.querySelectorAll('.footer-social a')].map((link) => [link.textContent.trim(), link.href]),
          copyright: root.querySelector('.footer-copyright')?.textContent.trim() || '',
          placeholder: root.querySelector('.newsletter-button-placeholder')?.getAttribute('aria-disabled') || '',
        } : null;
        const footerBefore = signature(footer);
        window.__sallyFooterBefore = footerBefore;
        const sections = [...document.querySelectorAll('.sally-divi-placeholder > .sally-divi-section')];
        const hero = q('.sally-home-slide');
        const cards = sections[3]?.querySelectorAll(':scope > .sally-divi-row:nth-child(2) > .sally-divi-column').length || 0;
        return {
          heroHeight: hero?.getBoundingClientRect().height || 0,
          heroColor: hero ? getComputedStyle(hero).backgroundColor : '',
          sectionCount: sections.length,
          cards,
          feedCards: [...document.querySelectorAll('.sally-home-instagram-card')].map((card) => { const link = card.querySelector('a'); const rect = card.getBoundingClientRect(); return { text: link?.textContent.trim() || '', href: link?.href || '', target: link?.getAttribute('target') || '', surface: getComputedStyle(card).backgroundColor, width: rect.width, height: rect.height }; }),
          homeSectionPadding: sections.slice(1, 4).map((section) => { const style = getComputedStyle(section); return { top: style.paddingTop, bottom: style.paddingBottom }; }),
          feedPadding: (() => { const style = getComputedStyle(q('.sally-home-instagram-feed')); return { top: style.paddingTop, bottom: style.paddingBottom }; })(),
          feedMissing: q('.sally-home-instagram-missing')?.textContent.trim() || '',
          feedFollow: (() => { const link = q('.sally-home-instagram-follow .wp-block-button__link'); return link ? { text: link.textContent.trim(), href: link.href, target: link.getAttribute('target') || '', background: getComputedStyle(link).backgroundColor, radius: getComputedStyle(link).borderRadius } : null; })(),
          feedWrapper: Boolean(q('.sally-home-instagram-feed')),
          feedHeadingCount: [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].filter((heading) => heading.textContent.trim().startsWith('Meine letzt')).length,
          feedBeforeContact: Boolean(q('.sally-home-instagram-feed') && sections[5] && (q('.sally-home-instagram-feed').compareDocumentPosition(sections[5]) & Node.DOCUMENT_POSITION_FOLLOWING)),
          feedSurface: q('.sally-home-instagram-feed') ? getComputedStyle(q('.sally-home-instagram-feed')).backgroundColor : '',
          form: Boolean(q('.wpforms-container')),
          contactForm: (() => { const section = sections[5]; const row = section?.querySelector(':scope > .sally-divi-row'); const field = section?.querySelector('input'); const title = section?.querySelector('h2, .wpforms-title'); const sectionStyle = section && getComputedStyle(section); const rowRect = row?.getBoundingClientRect(); return { sectionPadding: sectionStyle?.padding || '', rowWidth: rowRect?.width || 0, rowHeight: rowRect?.height || 0, radius: field ? parseFloat(getComputedStyle(field).borderTopLeftRadius) : 0, title: title?.textContent.trim() || '' }; })(),
          contactPhoto: (() => { const image = sections[5]?.querySelector(':scope > .sally-divi-row > .sally-divi-column:first-child img'); return image ? { sameOrigin: new URL(image.currentSrc || image.src, location.href).origin === location.origin, loaded: Boolean(image.naturalWidth), width: image.getBoundingClientRect().width, height: image.getBoundingClientRect().height } : null; })(),
          overflow: document.documentElement.scrollWidth > window.innerWidth + 1,
          heroImageVisible: Boolean(hero?.querySelector('.wp-block-image') && getComputedStyle(hero.querySelector('.wp-block-image')).display !== 'none'),
          heroImageLoaded: Boolean(hero?.querySelector('.wp-block-image img')?.naturalWidth),
          heroImageGeometry: (() => { const image = hero?.querySelector('.wp-block-image img'); const rect = image?.getBoundingClientRect(); return rect ? { left: rect.left, top: rect.top + scrollY, width: rect.width, height: rect.height } : null; })(),
          heroCopyGeometry: (() => { const copy = hero?.querySelector(':scope > .sally-home-slide-copy'); const rect = copy?.getBoundingClientRect(); return rect ? { left: rect.left, top: rect.top + scrollY, width: rect.width, height: rect.height } : null; })(),
          heroParagraphStyles: [...(hero?.querySelectorAll('.sally-home-slide-copy > p') || [])].map((paragraph) => { const style = getComputedStyle(paragraph); return { fontSize: style.fontSize, lineHeight: style.lineHeight }; }),
          heroHeaderBottom: (() => { const rect = document.querySelector('.site-header')?.getBoundingClientRect(); return rect ? rect.bottom + scrollY : 0; })(),
          heroTitleGeometry: (() => { const heading = hero?.querySelector('h1'); const rect = heading?.getBoundingClientRect(); const style = heading && getComputedStyle(heading); return rect ? { left: rect.left, top: rect.top + scrollY, width: rect.width, height: rect.height, fontSize: style.fontSize, lineHeight: style.lineHeight } : null; })(),
          heroSubheadingStyles: [...(hero?.querySelectorAll(':scope > h3') || [])].map((heading) => { const style = getComputedStyle(heading); return { fontSize: style.fontSize, lineHeight: style.lineHeight }; }),
          heroImageRight: hero?.querySelector('.wp-block-image')?.getBoundingClientRect().right || 0,
          heroTextLeft: hero?.querySelector('h1')?.getBoundingClientRect().left || 0,
          sectionHeadingSize: parseFloat(getComputedStyle(sections[3]?.querySelector('h2')).fontSize || '0'),
          editorialHeadingSize: parseFloat(getComputedStyle(sections[1]?.querySelector(':scope > .sally-divi-column:nth-child(2) > .sally-divi-row-inner:first-child h3')).fontSize || '0'),
          bulletHeadingSizes: [...(sections[1]?.querySelectorAll(':scope > .sally-divi-column:nth-child(2) > .sally-divi-row-inner:nth-child(2) h3') || [])].map((e) => parseFloat(getComputedStyle(e).fontSize)),
          checks: [...(sections[1]?.querySelectorAll('.sally-home-check') || [])].map((check) => { const item = check.closest('.sally-divi-column-inner'); const label = item?.querySelector(':scope > h3'); const rect = item?.getBoundingClientRect(); const icon = check.getBoundingClientRect(); return { visible: getComputedStyle(check).display !== 'none' && icon.width > 0, itemLeft: rect?.left || 0, itemTop: rect?.top || 0, itemBottom: rect?.bottom || 0, parentDisplay: getComputedStyle(item?.parentElement).display, labelLeft: label?.getBoundingClientRect().left || 0, labelTop: label?.getBoundingClientRect().top || 0, iconRight: icon.right, labelSize: parseFloat(getComputedStyle(label).fontSize || '0') }; }),
          editorialCta: (() => { const p = sections[1]?.querySelector(':scope > .sally-divi-column:nth-child(2) > .sally-divi-row-inner:nth-child(2) > .sally-divi-column-inner:first-child p'); return p ? { text: p.textContent.trim(), className: p.className, linked: Boolean(p.closest('a')), background: getComputedStyle(p).backgroundColor, color: getComputedStyle(p).color, padding: getComputedStyle(p).padding } : null; })(),
          counterBadge: (() => { const badge = sections[2]?.querySelector('.sally-home-counter'); const image = sections[2]?.querySelector(':scope > .sally-divi-column:first-child img'); const b = badge?.getBoundingClientRect(); const i = image?.getBoundingClientRect(); return badge ? { text: badge.innerText.split('\n').map((line) => line.trim()).filter(Boolean).join(' '), position: getComputedStyle(badge).position, background: getComputedStyle(badge).backgroundColor, color: getComputedStyle(badge).color, width: b?.width || 0, imageLeft: i?.left || 0, imageTop: i?.top || 0, imageBottom: i?.bottom || 0, left: b?.left || 0, top: b?.top || 0 } : null; })(),
          offerCardHeight: sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) > .sally-divi-column')?.getBoundingClientRect().height || 0,
          offerGeometry: [...(sections[3]?.querySelectorAll(':scope > .sally-divi-row:nth-child(2) > .sally-divi-column') || [])].map((card) => { const cardRect = card.getBoundingClientRect(); const arrowRect = card.querySelector('.sally-home-arrow a')?.getBoundingClientRect(); const style = getComputedStyle(card); const image = card.querySelector('img')?.getBoundingClientRect(); return { width: cardRect.width, height: cardRect.height, padding: style.padding, imageWidth: image?.width || 0, imageHeight: image?.height || 0, arrowOffset: arrowRect ? cardRect.bottom - arrowRect.bottom : -1, borderWidth: parseFloat(style.borderBottomWidth), borderStyle: style.borderBottomStyle }; }),
          offerRowGeometry: [...(sections[3]?.querySelectorAll(':scope > .sally-divi-row') || [])].slice(0, 2).map((row) => { const style = getComputedStyle(row); const rect = row.getBoundingClientRect(); return { width: rect.width, padding: style.padding, marginTop: style.marginTop }; }),
          offerImageVisible: Boolean(sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) img') && getComputedStyle(sections[3].querySelector(':scope > .sally-divi-row:nth-child(2) img')).display !== 'none'),
          offerImageLoaded: Boolean(sections[3]?.querySelector(':scope > .sally-divi-row:nth-child(2) img')?.naturalWidth),
          arrows: [...document.querySelectorAll('.sally-home-arrow a')].map((link) => { const r = link.getBoundingClientRect(); return { local: new URL(link.href, location.href).origin === location.origin, visible: getComputedStyle(link).display !== 'none' && r.width > 0 && r.height > 0, round: Math.abs(r.width - r.height) < 1 }; }),
          contactHeading: sections[5]?.querySelector('h2')?.textContent.trim() || '',
          editorialImageHeight: sections[1]?.querySelector(':scope > .sally-divi-column:first-child img')?.getBoundingClientRect().height || 0,
          editorialImageGeometry: sections.slice(1, 3).map((section) => { const image = section.querySelector(':scope > .sally-divi-column:first-child img'); const rect = image?.getBoundingClientRect(); return { width: rect?.width || 0, height: rect?.height || 0 }; }),
          footerBefore,
          footerSurface: footer ? getComputedStyle(footer).backgroundColor : '',
          newsletterSurface: footer ? getComputedStyle(footer.querySelector('.newsletter-cta')).backgroundColor : '',
          newsletterButtonSurface: footer ? getComputedStyle(footer.querySelector('.newsletter-button-placeholder')).backgroundColor : '',
          newsletterBox: footer ? { width: footer.querySelector('.newsletter-cta')?.getBoundingClientRect().width || 0, height: footer.querySelector('.newsletter-cta')?.getBoundingClientRect().height || 0, radius: parseFloat(getComputedStyle(footer.querySelector('.newsletter-cta')).borderTopLeftRadius) } : null,
          socialSurface: footer ? getComputedStyle(footer.querySelector('.footer-social')).backgroundColor : '',
          footerText: footer ? getComputedStyle(footer).color : '',
          footerSocial: [...(footer?.querySelectorAll('.footer-social a') || [])].map((link) => { const r = link.getBoundingClientRect(); return { text: link.textContent.trim(), href: link.href, width: r.width, height: r.height, background: getComputedStyle(link).backgroundColor, radius: getComputedStyle(link).borderRadius, icon: getComputedStyle(link, '::before').content }; }),
          newsletterForm: Boolean(footer?.querySelector('.newsletter-cta form')),
          newsletterDisabled: footer?.querySelector('.newsletter-button-placeholder')?.getAttribute('aria-disabled') === 'true',
        };
      });
      if (result.sectionCount < 6 || !result.form || result.cards !== 3 || !result.contactPhoto?.sameOrigin || !result.contactPhoto.loaded) throw new Error(`${width}px Home content/contact photo/form incomplete: ${JSON.stringify(result)}`);
      const spacingFailures = [];
      const sourceSectionPadding = width === 1200 ? '80px' : '40px';
      if (result.homeSectionPadding.some((padding) => padding.top !== sourceSectionPadding || padding.bottom !== sourceSectionPadding)) spacingFailures.push(`Home section padding should be ${sourceSectionPadding}: ${JSON.stringify(result.homeSectionPadding)}`);
      if (result.feedPadding.top !== '0px' || result.feedPadding.bottom !== '0px') spacingFailures.push(`Feed wrapper should not duplicate section padding: ${JSON.stringify(result.feedPadding)}`);
      if (result.feedCards.some((card) => Math.abs(card.width - card.height) > 2)) spacingFailures.push(`Feed cards should use responsive square geometry: ${JSON.stringify(result.feedCards.map(({ width: cardWidth, height }) => ({ width: cardWidth, height })))}`);
      if (spacingFailures.length) throw new Error(`${width}px Home visual spacing regression: ${spacingFailures.join('; ')}`);
      if (!result.feedWrapper || result.feedHeadingCount !== 1 || !result.feedBeforeContact || result.feedSurface !== 'rgb(250, 249, 249)' || result.feedCards.length !== 4 || result.feedCards.some((card) => card.text !== '◎Beitrag ansehen' || card.target || card.surface !== 'rgb(196, 162, 167)' || !/^https:\/\/www\.instagram\.com\/(?:p|reel|tv)\/[A-Za-z0-9._-]+\/?(?:\?[^#]*)?$/.test(card.href)) || result.feedMissing) throw new Error(`${width}px Home Instagram feed order/wrapper/style/cards invalid: ${JSON.stringify(result.feedCards)}`);
      if (result.heroColor !== 'rgb(196, 162, 167)') throw new Error(`${width}px Home hero rose surface mismatch: ${result.heroColor}`);
      if (!result.feedFollow || result.feedFollow.text !== 'Auf Instagram folgen' || result.feedFollow.target || result.feedFollow.href !== result.footerBefore.social.find(([label]) => label === 'Instagram')?.[1] || result.feedFollow.background !== 'rgb(196, 162, 167)' || result.feedFollow.radius !== '999px') throw new Error(`${width}px Home Instagram follow CTA does not reuse the existing configured local profile link: ${JSON.stringify(result.feedFollow)}`);
      if (result.footerSurface !== 'rgb(255, 255, 255)' || result.footerText !== 'rgb(23, 23, 23)') throw new Error(`${width}px Home footer surface/text mismatch: ${result.footerSurface}/${result.footerText}`);
      if (result.newsletterSurface !== 'rgba(0, 0, 0, 0)' || result.newsletterButtonSurface !== 'rgb(196, 162, 167)' || result.newsletterBox.width <= 0 || result.newsletterBox.height <= 0 || result.newsletterBox.radius !== 0) throw new Error(`${width}px Home newsletter CTA box mismatch: ${JSON.stringify(result.newsletterBox)}`);
      if (result.socialSurface !== 'rgb(255, 255, 255)') throw new Error(`${width}px Home social surface mismatch: ${result.socialSurface}`);
      if (result.newsletterForm || !result.newsletterDisabled) throw new Error(`${width}px Home newsletter disabled/inactive semantics changed`);
      if (!result.heroImageVisible || !result.heroImageLoaded) throw new Error(`${width}px Home portrait is not visible and loaded: ${JSON.stringify(result)}`);
      if (result.heroHeight < (width === 390 ? 750 : 540) || result.heroHeight > (width === 390 ? 790 : 1000)) throw new Error(`${width}px hero height mismatch: ${result.heroHeight}`);
      if (!result.heroImageGeometry || !result.heroTitleGeometry || result.heroImageGeometry.top < result.heroHeaderBottom) throw new Error(`${width}px hero image must appear below the site logo: ${JSON.stringify({ image: result.heroImageGeometry, headerBottom: result.heroHeaderBottom })}`);
      if (width === 1200 && (!result.heroCopyGeometry || result.heroImageGeometry.left + result.heroImageGeometry.width + 32 > result.heroCopyGeometry.left || Math.abs(result.heroImageGeometry.top + result.heroImageGeometry.height / 2 - (result.heroCopyGeometry.top + result.heroCopyGeometry.height / 2)) > 60)) throw new Error(`Desktop hero must align image left and copy right on a shared vertical center: ${JSON.stringify({ image: result.heroImageGeometry, copy: result.heroCopyGeometry })}`);
      if (width === 390 && (!result.heroCopyGeometry || Math.abs(result.heroImageGeometry.left + result.heroImageGeometry.width / 2 - width / 2) > 2 || result.heroCopyGeometry.top < result.heroImageGeometry.top + result.heroImageGeometry.height)) throw new Error(`Mobile hero must stack a centered image above its copy: ${JSON.stringify({ image: result.heroImageGeometry, copy: result.heroCopyGeometry })}`);
      if (width === 390 && (Math.abs(result.heroImageGeometry.top - 100) > 2 || Math.abs(result.heroImageGeometry.width - 300) > 2 || Math.abs(result.heroImageGeometry.height - 300) > 2 || Math.abs(result.heroTitleGeometry.left - 23) > 2 || Math.abs(result.heroTitleGeometry.top - 450) > 2 || Math.abs(result.heroTitleGeometry.width - 343) > 2 || Math.abs(result.heroTitleGeometry.height - 82) > 2 || result.heroTitleGeometry.fontSize !== '30px' || result.heroTitleGeometry.lineHeight !== '36px' || result.heroParagraphStyles.some((style) => style.fontSize !== '22px' || style.lineHeight !== '26.4px'))) throw new Error(`Mobile hero does not match the requested stacked layout: ${JSON.stringify({ image: result.heroImageGeometry, copy: result.heroCopyGeometry, title: result.heroTitleGeometry, paragraphs: result.heroParagraphStyles })}`);
      if (width === 1200 && result.sectionHeadingSize < 30) throw new Error(`Desktop section heading remains too small: ${result.sectionHeadingSize}px`);
      if (width === 1200 && result.editorialHeadingSize < 36) throw new Error(`Desktop editorial heading remains too small: ${result.editorialHeadingSize}px`);
      if (width === 1200 && result.bulletHeadingSizes.some((size) => size > 24)) throw new Error(`Desktop bullet headings are oversized: ${result.bulletHeadingSizes.join(',')}px`);
      if (result.checks.length !== 2 || result.checks.some((check) => !check.visible || check.labelSize > 16 || check.labelLeft < check.iconRight || Math.abs(check.labelTop - check.itemTop) > 20) || Math.abs(result.checks[0].itemLeft - result.checks[1].itemLeft) > 2 || result.checks[1].itemTop < result.checks[0].itemBottom - 2) throw new Error(`Home checks are not a vertically aligned, non-overlapping list: ${JSON.stringify(result.checks)}`);
      if (!result.editorialCta || result.editorialCta.text !== 'Erfahre mehr' || result.editorialCta.linked || result.editorialCta.background !== 'rgb(196, 162, 167)') throw new Error(`Home source CTA text/style/no-link preservation failed: ${JSON.stringify(result.editorialCta)}`);
      if (!result.counterBadge || result.counterBadge.text !== '10+ Jahre Erfahrung' || result.counterBadge.position !== (width === 1200 ? 'absolute' : 'static') || result.counterBadge.background !== 'rgb(196, 162, 167)' || result.counterBadge.color !== 'rgb(255, 255, 255)' || (width === 1200 ? result.counterBadge.left >= result.counterBadge.imageLeft || result.counterBadge.top < result.counterBadge.imageTop || result.counterBadge.top >= result.counterBadge.imageBottom : Math.abs(result.counterBadge.left - result.counterBadge.imageLeft) > 2 || result.counterBadge.top < result.counterBadge.imageBottom - 2)) throw new Error(`Home counter is not the final-value rose image badge: ${JSON.stringify(result.counterBadge)}`);
      const expectedOfferWidth = width === 1200 ? 338 : 351;
      const expectedRowPadding = width === 1200 ? '24px 0px' : '30px 0px';
      const offerFailures = [];
      if (result.offerRowGeometry.length !== 2 || result.offerRowGeometry.some((row) => row.padding !== expectedRowPadding) || result.offerRowGeometry[1].marginTop !== '-35px') offerFailures.push(`row spacing ${JSON.stringify(result.offerRowGeometry)}`);
      if (result.offerGeometry.length !== 3 || result.offerGeometry.some((card) => Math.abs(card.width - expectedOfferWidth) > 2 || card.height < 800 || card.height > 840 || card.padding !== '30px' || Math.abs(card.imageWidth - 238) > 1 || Math.abs(card.imageHeight - 300) > 1)) offerFailures.push(`card/image geometry ${JSON.stringify(result.offerGeometry)}`);
      if (result.offerGeometry.length !== 3 || result.offerGeometry.some((card) => card.borderWidth < 1 || card.borderStyle !== 'solid') || Math.max(...result.offerGeometry.map((card) => card.arrowOffset)) - Math.min(...result.offerGeometry.map((card) => card.arrowOffset)) > 2) offerFailures.push(`border/arrow alignment ${JSON.stringify(result.offerGeometry)}`);
      if (offerFailures.length) throw new Error(`${width}px source offer mismatch: ${offerFailures.join('; ')}`);
      if (result.footerSurface !== 'rgb(255, 255, 255)' || result.newsletterSurface !== 'rgba(0, 0, 0, 0)' || result.newsletterButtonSurface !== 'rgb(196, 162, 167)') throw new Error(`Home footer/newsletter surfaces mismatch: ${result.footerSurface}/${result.newsletterSurface}/${result.newsletterButtonSurface}`);
      if (result.footerSocial.length !== 2 || result.footerSocial.some((link) => !['Instagram', 'Facebook'].includes(link.text) || link.width !== 36 || link.height !== 36 || link.background !== 'rgb(5, 5, 5)' || link.radius !== '50%' || !link.icon || link.icon === 'none')) throw new Error(`Home social links are not accessible round icon controls: ${JSON.stringify(result.footerSocial)}`);
      if (width === 1200 && (!result.offerImageVisible || !result.offerImageLoaded)) throw new Error('Desktop offer image is not visible and loaded');
      if (result.arrows.length !== 3 || result.arrows.some((arrow) => !arrow.local || !arrow.visible || !arrow.round)) throw new Error(`Home arrows are not visible, round, and local: ${JSON.stringify(result.arrows)}`);
      if (result.contactHeading !== 'Kontakt') throw new Error(`Contact heading mismatch: ${result.contactHeading}`);
      if (width === 1200 && result.contactForm.radius < 12) throw new Error(`Contact fields are not compact rounded controls: ${result.contactForm.radius}px`);
      const expectedContactPadding = width === 1200 ? '80px 0px' : '40px 0px';
      const expectedContactWidth = width === 1200 ? 900 : 312;
      if (result.contactForm.sectionPadding !== expectedContactPadding || Math.abs(result.contactForm.rowWidth - expectedContactWidth) > 2 || Math.abs(result.contactForm.rowHeight - 590) > 2) throw new Error(`${width}px source contact layout mismatch: ${JSON.stringify(result.contactForm)}`);
      if (width === 1200 && result.editorialImageHeight < 500) throw new Error(`First editorial image remains too short: ${result.editorialImageHeight}px`);
      const expectedEditorialImages = width === 1200 ? [[510, 630], [510, 821]] : [[351, 294], [351, 439]];
      if (result.editorialImageGeometry.length !== 2 || result.editorialImageGeometry.some((image, index) => Math.abs(image.width - expectedEditorialImages[index][0]) > 2 || Math.abs(image.height - expectedEditorialImages[index][1]) > 2)) throw new Error(`${width}px source editorial image geometry mismatch: ${JSON.stringify(result.editorialImageGeometry)}`);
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
        const signature = (root) => root ? {
          branding: root.querySelector('.footer-branding')?.textContent.trim() || '',
          newsletter: root.querySelector('.newsletter-cta')?.textContent.trim() || '',
          navigation: root.querySelector('.footer-navigation')?.textContent.trim() || '',
          social: [...root.querySelectorAll('.footer-social a')].map((link) => [link.textContent.trim(), link.href]),
          copyright: root.querySelector('.footer-copyright')?.textContent.trim() || '',
          placeholder: root.querySelector('.newsletter-button-placeholder')?.getAttribute('aria-disabled') || '',
        } : null;
        const result = { button: getComputedStyle(button).display !== 'none', widget: getComputedStyle(widget).display !== 'none', fallbackIcon: getComputedStyle(icon).display !== 'none', footerPreserved: JSON.stringify(signature(document.querySelector('.site-footer'))) === JSON.stringify(window.__sallyFooterBefore) };
        button.remove(); widget.remove(); fallbackRoot.remove(); return result;
      });
      if (!editorSafe.button || !editorSafe.widget || !editorSafe.fallbackIcon || !editorSafe.footerPreserved) throw new Error(`Editor-safe/content preservation regression: ${JSON.stringify(editorSafe)}`);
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
