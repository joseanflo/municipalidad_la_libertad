// GET-only: same navigation in normal, no-JS and blocked-Bootstrap modes.
const assert = require('node:assert/strict');
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const url = 'http://localhost/municipalidad_la_libertad/pages/municipalidad.php';
const luminance = rgb => rgb.map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4)
  .reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
(async () => {
  const browser = await chromium.launch({ headless: true, channel: 'msedge' });
  try {
    for (const mode of ['normal', 'no-js', 'bootstrap-blocked']) {
      for (const width of [390, 768, 1280]) {
        const context = await browser.newContext({ javaScriptEnabled: mode !== 'no-js', viewport: { width, height: 900 }, reducedMotion: 'reduce' });
        try {
          if (mode === 'bootstrap-blocked') await context.route('**/bootstrap.bundle.min.js', route => route.abort());
          const page = await context.newPage();
          await page.goto(url, { waitUntil: 'networkidle' });
          const enhanced = mode === 'normal';
          assert.equal(await page.locator('html').evaluate(el => el.classList.contains('navigation-enhanced')), enhanced);
          if (enhanced && width < 992) {
            assert.equal(await page.locator('#menu-principal').isVisible(), false);
            await page.locator('.navbar-toggler').focus();
            await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.querySelector('.navbar-toggler').getAttribute('aria-expanded') === 'true');
          }
          assert.equal(await page.locator('#menu-principal').isVisible(), true);
          const first = page.locator('#menu-principal a').first();
          await first.focus();
          await page.keyboard.press('Tab');
          assert.equal(await page.evaluate(() => document.querySelector('#menu-principal').contains(document.activeElement)), true);
          if (!enhanced) {
            assert.equal(await page.locator('.navbar-toggler').isVisible(), false);
            for (const link of await page.locator('#menu-principal a').all()) assert.equal(await link.isVisible(), true);
            assert.equal(await page.evaluate(() => document.querySelector('header').getBoundingClientRect().bottom <= document.querySelector('main').getBoundingClientRect().top + 1), true);
          }
          assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
          const colors = await page.locator('.footer-bottom p').evaluate(el => ({
            fg: getComputedStyle(el).color.match(/[\d.]+/g).map(Number),
            bg: getComputedStyle(el.closest('footer')).backgroundColor.match(/[\d.]+/g).map(Number)
          }));
          const alpha = colors.fg[3] ?? 1;
          const fg = colors.fg.slice(0, 3).map((v, i) => v * alpha + colors.bg[i] * (1 - alpha));
          const contrast = (luminance(fg) + .05) / (luminance(colors.bg.slice(0, 3)) + .05);
          assert.ok(contrast >= 4.5, `Contrast ${contrast}`);
          console.log(`PASS ${mode} ${width}px: navigation, keyboard, layout; contrast ${contrast.toFixed(2)}:1`);
        } finally { await context.close(); }
      }
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
