'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/main.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function setup({ reduced = false, observer = true, fault = '' } = {}) {
    const events = new Map(), docEvents = new Map(), frames = new Map(), ios = [];
    let serial = 0, operations = [], throwOnRead = false;
    function node(name) {
        const classes = new Set();
        let cssText = '';
        const style = { get cssText() { return cssText; }, set cssText(value) { operations.push('style-write'); cssText = value; } };
        const result = { tagName: name.toUpperCase(), style, children: [], offsetTop: 0, offsetLeft: 0,
            offsetWidth: 200, offsetHeight: 80, clientTop: 0, clientLeft: 0, offsetParent: null,
            className: '', setAttribute(k, v) { this[k] = v; },
            contains(other) { return other === this; },
            append(n) { this.children.push(n); n.parentElement = this; }, remove() { this.removed = true; },
            classList: { add(...names) { operations.push('write'); for (const c of names) classes.add(c); }, remove(...names) { operations.push('write'); for (const c of names) classes.delete(c); }, contains(c) { return classes.has(c); } },
            getBoundingClientRect() {
                if (throwOnRead) throw new Error('synthetic read error');
                if (this.className === 'reveal-anchor') {
                    const top = Number(this.style.cssText.match(/top:([^p]+)px/)[1]) - window.scrollY;
                    const height = Number(this.style.cssText.match(/height:([^p]+)px/)[1]);
                    operations.push('read'); return { top, bottom: top + height };
                }
                throw new Error('Animated bounds must not be observed');
            } };
        for (const key of ['offsetTop', 'offsetLeft', 'offsetWidth', 'offsetHeight']) {
            let value = result[key];
            Object.defineProperty(result, key, { get() { operations.push('layout-read'); return value; }, set(next) { value = next; } });
        }
        return result;
    }
    const body = node('body'), root = node('html'); root.clientHeight = 900;
    const current = node('div'), future = node('div'); current.offsetTop = 400; future.offsetTop = 1100;
    const elements = [current, future];
    const preference = { matches: reduced, addEventListener(k, f) { this.change = f; }, removeEventListener() { this.change = null; } };
    const window = { scrollY: 0, matchMedia: () => preference,
        addEventListener(k, f) { if (!events.has(k)) events.set(k, new Set()); events.get(k).add(f); },
        removeEventListener(k, f) { events.get(k)?.delete(f); },
        requestAnimationFrame(f) { const id = ++serial; frames.set(id, f); return id; }, cancelAnimationFrame(id) { frames.delete(id); } };
    const document = { body, documentElement: root, createElement: node,
        addEventListener(k, f) { docEvents.set(k, f); }, removeEventListener(k, f) { if (docEvents.get(k) === f) docEvents.delete(k); },
        querySelector() { return null; }, querySelectorAll(q) { return q === '.reveal-up' ? elements : []; } };
    class IO {
        constructor(callback, options) { this.callback = callback; this.options = options; this.observed = []; ios.push(this); }
        observe(e) { if (fault === 'observe') throw new Error('synthetic observe error'); this.observed.push(e); }
        disconnect() { this.disconnected = true; }
    }
    class RO { constructor(callback) { this.callback = callback; } observe() {} disconnect() { this.disconnected = true; } }
    if (observer) window.IntersectionObserver = IO;
    window.ResizeObserver = RO;
    vm.runInNewContext(source, { document, window, IntersectionObserver: IO, ResizeObserver: RO });
    docEvents.get('DOMContentLoaded')();
    return { current, future, elements, window, document, ios, preference, frames, events,
        get anchors() { return body.children[0]?.children || []; }, get host() { return body.children[0]; },
        get operations() { return operations; }, clear() { operations = []; },
        entry(index, intersects) { ios[0].callback([{ target: this.anchors[index], isIntersecting: intersects }]); },
        exit(index, intersects) { ios[1].callback([{ target: this.anchors[index], isIntersecting: intersects }]); },
        event(k, value) { for (const f of events.get(k) || []) f(value); docEvents.get(k)?.(value); },
        flush() { const pending = [...frames.values()]; frames.clear(); for (const f of pending) f(); }, failRead() { throwOnRead = true; } };
}
const ready = e => e.classList.contains('reveal-ready');
const visible = e => e.classList.contains('is-visible');
const s = setup();
check(s.ios.length === 2 && s.ios[0].options.threshold === 0.15 && s.ios[0].options.rootMargin === '0px 0px -8% 0px', 'entry parameters retained, viewport exit separate');
check(s.ios.every(io => io.observed.every(e => e.className === 'reveal-anchor')), 'both observers use stationary references');
check(s.host['aria-hidden'] === 'true', 'references excluded from accessible tree');
check(!ready(s.current) && !visible(s.current), 'already presented content never hidden on initialization');
check(ready(s.future) && !visible(s.future), 'offscreen element prepared before entry');
s.entry(0, true); check(!ready(s.current) && !visible(s.current), 'initial callback does not restart presented content');
s.window.scrollY = 400; s.entry(1, true); check(ready(s.future) && visible(s.future), 'prepared entrance plays once');
s.clear(); for (let i = 0; i < 50; i++) { s.entry(1, false); s.entry(1, true); s.exit(1, true); }
check(s.operations.every(op => op === 'read') && visible(s.future), 'boundary oscillations cannot write or restart');
s.exit(1, false); check(visible(s.future), 'stale exit cannot hide visible content');
s.window.scrollY = 1200; s.exit(1, false); check(ready(s.future) && !visible(s.future), 'complete exit above rearms');
s.window.scrollY = 400; s.entry(1, true); check(visible(s.future), 'return from above repeats');
s.window.scrollY = 0; s.exit(1, false); check(!visible(s.future) && ready(s.future), 'complete exit below rearms');
s.window.scrollY = 400; s.entry(1, true); check(visible(s.future), 'return from below repeats');
s.window.scrollY = 1200; s.exit(1, false); s.window.scrollY = 400; s.entry(1, true);
check(visible(s.future), 'early exit/return works without animationend or timer');
s.clear(); for (let i = 0; i < 40; i++) s.event('scroll');
check(s.frames.size === 0 && s.operations.length === 0, 'scroll does not scan geometry or schedule reveal frames');
s.future.offsetTop = 1300; s.event('resize'); s.event('resize'); check(s.frames.size === 1, 'layout updates batched'); s.flush();
check(s.anchors[1].style.cssText.includes('top:1300px'), 'reference follows layout changes');
s.clear(); s.event('resize'); s.flush();
check(s.operations.lastIndexOf('layout-read') < s.operations.indexOf('style-write'), 'all geometry reads precede reference style writes');
s.event('load', { target: { tagName: 'IMG' } }); check(s.frames.size === 1, 'image load recalibrates'); s.flush();
s.event('pageshow'); check(s.frames.size === 1, 'history restoration recalibrates'); s.flush();
s.preference.change(); check(s.host.removed && s.elements.every(e => !ready(e) && !visible(e)), 'preference change restores visible base');
const failed = setup({ fault: 'observe' });
check(failed.elements.every(e => !ready(e) && !visible(e)) && failed.host.removed, 'initialization failure fails open');
const x = setup(); x.failRead(); x.entry(1, true);
check(x.host.removed && x.elements.every(e => !ready(e) && !visible(e)), 'callback failure fails open after preparation');
for (const options of [{ reduced: true }, { observer: false }]) {
    const x = setup(options); check(x.ios.length === 0 && x.elements.every(e => !ready(e)), 'reduced motion/no observer never hides content');
}
const css = fs.readFileSync(path.join(__dirname, '../assets/css/styles.css'), 'utf8');
check(/\.reveal-up\s*\{\s*opacity:\s*1;\s*transform:\s*none;/.test(css), 'no-JavaScript base visible');
check(/prefers-reduced-motion: no-preference[\s\S]*\.reveal-up\.reveal-ready:not\(\.is-visible\)/.test(css), 'pending hidden state requires opt-in and no reduced motion');
check(css.includes('animation: reveal-up .75s ease var(--reveal-delay, 0s) backwards'), 'duration retained');
for (const delay of ['.12s', '.22s', '.32s', '.42s']) check(css.includes('--reveal-delay: ' + delay), 'delay retained ' + delay);
check(!source.includes("addEventListener('scroll', scheduleReset"), 'previous rearm implementation removed');
check(source.indexOf("classList.add('navigation-enhanced')") < source.indexOf("const anchors = document.createElement"), 'navigation settles before initial reveal preparation');
const keyboard = setup(); keyboard.event('focusin', { target: keyboard.future });
check(!ready(keyboard.future) && !visible(keyboard.future), 'keyboard focus reveals content immediately without animation');
check(/\.reveal-observers[^}]*visibility: hidden; pointer-events: none/.test(css), 'references invisible and non-interactive');
console.log(`PASS ${checks} public reveal checks`);
