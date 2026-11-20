// Contextos de navegador desechables. Solo GET en el portal; ningún envío o login.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const base = 'http://localhost/municipalidad_la_libertad/';
const fixtureUrl = base + 'pages/external-fixture';
const key = 'municipal.external-content.v1';
const html = execFileSync('C:/xampp/php/php.exe', [path.join(__dirname, 'external_content_fixture.php')], { encoding: 'utf8' });
let checks = 0;
const check = (ok, label) => { assert.ok(ok, label); checks++; console.log('OK ' + label); };
async function prepare(browser, options = {}) {
    const context = await browser.newContext({ reducedMotion: 'reduce', ...options });
    const requests = [];
    await context.route(fixtureUrl, route => route.fulfill({ contentType: 'text/html; charset=utf-8', body: html }));
    await context.route(/https:\/\/(?:[^/]+\.)?(?:facebook\.com|google\.com|gstatic\.com)\//, route => {
        requests.push(route.request().url());
        return route.fulfill({ contentType: 'text/html; charset=utf-8', body: '<!doctype html><title>Proveedor simulado</title><p>Contenido externo sintético</p>' });
    });
    return { context, requests };
}
(async () => {
    const browser = await chromium.launch({ channel: 'msedge', headless: true });
    try {
        if (process.argv.includes('--visual-only')) {
            const { context, requests } = await prepare(browser);
            const page = await context.newPage();
            for (const width of [390, 768, 1280]) {
                await page.setViewportSize({ width, height: 900 });
                for (const url of [fixtureUrl, base + 'pages/privacidad.php', base + 'pages/cookies.php', base + 'pages/contacto.php']) {
                    await page.goto(url, { waitUntil: 'networkidle' });
                    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'visual sin desbordamiento ' + width);
                    if (url !== base + 'pages/contacto.php') {
                        check(await page.evaluate(() => document.querySelector('h1').getBoundingClientRect().top >= document.querySelector('.site-header').getBoundingClientRect().bottom), 'título sin quedar bajo encabezado ' + width);
                    }
                    if (process.env.EXTERNAL_CONTENT_SCREENSHOTS) await page.screenshot({ path: path.join(process.env.EXTERNAL_CONTENT_SCREENSHOTS, `privacy-${url.split('/').pop().replace('.php', '')}-${width}.png`), fullPage: true });
                }
                await page.goto(fixtureUrl, { waitUntil: 'networkidle' });
                await page.locator('[data-external-service="facebook"] [data-external-allow]').click();
                await page.locator('[data-external-service="maps"] [data-external-allow]').click();
                check(await page.locator('iframe').count() === 2 && await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'embeds autorizados sin desbordamiento ' + width);
                if (process.env.EXTERNAL_CONTENT_SCREENSHOTS) await page.screenshot({ path: path.join(process.env.EXTERNAL_CONTENT_SCREENSHOTS, `privacy-authorized-${width}.png`), fullPage: true });
                await page.evaluate(key => localStorage.removeItem(key), key);
            }
            await context.close();
            console.log('TOTAL visual ' + checks + '; solicitudes sintéticas ' + requests.length);
            return;
        }
        const { context, requests } = await prepare(browser);
        const page = await context.newPage();
        const errors = []; page.on('pageerror', error => errors.push(error.message));
        await page.goto(fixtureUrl, { waitUntil: 'networkidle' });
        check(requests.length === 0 && await page.locator('iframe').count() === 0, 'sin autorización: cero solicitudes y cero embeds activos');
        const prefs = page.locator('#external-preferences');
        await prefs.click();
        await prefs.focus();
        await page.keyboard.press('Enter');
        check(!(await page.locator('.external-preferences').getAttribute('open') !== null), 'Enter cierra preferencias nativas');
        await page.keyboard.press('Enter');
        const allowFacebook = page.locator('.external-preferences [data-external-allow="facebook"]');
        const denyFacebook = page.locator('.external-preferences [data-external-deny="facebook"]');
        await denyFacebook.click();
        await page.reload({ waitUntil: 'networkidle' });
        check(requests.length === 0, 'rechazo persiste tras recarga');
        await prefs.click();
        await allowFacebook.focus();
        await page.keyboard.press('Tab');
        check(await denyFacebook.evaluate(node => node === document.activeElement), 'Tab avanza al rechazo');
        await page.keyboard.press('Shift+Tab');
        check(await allowFacebook.evaluate(node => node === document.activeElement && getComputedStyle(node).outlineStyle !== 'none'), 'Shift+Tab devuelve foco visible a permitir');
        await page.keyboard.press('Enter');
        await page.waitForLoadState('networkidle');
        check(requests.length === 1 && await page.locator('iframe').count() === 1, 'Enter permite solo Facebook y genera una solicitud');
        await allowFacebook.click();
        await page.waitForLoadState('networkidle');
        check(requests.length === 1, 'aceptación repetida no duplica carga');
        const toggle = page.locator('.facebook-public-post-toggle');
        await toggle.focus(); await page.keyboard.press('Space');
        check(await toggle.getAttribute('aria-expanded') === 'true', 'ampliación Facebook con Espacio');
        await denyFacebook.click();
        check(await page.locator('iframe').count() === 0 && await toggle.isHidden(), 'retirada elimina iframe y su control de ampliación');
        await page.reload({ waitUntil: 'networkidle' });
        check(requests.length === 1 && await page.locator('iframe').count() === 0, 'retirada persiste e impide nuevas cargas');
        await prefs.click();
        await page.locator('.external-preferences [data-external-allow="maps"]').click();
        await page.waitForLoadState('networkidle');
        check(requests.length === 2 && requests[1].includes('www.google.com/maps/embed'), 'Maps se autoriza independientemente');
        const second = await context.newPage();
        await second.goto(fixtureUrl, { waitUntil: 'networkidle' });
        check(await second.locator('.contact-map').count() === 1, 'preferencia compartida entre páginas del mismo origen');
        await page.locator('.external-preferences [data-external-deny="maps"]').click();
        await second.waitForFunction(() => !document.querySelector('iframe'));
        check(await second.locator('iframe').count() === 0, 'retirada sincronizada entre pestañas');
        const stored = await page.evaluate(key => JSON.parse(localStorage.getItem(key)), key);
        check(Object.keys(stored).sort().join() === 'expires,facebook,maps' && stored.expires > Date.now(), 'almacenamiento mínimo: dos permisos y vencimiento');
        await page.evaluate(key => localStorage.setItem(key, JSON.stringify({ facebook: true, maps: true, expires: Date.now() - 1 })), key);
        await page.reload({ waitUntil: 'networkidle' });
        check(await page.locator('iframe').count() === 0, 'elección caducada no carga servicios');
        for (const width of [390, 768, 1280]) {
            await page.setViewportSize({ width, height: 900 });
            for (const url of [fixtureUrl, base + 'pages/privacidad.php', base + 'pages/cookies.php', base + 'pages/contacto.php']) {
                await page.goto(url, { waitUntil: 'networkidle' });
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `sin desbordamiento ${width}: ${url.split('/').pop()}`);
                if (process.env.EXTERNAL_CONTENT_SCREENSHOTS) {
                    const name = url.split('/').pop().replace('.php', '');
                    await page.screenshot({ path: path.join(process.env.EXTERNAL_CONTENT_SCREENSHOTS, `privacy-${name}-${width}.png`), fullPage: true });
                }
            }
        }
        for (const route of ['index.php', 'pages/noticias.php', 'pages/programas.php']) {
            const count = requests.length;
            const response = await page.goto(base + route, { waitUntil: 'networkidle' });
            check(response.status() === 200 && requests.length === count && await page.locator('iframe').count() === 0, route + ': lectura actual sin embeds antes de autorizar');
        }
        await page.goto(base + 'pages/contacto.php', { waitUntil: 'networkidle' });
        check(await page.locator('form.contact-form input[name="csrf"]').getAttribute('value'), 'Contacto emite formulario protegido sin autorizar proveedores');
        const cookies = await context.cookies();
        check(cookies.some(c => c.name === 'municipal_contacto' && c.httpOnly), 'cookie necesaria de Contacto conservada');
        await page.goto(base + 'admin/login.php', { waitUntil: 'networkidle' });
        check(await page.locator('input[type="password"]').count() === 1, 'login disponible sin autorizar proveedores; no se envían credenciales');
        check(errors.length === 0, 'sin excepciones JavaScript en el recorrido');
        await context.close();

        const blocked = await prepare(browser);
        await blocked.context.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new Error('bloqueado'); } }));
        const p = await blocked.context.newPage();
        await p.goto(fixtureUrl, { waitUntil: 'networkidle' });
        await p.locator('[data-external-service="facebook"] [data-external-allow]').click();
        check(await p.locator('.facebook-public-post-embed').count() === 1 && (await p.locator('[data-external-notice]').innerText()).includes('solo se conserva en esta página'), 'almacenamiento bloqueado: elección en memoria y aviso');
        check(await p.locator('[data-external-service="facebook"]').evaluate(node => node === document.activeElement), 'al cargar, el foco permanece en la región de contenido');
        await blocked.context.close();

        const failed = await prepare(browser);
        await failed.context.route('**/assets/js/external_content.js', route => route.abort());
        const fp = await failed.context.newPage();
        await fp.goto(fixtureUrl, { waitUntil: 'networkidle' });
        check(failed.requests.length === 0 && await fp.locator('iframe').count() === 0 && await fp.locator('.external-content-placeholder').first().isVisible(), 'fallo de carga del controlador conserva bloqueo y explicación');
        await failed.context.close();

        const nojs = await prepare(browser, { javaScriptEnabled: false, viewport: { width: 390, height: 900 } });
        const np = await nojs.context.newPage();
        await np.goto(fixtureUrl, { waitUntil: 'networkidle' });
        check(nojs.requests.length === 0 && await np.locator('iframe').count() === 0 && await np.getByRole('link', { name: 'Cómo llegar', exact: true }).count() === 1, 'sin JavaScript: enlaces disponibles y cero embeds');
        for (const width of [390, 768, 1280]) {
            await np.setViewportSize({ width, height: 900 });
            check(await np.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'alternativa sin JavaScript sin desbordamiento ' + width);
        }
        await nojs.context.close();
        console.log('TOTAL ' + checks);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
