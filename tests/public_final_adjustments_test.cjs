// Synthetic SQLite rendering and browser layout checks; no municipal data writes.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const php = 'C:/xampp/php/php.exe';
for (const [route, label] of Object.entries({ 'index.php': 'Inicio', 'municipalidad.php': 'Municipalidad', 'alcalde.php': 'Autoridades', 'servicios.php': 'Servicios', 'proyectos.php': 'Proyectos', 'programas.php': 'Programas', 'programa.php': 'Programas', 'tramite.php': 'Servicios', 'noticias.php': 'Noticias', 'transparencia.php': 'Transparencia', 'contacto.php': 'Contacto' })) {
  const html = execFileSync(php, ['-r', `$_SERVER['SCRIPT_NAME']='/pages/${route}'; require 'includes/header.php';`], { encoding: 'utf8' });
  const active = [...html.matchAll(/<a class="nav-link active"[^>]*aria-current="page"[^>]*>([^<]+)<\/a>/g)].map(m => m[1]);
  assert.deepEqual(active, [label], route);
}
const fixture = route => JSON.parse(execFileSync(php, ['tests/public_modules_fixture.php', JSON.stringify({ route, get: route === 'programa.php' ? { slug: 'programa-1' } : { id: '1' } })], { encoding: 'utf8', maxBuffer: 2e6 }));
(async () => {
  const browser = await chromium.launch({ headless: true, channel: 'msedge' });
  let checks = 0;
  try {
    for (const width of [390, 768, 1280]) {
      for (const variant of ['short', 'long', 'no-js', 'bootstrap-blocked', 'program']) {
        const route = variant === 'program' ? 'programa.php' : 'tramite.php';
        const data = fixture(route);
        assert.equal(data.status, 200); assert.equal(data.error, null);
        // Expand only synthetic rendered text to exercise wrapping, without altering production or fixtures.
        if (variant === 'long') data.html = data.html.replace(/(<p class="tramite-detail-text">)[\s\S]*?(<\/p>)/g, (_, start, end) => start + ('Texto sintético extenso &lt;seguro&gt; ' + 'palabra'.repeat(40) + '<br>').repeat(12) + end);
        const context = await browser.newContext({ javaScriptEnabled: variant !== 'no-js', viewport: { width, height: 900 }, reducedMotion: 'reduce' });
        try {
          await context.route('**/*facebook.com/**', r => r.abort());
          await context.route('**/uploads/**', r => r.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200"/>' }));
          if (variant === 'bootstrap-blocked') await context.route('**/bootstrap.bundle.min.js', r => r.abort());
          await context.route('**/municipalidad_la_libertad/pages/*.php*', r => r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: data.html }));
          const page = await context.newPage();
          await page.goto(`http://localhost/municipalidad_la_libertad/pages/${route}`, { waitUntil: 'networkidle' });
          assert.equal(await page.locator('.nav-link.active').innerText(), variant === 'program' ? 'Programas' : 'Servicios');
          assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
          if (route === 'tramite.php') {
            const cards = await page.locator('.tramite-detail-page .procedure-card').evaluateAll(nodes => nodes.map(el => ({ height: el.getBoundingClientRect().height, min: getComputedStyle(el).minHeight, fits: el.scrollHeight <= el.clientHeight + 1 })));
            assert.ok(cards.length >= 3);
            assert.ok(cards.every(c => c.min === '0px' && c.fits));
            if (variant === 'short') assert.ok(cards.every(c => c.height < 235));
            if (variant === 'long') assert.ok(cards.every(c => c.height > 235));
          }
          if (width < 992 && !['no-js', 'bootstrap-blocked'].includes(variant)) {
            await page.locator('.navbar-toggler').focus(); await page.keyboard.press('Enter');
            await page.waitForFunction(() => document.querySelector('.navbar-toggler').getAttribute('aria-expanded') === 'true');
          }
          assert.equal(await page.locator('#menu-principal').isVisible(), true);
          if (['no-js', 'bootstrap-blocked'].includes(variant)) for (const link of await page.locator('#menu-principal a').all()) assert.equal(await link.isVisible(), true);
          checks++;
        } finally { await context.close(); }
      }
    }
    console.log(`OK: 11 apartados activos y ${checks} escenarios visuales sintéticos.`);
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
