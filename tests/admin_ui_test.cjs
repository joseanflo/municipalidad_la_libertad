// All HTTP requests are intercepted: original rendered views, local assets, no backend writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root = path.resolve(__dirname, '..');
const modules = ['proyectos','programas','noticias','publicaciones_facebook','documentos','tramites'];
const routes = ['index.php','login.php', ...modules.flatMap(m => ['index','crear','editar'].map(v => `${m}/${v}.php`)),
  'mensajes/index.php','mensajes/ver.php','mensajes/eliminar.php','usuarios/index.php','usuarios/crear.php','usuarios/editar.php','usuarios/contrasena.php','usuarios/estado.php'];
const cases = [];
for (const role of ['Administrador','Editor']) for (const route of routes) cases.push({role,route});
for (const route of ['usuarios/index.php','mensajes/index.php','tramites/index.php','documentos/index.php']) cases.push({role:'Administrador',route,empty:true});
cases.push({role:'Administrador',route:'usuarios/contrasena.php',id:1},{role:'Administrador',route:'usuarios/estado.php',id:3,inactive:true});
cases.push({role:'Administrador',route:'proyectos/crear.php',validation_error:true});
cases.push({role:'Administrador',route:'documentos/index.php',confirm_submit:true});
const results = process.env.ADMIN_UI_RESUME === '1' && process.env.ADMIN_UI_REPORT
  ? JSON.parse(fs.readFileSync(process.env.ADMIN_UI_REPORT,'utf8')) : { views:[], problems:[], dialogs:[], writesBlocked:0 };
assert.equal(results.problems.length,0,'Resume only a report without recorded failures');
const caseKey = c => JSON.stringify([c.role,c.route,!!c.empty,c.id??2,!!c.inactive,!!c.validation_error,!!c.confirm_submit]);
const issue = (c,width,type,detail) => results.problems.push({role:c.role,route:c.route,width,type,detail});
(async()=>{
  const browser=await chromium.launch({headless:true,channel:'msedge'});
  try {
    for(const c of cases){
      if(process.env.ADMIN_UI_FILTER&&!c.route.includes(process.env.ADMIN_UI_FILTER))continue;
      if(results.views.some(v=>caseKey(v)===caseKey(c)&&v.status===403)
          || results.views.filter(v=>caseKey(v)===caseKey(c)&&v.status===200).length===3)continue;
      const data=JSON.parse(execFileSync('C:/xampp/php/php.exe',['tests/admin_ui_fixture.php',JSON.stringify(c)],{encoding:'utf8',maxBuffer:3e6}));
      assert.equal(data.clean,true);assert.equal(data.fatal,null,JSON.stringify(data.fatal));
      const denied=c.role==='Editor'&&(c.route.startsWith('usuarios/')||c.route==='mensajes/eliminar.php');
      assert.equal(data.status,denied?403:200,`${c.role} ${c.route}: ${data.html.slice(0,150)}`);
      if(denied){results.views.push({...c,status:403});continue;}
      assert.ok(data.html.includes('</html>'),`Incomplete render ${c.route}: ${data.html.slice(-250)}`);
      const context=await browser.newContext({viewport:{width:1280,height:900},reducedMotion:'reduce'});
      try{
        await context.route('**/*',async r=>{
          const u=new URL(r.request().url());
          if(r.request().method()!=='GET'){results.writesBlocked++;return r.fulfill({status:200,body:'SYNTHETIC SUBMIT BLOCKED'});}
          if(u.pathname.endsWith('.php'))return r.fulfill({contentType:'text/html; charset=utf-8',body:data.html});
          if(u.pathname.includes('/uploads/'))return r.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="200" height="120"><text x="10" y="50">Imagen sintética</text></svg>'});
          const rel=decodeURIComponent(u.pathname).replace(/^\//,'');const f=path.resolve(root,rel);
          if(f.startsWith(root+path.sep)&&/^(admin\/assets\/|assets\/img\/)/.test(rel)&&fs.existsSync(f))return r.fulfill({body:fs.readFileSync(f),contentType:f.endsWith('.css')?'text/css':f.endsWith('.js')?'application/javascript':'image/jpeg'});
          return r.abort();
        });
        const page=await context.newPage();
        for(const width of [390,768,1280]){
          await page.setViewportSize({width,height:900});
          await page.goto('http://admin-ui.invalid/admin/'+c.route,{waitUntil:'load'});
          const layout=await page.evaluate(()=>({overflow:document.documentElement.scrollWidth>innerWidth+1,
            clipped:[...document.querySelectorAll('main button,main input,main select,main textarea,main .admin-button')].filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width&&r.height&&s.visibility!=='hidden'&&(r.width>innerWidth||r.left< -1||r.right>innerWidth+1)&&!e.closest('.project-table-wrap');}).map(e=>e.outerHTML.slice(0,140))}));
          if(layout.overflow)issue(c,width,'overflow',await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,outside:[...document.querySelectorAll('main *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,6).map(e=>e.className)})));
          if(layout.clipped.length)issue(c,width,'clipped',layout.clipped);
          const missingLabels=await page.locator('main input:not([type=hidden]):not([type=submit]),main select,main textarea').evaluateAll(es=>es.filter(e=>!e.labels?.length&&!e.getAttribute('aria-label')&&!e.getAttribute('aria-labelledby')).map(e=>e.name));
          if(missingLabels.length)issue(c,width,'labels',missingLabels);
          if(c.validation_error)assert.ok(await page.locator('.project-field-error').count()>0);
          if(c.route!=='login.php'&&width<901){
            const toggle=page.locator('[data-sidebar-toggle]');await toggle.focus();await page.keyboard.press('Enter');
            assert.equal(await toggle.getAttribute('aria-expanded'),'true');
            const tabReach=await page.evaluate(()=>document.querySelector('#admin-sidebar').contains(document.activeElement));
            if(!tabReach)issue(c,width,'menu-focus','Opening menu leaves focus outside sidebar');
            await page.keyboard.press('Tab');
            const inside=await page.evaluate(()=>document.querySelector('#admin-sidebar').contains(document.activeElement));
            if(!inside)issue(c,width,'menu-tab','Tab after opening does not reach sidebar');
            await page.keyboard.press('Escape');assert.equal(await toggle.getAttribute('aria-expanded'),'false');
            assert.equal(await toggle.evaluate(e=>e===document.activeElement),true);
            await page.keyboard.press('Space');assert.equal(await toggle.getAttribute('aria-expanded'),'true');
            await page.keyboard.press('Escape');
            if(c.route==='index.php'){
              await toggle.focus();await page.keyboard.press('Enter');
              let exited=false;
              for(let i=0;i<35;i++){await page.keyboard.press('Tab');if(await toggle.getAttribute('aria-expanded')==='false'){exited=true;break;}}
              assert.equal(exited,true,'Menu must allow Tab to leave without covering the focused control');
            }
          }
          // Full desktop tab cycle; smaller viewports use a representative forward/backward sequence.
          await page.evaluate(()=>{document.activeElement?.blur();const e=document.createElement('button');e.id='test-start';document.body.prepend(e);e.focus();});
          const seen=new Set();let cycle=false;const max=width===1280?500:16;
          for(let i=0;i<max;i++){
            await page.keyboard.press('Tab');
            const focus=await page.evaluate(()=>{const e=document.activeElement;const s=getComputedStyle(e);return {key:e===document.body?'BODY':e.id==='test-start'?'START':e.outerHTML.slice(0,200),tag:e.tagName,outline:s.outlineStyle,ow:parseFloat(s.outlineWidth),shadow:s.boxShadow};});
            if(focus.key==='START'){cycle=true;break;}if(focus.key==='BODY')continue;
            if(!seen.has(focus.key)&&focus.ow===0&&focus.shadow==='none')issue(c,width,'focus-indicator',focus.key);
            seen.add(focus.key);
          }
          if(width===1280&&!cycle)issue(c,width,'tab-cycle','No complete Tab cycle within 500 steps');
          await page.keyboard.press('Shift+Tab');
          assert.notEqual(await page.evaluate(()=>document.activeElement.tagName),'HTML');
          await page.locator('#test-start').evaluate(e=>e.remove());
          // Browser-native confirmation: dismiss only; never send a deletion.
          const native=page.locator('form[onsubmit*="confirm"] button[type=submit]').first();
          if(await native.count()){
            let confirmed=false;page.once('dialog',async d=>{confirmed=d.type()==='confirm';await d.dismiss();});
            await native.focus();await page.keyboard.press('Enter');assert.equal(confirmed,true);results.dialogs.push({route:c.route,width,type:'native-cancel'});
          }
          if(c.route==='documentos/index.php'&&c.role==='Administrador'&&!c.empty){
            const trigger=page.locator('[data-document-delete] button').first();await trigger.focus();await page.keyboard.press('Enter');
            assert.equal(await page.locator('#document-delete-dialog').evaluate(e=>e.open),true);
            await page.keyboard.press('Shift+Tab');
            assert.equal(await page.evaluate(()=>document.activeElement===document.body||document.activeElement.closest('dialog')?.id==='document-delete-dialog'),true);
            await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.closest('dialog')?.id),'document-delete-dialog');
            await page.keyboard.press('Escape');assert.equal(await trigger.evaluate(e=>e===document.activeElement),true);results.dialogs.push({route:c.route,width,type:'document-Escape'});
          }
          const field=page.locator('form.project-form input[type=text],form.project-form textarea').first();
          const leave=page.locator('main a[href]').first();
          if(await field.count()&&await leave.count()){
            await field.fill('Cambio sintético sin guardar');await leave.focus();await page.keyboard.press('Enter');
            const dialog=page.locator('.admin-unsaved-dialog[open]');
            if(await dialog.count()){
              await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>!!document.activeElement.closest('dialog')),true);
              await page.keyboard.press('Escape');assert.equal(await leave.evaluate(e=>e===document.activeElement),true);results.dialogs.push({route:c.route,width,type:'unsaved-Escape'});
            }
          }
          if(process.env.ADMIN_UI_REPORT&&c.role==='Administrador'&&!c.empty&&!c.id&&['index.php','proyectos/editar.php','mensajes/index.php','usuarios/crear.php'].includes(c.route)){
            const image=path.join(path.dirname(process.env.ADMIN_UI_REPORT),`admin-ui-${c.route.replaceAll('/','-').replace('.php','')}-${width}.png`);
            await page.screenshot({path:image,fullPage:true});
          }
          if(c.confirm_submit){
            const before=results.writesBlocked;
            await page.locator('[data-document-delete] button').first().focus();await page.keyboard.press('Enter');
            await page.locator('[data-delete-confirm]').focus();await page.keyboard.press('Space');
            await page.waitForFunction(()=>document.body.textContent.includes('SYNTHETIC SUBMIT BLOCKED'));
            assert.equal(results.writesBlocked,before+1);
            results.dialogs.push({route:c.route,width,type:'document-confirm-Space-intercepted'});
          }
          results.views.push({...c,width,status:200,tabs:seen.size});
          if(process.env.ADMIN_UI_REPORT)fs.writeFileSync(process.env.ADMIN_UI_REPORT,JSON.stringify(results,null,2));
        }
      }finally{await context.close();}
      console.log(`CHECK ${c.role} ${c.route}${c.empty?' empty':''}`);
    }
  }finally{await browser.close();}
  if(process.env.ADMIN_UI_REPORT)fs.writeFileSync(process.env.ADMIN_UI_REPORT,JSON.stringify(results,null,2));
  console.log(JSON.stringify({views:results.views.length,dialogs:results.dialogs.length,problems:results.problems},null,2));
  if(results.problems.length)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1;});
