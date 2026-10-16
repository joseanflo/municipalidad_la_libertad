const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const { pathToFileURL } = require('node:url');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({headless: true, channel: process.env.DASHBOARD_BROWSER || 'msedge'});
  try {
    for (const role of ['admin', 'editor']) {
      const page = await browser.newPage();
      // The preview uses fixtures. Polling is covered by message_notifications_test.js.
      await page.route('**/notificaciones.php', route => route.fulfill({status: 200, contentType: 'application/json', body: '{"nuevos":2}'}));
      await page.goto(pathToFileURL(path.join(__dirname, `dashboard_preview_${role}.html`)).href);
      for (const width of [320, 375, 620, 768, 1024, 1440]) {
        await page.setViewportSize({width, height: 1000});
        const errors = await page.evaluate(() => {
          const errors = [];
          if (document.documentElement.scrollWidth > innerWidth) errors.push('desbordamiento horizontal');
          for (const el of document.querySelectorAll('.dashboard-group, .dashboard-metric')) {
            const r = el.getBoundingClientRect();
            if (r.left < 0 || r.right > innerWidth + 1 || el.scrollWidth > el.clientWidth + 1) errors.push('tarjeta fuera de límites');
          }
          return errors;
        });
        if (errors.length) throw new Error(`${role} ${width}: ${errors.join(', ')}`);
        if (await page.locator('.dashboard-overview a[href="usuarios/index.php"]').count() !== (role === 'admin' ? 1 : 0)) throw new Error('Permiso de enlace');
        if (width === 375) {
          await page.locator('[data-sidebar-toggle]').click();
          if (await page.locator('[data-sidebar-toggle]').getAttribute('aria-expanded') !== 'true') throw new Error('Menú móvil');
          await page.locator('[data-sidebar-close]').click({position: {x: width - 10, y: 50}});
          if (await page.locator('[data-sidebar-toggle]').getAttribute('aria-expanded') !== 'false') throw new Error('Cierre del menú móvil');
          await page.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 1);
        }
        console.log(`PASS ${role} ${width}px: límites, tarjetas, permisos y menú`);
        if (role === 'admin' && [375, 1440].includes(width)) await page.screenshot({path: path.join(__dirname, `dashboard_preview_${width}.png`), fullPage: true});
      }
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
