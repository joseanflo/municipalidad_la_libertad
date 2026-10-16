'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../admin/assets/js/message_notifications.js'), 'utf8');
function setup(initialHidden = false) {
    let now = 0, serial = 0;
    const timers = new Map(), listeners = new Map(), winListeners = new Map(), calls = [];
    const badges = [{textContent:'2',hidden:false},{textContent:'2',hidden:false}];
    const links = ['mensajes/index.php', 'mensajes/index.php?estado=nuevo'].map(href=>({dataset:{},getAttribute(k){return k==='href'?href:this[k];},setAttribute(k,v){this[k]=v;}}));
    const summaries = [{textContent:''}];
    const document = {hidden:initialHidden,querySelector:()=>({dataset:{messageNotificationsUrl:'mensajes/notificaciones.php'}}),querySelectorAll:q=>q.includes('new-count')?badges:q.includes('notification-link')?links:summaries,addEventListener:(k,v)=>listeners.set(k,v)};
    const window = {location:{href:'http://localhost/admin/index.php',origin:'http://localhost'},setTimeout:(fn,ms)=>{timers.set(++serial,{fn,at:now+ms});return serial;},clearTimeout:id=>timers.delete(id),addEventListener:(k,v)=>winListeners.set(k,v)};
    class Controller {constructor(){this.signal={aborted:false};}abort(){this.signal.aborted=true;this.signal.abort?.();}}
    const fetch = (url,options)=>new Promise((resolve,reject)=>{calls.push({url,options,resolve,reject});options.signal.abort=()=>reject(new Error('abort'));});
    vm.runInNewContext(source,{document,window,fetch,AbortController:Controller,URL,Date:{now:()=>now},Number});
    const settle = async()=>{for(let i=0;i<8;i++)await Promise.resolve();};
    return {timers,calls,badges,links,summaries,async advance(ms){now+=ms;for(const[id,t]of [...timers])if(t.at<=now){timers.delete(id);t.fn();}await settle();},async reply(response){calls.at(-1).resolve(response);await settle();},async visibility(hidden){document.hidden=hidden;listeners.get('visibilitychange')();await settle();},async page(event){winListeners.get(event)();await settle();}};
}
(async()=>{
    const labels = setup(); await labels.advance(60000); await labels.reply({ok:true,json:async()=>({nuevos:1})});
    assert.match(labels.links[0]['aria-label'], /Ver todos los mensajes/);
    assert.match(labels.links[1]['aria-label'], /Ver mensajes nuevos/);
    const s=setup();assert.equal(s.calls.length,0);await s.advance(59999);assert.equal(s.calls.length,0);await s.advance(1);assert.equal(s.calls.length,1);
    assert.equal(s.calls[0].url,'http://localhost/admin/mensajes/notificaciones.php');assert.equal(s.calls[0].options.credentials,'same-origin');assert.equal(s.calls[0].options.cache,'no-store');assert.equal(s.calls[0].options.redirect,'manual');
    await s.visibility(false);assert.equal(s.calls.length,1); // No solicitudes simultáneas.
    await s.reply({ok:true,status:200,json:async()=>({nuevos:5})});assert(s.badges.every(b=>b.textContent==='5'&&!b.hidden));assert(s.links.every(l=>l['aria-label'].includes('5')));assert(s.summaries[0].textContent.includes('5 mensajes'));
    await s.visibility(true);await s.advance(120000);assert.equal(s.calls.length,1);await s.visibility(false);await s.advance(0);assert.equal(s.calls.length,2);
    await s.reply({ok:true,status:200,json:async()=>({nuevos:0})});assert(s.badges.every(b=>b.hidden));assert.equal(s.summaries[0].textContent,'No hay mensajes nuevos.');
    await s.advance(60000);assert.equal(s.calls.length,3);await s.reply({ok:false,status:503});assert(s.badges.every(b=>b.hidden));assert(s.summaries[0].textContent.includes('no está disponible'));
    await s.advance(60000);await s.reply({ok:true,status:200,json:async()=>({nuevos:'<script>'})});assert(s.summaries[0].textContent.includes('no está disponible'));
    await s.advance(60000);await s.visibility(true);assert(s.calls.at(-1).options.signal.aborted);await s.visibility(false);await s.advance(60000);assert.equal(s.calls.length,6);
    await s.reply({ok:false,status:403});const length=s.calls.length;await s.advance(120000);assert.equal(s.calls.length,length);
    const timeout=setup();await timeout.advance(60000);await timeout.advance(10000);assert(timeout.calls[0].options.signal.aborted);await timeout.advance(50000);assert.equal(timeout.calls.length,2);
    const redirected=setup();await redirected.advance(60000);await redirected.reply({ok:false,type:'opaqueredirect',status:0});await redirected.advance(120000);assert.equal(redirected.calls.length,1);
    const hidden=setup(true);await hidden.advance(120000);assert.equal(hidden.calls.length,0);await hidden.visibility(false);await hidden.advance(0);assert.equal(hidden.calls.length,1);await hidden.page('pagehide');assert(hidden.calls[0].options.signal.aborted);await hidden.advance(120000);assert.equal(hidden.calls.length,1);await hidden.page('pageshow');await hidden.advance(0);assert.equal(hidden.calls.length,2);
    console.log('PASS: intervalo, pausa visible/oculta, aborto, sin solapamiento, timeout, errores, cero, sesión vencida y BFCache');
})().catch(e=>{console.error(e);process.exitCode=1;});
