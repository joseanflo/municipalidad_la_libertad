// GET-only browser regression. Never submits forms or enters the administrator.
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const routes = ['index.php', 'pages/municipalidad.php', 'pages/alcalde.php',
  'pages/servicios.php', 'pages/proyectos.php', 'pages/programas.php',
  'pages/noticias.php', 'pages/transparencia.php', 'pages/contacto.php',
  'pages/programa.php', 'pages/tramite.php'];
(async () => {
  const browser = await chromium.launch({ headless: true, channel: 'msedge' });
  const failures = [];
  try {
    const context = await browser.newContext({ reducedMotion: 'reduce' });
    for (const width of [390, 768, 1280]) {
      const page = await context.newPage();
      await page.setViewportSize({ width, height: 900 });
      for (const route of routes) {
        await page.goto(`http://localhost/municipalidad_la_libertad/${route}`, { waitUntil: 'networkidle', timeout: 30000 });
        const result = await page.evaluate(() => ({
          width: innerWidth, scroll: document.documentElement.scrollWidth,
          offenders: [...document.querySelectorAll('main *, header, footer *')].filter(el => {
            const r = el.getBoundingClientRect();
            return r.width && (r.right > innerWidth + 1 || r.left < -1);
          }).slice(0, 12).map(el => ({ tag: el.tagName, cls: el.className, right: Math.round(el.getBoundingClientRect().right), left: Math.round(el.getBoundingClientRect().left) }))
        }));
        if (result.scroll > width + 1) failures.push({ route, width, ...result });
        if (width < 992) {
          await page.locator('.navbar-toggler').click();
          await page.waitForFunction(() => document.querySelector('.navbar-toggler').getAttribute('aria-expanded') === 'true');
          const menuOverflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
          if (menuOverflow) failures.push({ route, width, menuOverflow });
          await page.locator('.navbar-toggler').click();
          await page.waitForFunction(() => document.querySelector('.navbar-toggler').getAttribute('aria-expanded') === 'false');
        }
        console.log(`CHECK ${width} ${route}: ${result.scroll}px`);
      }
      await page.close();
    }
    await context.close();
    const noScript = await browser.newContext({ javaScriptEnabled: false });
    const page = await noScript.newPage();
    for (const width of [390, 768, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('http://localhost/municipalidad_la_libertad/pages/municipalidad.php', { waitUntil: 'networkidle' });
      const visible = await page.evaluate(() =>
        getComputedStyle(document.querySelector('h1')).opacity === '1' && document.documentElement.scrollWidth <= innerWidth + 1);
      if (!visible) failures.push({ width, noScript: true });
      console.log(`CHECK no-JS ${width}: ${visible}`);
    }
    await noScript.close();
  } finally { await browser.close(); }
  console.log(JSON.stringify(failures, null, 2));
  if (failures.length && !process.env.REPORT_ONLY) process.exitCode = 1;
})().catch(error => { console.error(error); process.exitCode = 1; });
