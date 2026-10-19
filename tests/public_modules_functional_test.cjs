// Isolated PHP/SQLite renderer. Browser PHP routes are intercepted, never municipal DB.
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium } = require('C:/Users/HP VICTUS/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const fixture = path.join(__dirname, 'public_modules_fixture.php');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII=', 'base64');
function render(c) { return JSON.parse(execFileSync('C:/xampp/php/php.exe', [fixture, JSON.stringify(c)], {encoding:'utf8',maxBuffer:2e6})); }
const cases = [
 ['projects-small',{route:'proyectos.php',small:true}],['projects-pagination',{route:'proyectos.php',get:{pagina:'2'}}],
 ['programs',{route:'programas.php'}],['program',{route:'programa.php',get:{slug:'programa-1'}}],
 ['program-hidden',{route:'programa.php',get:{slug:'programa-28'}}],['program-missing',{route:'programa.php',get:{slug:'ausente'}}],
 ['news-feed',{route:'noticias.php'}],['news-page2',{route:'noticias.php',get:{pagina:'2'}}],
 ['news-detail',{route:'noticias.php',get:{slug:'noticia-1'}}],['news-hidden',{route:'noticias.php',get:{slug:'noticia-28'}}],
 ['news-missing',{route:'noticias.php',get:{slug:'ausente'}}],['services',{route:'servicios.php'}],
 ['services-filter',{route:'servicios.php',get:{q:'Registro',categoria:'Actas',pagina:'2',tramite_q:'Grupo',tramite_pagina:'2'}}],
 ['services-no-results',{route:'servicios.php',get:{q:'INEXISTENTE',tramite_q:'INEXISTENTE'}}],
 ['tramite',{route:'tramite.php',get:{id:'25'}}],['tramite-hidden',{route:'tramite.php',get:{id:'99'}}],
 ['tramite-missing',{route:'tramite.php',get:{id:'999'}}]
];
for(const route of ['proyectos.php','programas.php','noticias.php','servicios.php']) cases.push([route+'-empty',{route,empty:true}],[route+'-failure',{route,fail:true}]);
for(const [route,get] of [['programa.php',{slug:'programa-1'}],['noticias.php',{slug:'noticia-1'}],['tramite.php',{id:'1'}]]) cases.push([route+'-failure',{route,get,fail:true}]);
(async()=>{
 const results=new Map();
 const findings=[];
 for(const [name,c] of cases){
  const r=render(c);results.set(name,r);
  if(r.html.includes('OCULTO_NO_PUBLICAR')||r.html.includes('SECRET_FAILURE')||r.html.includes('<script>alert(1)</script>')||r.html.includes('FB_OCULTO')||r.html.includes('FB_SOLO_INICIO'))throw Error('Exposure in '+name);
  if(r.error) findings.push({name,error:r.error});
  if(c.fail && r.status!==503) findings.push({name,expected:503,actual:r.status});
  if(name.includes('hidden')||name.includes('missing')) assert.equal(r.status,404);
  console.log(JSON.stringify({name,status:r.status,error:r.error,escaped:r.html.includes('&lt;script&gt;'),gallery:r.html.includes('gallery-title')}));
 }
 const count=(name,css)=>results.get(name).html.split(`class="${css}"`).length-1;
 assert.equal(count('projects-small','project-card'),2);
 assert.equal(count('programs','program-card'),9);
 assert.equal(count('news-feed','news-card'),8);
 assert.ok(results.get('news-feed').html.includes('FACEBOOK_NOTICIAS'));
 assert.equal(count('news-page2','news-card'),9);
 assert.equal(count('services','procedure-card'),33); // 9 procedures + 24 documents
 assert.equal(count('services-filter','procedure-card'),11); // 9 procedures + 2 matching documents
 assert.ok(results.get('services-filter').html.includes('categoria=Actas'));
 assert.ok(results.get('services-no-results').html.includes('No se encontraron'));
 for(const [route,table,limit] of [['proyectos.php','proyectos',7],['programas.php','programas',9]]){
  for(const n of [0,limit-1,limit,limit+1,27]){
   const r=render({route,counts:{[table]:n}});
   assert.equal(r.error,null);assert.equal(r.status,200);
   const cards=r.html.split(`class="${table==='proyectos'?'project-card':'program-card'}"`).length-1;
   assert.equal(cards,table==='proyectos'?Math.max(0,Math.min(n-1,6)):Math.min(n,9));
   assert.equal(r.html.includes(table==='proyectos'?'class="project-pagination"':'aria-label="Paginación de programas"'),n>limit);
   console.log(`PASS boundary ${route} visible=${n}`);
  }
 }
 for(const [route,key,table,pages,perPage] of [['proyectos.php','pagina','project-card',5,6],['programas.php','programas_pagina','program-card',3,9]]){
  for(const value of ['1','2',String(pages),'999999','0','-1','abc',['2'],'999999999999999999999']){
   const r=render({route,get:{[key]:value}});assert.equal(r.error,null);assert.equal(r.status,200);
   const selected=typeof value==='string'&&['2',String(pages),'999999'].includes(value)?Math.min(Number(value),pages):1;
   const expected=table==='project-card'?(selected===5?2:6):9;
   assert.equal(r.html.split(`class="${table}"`).length-1,expected);
   assert.ok(r.html.includes(table==='project-card'?`aria-current="page">${selected}</span>`:`Página ${selected} de ${pages}`));
   console.log(`PASS page ${route} ${JSON.stringify(value)} -> ${selected}`);
  }
 }
 const independent=render({route:'programas.php',get:{programas_pagina:'2',omm_pagina:'2'}});
 assert.ok(independent.html.includes('Página 2 de 3'));
 assert.ok(independent.html.includes('Página 2 de 2'));
 assert.ok(independent.html.includes('programas_pagina=3&amp;omm_pagina=2#programas-municipales'));
 assert.ok(independent.html.includes('omm_pagina=1&amp;programas_pagina=2#omm'));
 assert.equal(independent.html.split('class="facebook-public-post-column').length-1,2);
 for(const [route,table] of [['servicios.php','documentos'],['servicios.php','tramites'],['programas.php','programas'],['programas.php','publicaciones_facebook']]){
  const r=render({route,fail_tables:[table]});assert.equal(r.status,200);assert.equal(r.error,null);
  if(route==='servicios.php')assert.ok(r.html.includes(table==='documentos'?'Ver información':'Descargar PDF'));
  else assert.ok(r.html.includes(table==='programas'?'OMM sintética':'Ver programa'));
  console.log(`PASS independent ${route} failure=${table}`);
 }
 console.log('PASS OMM isolation, page parameters, boundaries and partial failures.');
 for(const [table,limit,section] of [['tramites',9,'tramites'],['documentos',24,'documentos-requisitos']]){
  for(const n of [0,limit-1,limit,limit+1,27]){
   const r=render({route:'servicios.php',counts:{[table]:n}});
   assert.equal(r.status,200);assert.equal(r.error,null);
   const content=r.html.split(`id="${section}"`)[1].split('</section>')[0];
   assert.equal(content.split('class="procedure-card"').length-1,Math.min(n,limit));
  }
  const key=table==='tramites'?'tramite_pagina':'pagina';
  const last=render({route:'servicios.php',counts:{[table]:limit+1},get:{[key]:'999999'}});
  assert.ok(last.html.includes('Página 2 de 2'));
  console.log(`PASS unchanged ${table}: limits, empty, hidden and last page`);
 }
 for(const own of [0,7,8,9,27]){
  const r=render({route:'noticias.php',counts:{noticias:own}});
  assert.equal(r.error,null);assert.equal(r.status,200);
  const manual=r.html.split('class="news-card"').length-1;
  assert.equal(manual,Math.min(own,8)); // One visible Facebook item keeps editorial priority.
 }
 const newsLast=render({route:'noticias.php',get:{pagina:'999999'}});
 assert.equal(newsLast.html.split('class="news-card"').length-1,1);
 assert.ok(newsLast.html.includes('Página 4 de 4'));
 console.log('PASS unchanged news: nine combined items and clamped last page');
 console.log('Visibility, list sizes, mixed feed, independent filters and page 2 assertions passed.');
 if(process.env.SKIP_BROWSER){console.log(JSON.stringify({findings}));if(findings.length)process.exitCode=1;return;}
 const browser=await chromium.launch({headless:true,channel:'msedge'});
 try{
  const context=await browser.newContext({reducedMotion:'reduce'});
  await context.route('**/*facebook.com/**',r=>r.abort());
  await context.route('**/uploads/**/*.png',r=>r.fulfill({contentType:'image/png',body:png}));
  let active=null;
  await context.route('**/municipalidad_la_libertad/pages/*.php*',r=>r.fulfill({status:active.status,contentType:'text/html; charset=utf-8',body:active.html}));
  const page=await context.newPage();
  for(const width of [390,768,1280]){
   await page.setViewportSize({width,height:900});
   for(const name of ['projects-pagination','programs','program','news-feed','news-detail','services','tramite']){
    active=results.get(name);
    const c=cases.find(x=>x[0]===name)[1];
    await page.goto('http://localhost/municipalidad_la_libertad/pages/'+c.route,{waitUntil:'networkidle'});
    await page.locator('footer').scrollIntoViewIfNeeded();
    const info=await page.evaluate(()=>({overflow:document.documentElement.scrollWidth>innerWidth+1,
     images:[...document.querySelectorAll('main img')].map(e=>({loaded:e.complete&&e.naturalWidth>0,src:e.getAttribute('src')})),
     cards:document.querySelectorAll('.project-card,.program-card,.news-card,.procedure-card').length,
     bad:[...document.querySelectorAll('main h1, main h2, main h3, main p, main article')].filter(e=>e.getBoundingClientRect().right>innerWidth+1||e.getBoundingClientRect().left < -1).slice(0,5).map(e=>({tag:e.tagName,cls:e.className,text:e.textContent.slice(0,45)}))}));
    console.log(JSON.stringify({visual:name,width,...info}));
    if(info.overflow||info.bad.length||info.images.some(x=>!x.loaded))findings.push({name,width,layout:info});
   }
  }
  await context.close();
 }finally{await browser.close();}
 console.log('Isolated renders complete. Inspect error/status/layout findings; no production corrections applied.');
 console.log(JSON.stringify({findings}));
 if(findings.length)process.exitCode=1;
})().catch(e=>{console.error(e);process.exitCode=1});
