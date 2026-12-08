const { chromium } = require('/tmp/sally-browser-qa/runtime/node_modules/playwright');

const PREVIEW = 'http://127.0.0.1:8787';
const CHROMIUM = '/tmp/sally-browser-qa/browsers/chromium-1255/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing';
const ROUTES = [
  '/',
  '/ueber-uns/',
  '/services/',
  '/onlinekurs/',
  '/wechseljahrecoaching/',
  '/contact-us/',
  '/blog/',
  '/datenschutz/',
  '/impressum/',
];
const EXPECTED_MENU = ['Home', 'Über mich', 'Meine Angebote', 'Blog', 'Kontakt'];
const errors = [];

(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: CHROMIUM });
  try {
    for (const width of [1200, 390]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      await page.route('**/*', (route) => ['localhost', '127.0.0.1'].includes(new URL(route.request().url()).hostname) ? route.continue() : route.abort());

      for (const routePath of ROUTES) {
        const response = await page.goto(`${PREVIEW}${routePath}`, { waitUntil: 'networkidle' });
        if (!response || response.status() !== 200) {
          errors.push(`${width}px ${routePath}: expected HTTP 200, got ${response?.status() ?? 'no response'}`);
          continue;
        }

        const state = await page.evaluate(() => {
          const footer = document.querySelector('.site-footer');
          if (!footer) return { missing: true, documentWidth: document.documentElement.scrollWidth };
          const rect = footer.getBoundingClientRect();
          const style = getComputedStyle(footer);
          const newsletter = footer.querySelector('.newsletter-cta');
          const profile = footer.querySelector('.footer-profile');
          const navigation = footer.querySelector('.footer-navigation');
          const meta = footer.querySelector('.footer-meta');
          const positions = [newsletter, profile, navigation, meta].map((element) => element ? [...footer.querySelectorAll('*')].indexOf(element) : -1);
          const menu = navigation ? [...navigation.querySelectorAll('ul > li > a')]
            .filter((link) => link.closest('ul') === navigation.querySelector('ul'))
            .map((link) => link.textContent.trim()) : [];
          const visibleSubmenuLinks = navigation ? [...navigation.querySelectorAll('.sub-menu a')]
            .filter((link) => {
              const linkStyle = getComputedStyle(link);
              const linkRect = link.getBoundingClientRect();
              return 'none' !== linkStyle.display && 'hidden' !== linkStyle.visibility && linkRect.width > 0 && linkRect.height > 0;
            }).length : 0;
          const legalLinks = meta ? [...meta.querySelectorAll('.footer-legal-navigation a')]
            .map((link) => ({ text: link.textContent.trim(), href: link.href })) : [];
          const socialLinks = profile ? [...profile.querySelectorAll('.footer-social a')]
            .map((link) => ({ label: link.getAttribute('aria-label'), iconCount: link.querySelectorAll('svg').length })) : [];
          const logo = profile?.querySelector('.footer-logo a');
          const logoImage = logo?.querySelector('img');
          const card = profile?.getBoundingClientRect();
          const cardStyle = profile ? getComputedStyle(profile) : null;
          const title = newsletter?.querySelector('h2')?.textContent.trim() ?? '';
          const body = newsletter?.querySelector('p')?.textContent.trim() ?? '';
          return {
            documentWidth: document.documentElement.scrollWidth,
            background: style.backgroundColor,
            color: style.color,
            borderTopWidth: parseFloat(style.borderTopWidth),
            footerWidth: rect.width,
            profileExists: Boolean(profile),
            profileWidth: card?.width ?? 0,
            profileBorder: cardStyle?.borderStyle ?? 'none',
            logoHref: logo?.href ?? '',
            logoLoaded: Boolean(logoImage?.complete && logoImage?.naturalWidth),
            socialLinks,
            menu,
            visibleSubmenuLinks,
            legalLinks,
            title,
            body,
            warning: newsletter?.querySelector('.newsletter-warning')?.textContent.trim() ?? '',
            formCount: newsletter?.querySelectorAll('form').length ?? 0,
            placeholderDisabled: newsletter?.querySelector('.newsletter-button-placeholder')?.getAttribute('aria-disabled') ?? '',
            orderedSections: positions.every((position) => position >= 0) && positions.every((position, index) => index === 0 || positions[index - 1] < position),
          };
        });

        const prefix = `${width}px ${routePath}`;
        if (state.missing) errors.push(`${prefix}: global footer is missing.`);
        if (state.documentWidth > width) errors.push(`${prefix}: horizontal overflow (${state.documentWidth}px).`);
        if (state.background !== 'rgb(0, 0, 0)') errors.push(`${prefix}: footer background is ${state.background}, expected black.`);
        if (state.color !== 'rgb(255, 255, 255)') errors.push(`${prefix}: footer text color is ${state.color}, expected white.`);
        if (state.borderTopWidth > 0) errors.push(`${prefix}: the Divi footer should not inherit the theme accent border.`);
        if (!state.profileExists || state.profileWidth > 360 || state.profileBorder === 'none') errors.push(`${prefix}: centered logo/social profile card is missing or oversized.`);
        if (!state.logoHref || new URL(state.logoHref).pathname !== '/' || !state.logoLoaded) errors.push(`${prefix}: footer logo is missing, broken, or not linked Home.`);
        if (state.socialLinks.length !== 2 || state.socialLinks.some((link) => !link.label || link.iconCount !== 1)) errors.push(`${prefix}: accessible Facebook/Instagram icon links are incomplete.`);
        if (JSON.stringify(state.menu) !== JSON.stringify(EXPECTED_MENU)) errors.push(`${prefix}: footer menu differs from Divi (${JSON.stringify(state.menu)}).`);
        if (state.visibleSubmenuLinks > 0) errors.push(`${prefix}: offer submenu links should not appear in the Divi footer menu.`);
        for (const legal of ['Impressum', 'Datenschutz']) {
          if (!state.legalLinks.some((link) => link.text === legal && new URL(link.href).origin === PREVIEW)) errors.push(`${prefix}: same-origin ${legal} link is missing.`);
        }
        if (!state.title.startsWith('"Werde Teil unserer Community') || !state.body.includes('über 100.000 Interessierte sind schon dabei')) errors.push(`${prefix}: source newsletter heading/body copy is incomplete.`);
        if (!state.warning.includes('Newsletter-Ziel ist nicht konfiguriert') || state.formCount !== 0 || state.placeholderDisabled !== 'true') errors.push(`${prefix}: blocked newsletter placeholder behavior changed.`);
        if (!state.orderedSections) errors.push(`${prefix}: CTA, profile, menu, and legal row are missing or out of order.`);
      }

      await page.close();
    }
  } finally {
    await browser.close();
  }

  if (errors.length) {
    console.error(errors.join('\n'));
    process.exitCode = 1;
  } else {
    console.log(`Global footer visual smoke passed on ${ROUTES.length} Preview routes at 1200px and 390px; no forms or providers were contacted.`);
  }
})().catch((error) => {
  console.error(error.message);
  process.exit(1);
});
