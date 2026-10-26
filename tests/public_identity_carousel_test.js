'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/identity-carousel.js'), 'utf8');
let checks = 0;
function check(value, message) { assert.ok(value, message); checks++; }
function emitter(extra = {}) {
	const handlers = new Map();
	return Object.assign(extra, {
		addEventListener(event, handler) { if (!handlers.has(event)) handlers.set(event, new Set()); handlers.get(event).add(handler); },
		removeEventListener(event, handler) { handlers.get(event)?.delete(handler); },
		emit(event, data = {}) { handlers.get(event)?.forEach(handler => handler(data)); },
		count(event) { return handlers.get(event)?.size || 0; }
	});
}
function setup({ reduced = false, fail = false, observerAvailable = true } = {}) {
	const classes = new Set(), attributes = new Map(), timers = new Map(), ios = [], ros = [];
	let now = 0, serial = 0, animationCount = 0, canceled = 0, peakTimers = 0;
	const slides = Array.from({ length: 3 }, () => ({ hidden: false,
		animate() { animationCount++; return { cancel() { canceled++; } }; }
	}));
	const controls = { hidden: true }, position = { textContent: '1 de 3' }, announcement = { textContent: '' };
	const playback = emitter({ textContent: 'Pausar', setAttribute(k, v) { this[k] = v; } });
	const buttons = [-1, 1].map(step => emitter({ dataset: { identityStep: String(step) } }));
	const visibility = { offsetTop: 0, offsetParent: null };
	const carousel = emitter({
		offsetTop: 200, offsetParent: null, offsetHeight: 484,
		classList: { contains: c => classes.has(c), add: c => classes.add(c), remove: c => classes.delete(c) },
		querySelectorAll: selector => selector === '.identity-slides img' ? slides : buttons,
		querySelector: selector => ({ '.identity-controls': controls, '.identity-position': position,
			'.identity-announcement': announcement, '.identity-playback': playback })[selector],
		closest: () => visibility, contains: node => node === playback || buttons.includes(node), matches: () => false,
		setAttribute(k, v) { if (fail) throw new Error('synthetic initialization failure'); attributes.set(k, v); },
		removeAttribute: k => attributes.delete(k),
		getBoundingClientRect() { throw new Error('must not read animated geometry'); }
	});
	const motion = emitter({ matches: reduced });
	const document = emitter({ hidden: false, activeElement: null, querySelectorAll: () => [carousel] });
	const window = emitter({
		matchMedia: () => motion,
		setTimeout(handler, delay) { timers.set(++serial, { handler, due: now + delay, delay }); peakTimers = Math.max(peakTimers, timers.size); return serial; },
		clearTimeout(id) { timers.delete(id); },
		ResizeObserver: class { constructor(callback) { this.callback = callback; ros.push(this); } observe() {} disconnect() { this.disconnected = true; } }
	});
	if (observerAvailable) window.IntersectionObserver = class {
		constructor(callback, options) { this.callback = callback; this.options = options; ios.push(this); }
		observe(target) { this.target = target; } unobserve() {} disconnect() { this.disconnected = true; }
	};
	vm.runInNewContext(source, { document, window });
	const advance = ms => {
		const end = now + ms;
		while (true) {
			const next = [...timers.entries()].filter(([, t]) => t.due <= end).sort((a, b) => a[1].due - b[1].due)[0];
			if (!next) break;
			now = next[1].due; timers.delete(next[0]); next[1].handler();
		}
		now = end;
	};
	const see = (top = 0, intersecting = true) => ios[0].callback([{ boundingClientRect: { top }, rootBounds: { top: 0, bottom: 1000 }, isIntersecting: intersecting }]);
	return { slides, controls, position, announcement, playback, buttons, carousel, document, window,
		motion, timers, ios, ros, classes, attributes, see, advance,
		initialize: () => document.emit('DOMContentLoaded'),
		metrics: () => ({ animationCount, canceled, peakTimers }) };
}
const t = setup();
check(t.slides.every(s => !s.hidden) && t.controls.hidden, 'static fallback before JS');
t.initialize();
check(!t.controls.hidden && t.attributes.get('aria-roledescription') === 'carrusel', 'enhancement');
check(t.timers.size === 0, 'no timer until visibility confirmed');
check(t.metrics().animationCount === 0, 'initial image adds no transition to the existing entry reveal');
t.see();
check(t.slides.every(s => s.loading === 'eager'), 'remaining images fetched only when carousel becomes visible');
check(t.ios[0].target === t.carousel.closest() && [...t.timers.values()][0].delay === 7000, 'stable wrapper and 7 seconds');
t.advance(6999); check(t.position.textContent === '1 de 3', 'no early advance');
t.advance(1); check(t.position.textContent === '2 de 3' && t.announcement.textContent === '', 'automatic advance silent');
t.advance(7000); check(t.position.textContent === '3 de 3', 'second automatic step');
t.advance(7000); check(t.position.textContent === '1 de 3', 'wrap');
t.carousel.emit('mouseenter'); check(t.timers.size === 0, 'hover cancels timer');
t.advance(20000); check(t.position.textContent === '1 de 3', 'hover holds');
t.carousel.emit('mouseleave'); check(t.timers.size === 1, 'hover alone can resume');
t.advance(6999); check(t.position.textContent === '1 de 3', 'fresh full interval');
t.buttons[1].emit('click');
check(t.position.textContent === '2 de 3' && t.announcement.textContent === 'Fotografía 2 de 3', 'manual accessible change');
check(t.playback.textContent === 'Reanudar' && t.timers.size === 0, 'manual permanently pauses');
t.carousel.emit('mouseleave'); t.see(); t.document.emit('visibilitychange');
check(t.timers.size === 0, 'temporary condition changes cannot undo manual pause');
t.playback.emit('click'); check(t.timers.size === 1 && t.playback.textContent === 'Pausar', 'explicit resume');
t.carousel.emit('focusin', { relatedTarget: null }); check(t.timers.size === 0 && t.playback.textContent === 'Reanudar', 'focus entry pauses');
t.carousel.emit('focusin', { relatedTarget: t.buttons[1] });
t.playback.emit('click'); check(t.timers.size === 1, 'explicit keyboard resume while within');
t.carousel.emit('focusin', { relatedTarget: t.playback }); check(t.timers.size === 1, 'focus movement within does not restart pause');
t.document.hidden = true; t.document.emit('visibilitychange'); check(t.timers.size === 0, 'hidden tab');
t.advance(60000); check(t.position.textContent === '2 de 3', 'no hidden advances');
t.document.hidden = false; t.document.emit('visibilitychange'); t.advance(6999);
check(t.position.textContent === '2 de 3', 'no catch-up when active again');
t.advance(1); check(t.position.textContent === '3 de 3', 'active fresh interval');
t.see(700); check(t.timers.size === 0, 'under 60 percent actual carousel visibility pauses');
t.see(); check(t.timers.size === 1, 'return to view');
t.see(0, false); check(t.timers.size === 0, 'offscreen');
t.see();
t.motion.matches = true; t.motion.emit('change');
check(t.timers.size === 0 && t.playback.textContent === 'Reanudar', 'preference change stops autoplay');
const animationsBefore = t.metrics().animationCount;
t.buttons[0].emit('click'); check(t.metrics().animationCount === animationsBefore, 'no transition under reduced motion');
t.motion.matches = false; t.motion.emit('change'); check(t.timers.size === 0, 'preference removal does not override pause');
t.playback.emit('click'); t.advance(7000); check(t.metrics().animationCount > animationsBefore, 'transition restored');
t.initialize(); check(t.ios.length === 1 && t.buttons.every(b => b.count('click') === 1), 'no duplicate initialization');
check(t.metrics().peakTimers === 1, 'at most one timer');
t.ros[0].callback(); check(t.timers.size === 0, 'resize invalidates stale visibility');
t.see(); check(t.timers.size === 1, 'visibility reconfirmed after resize');
const r = setup({ reduced: true }); r.initialize(); r.see();
check(r.timers.size === 0 && r.metrics().animationCount === 0, 'reduced motion starts without autoplay or transition');
const pointer = setup(); pointer.initialize(); pointer.see();
pointer.playback.emit('pointerdown');
pointer.carousel.emit('focusin', { relatedTarget: null });
pointer.playback.emit('click', { detail: 1 });
check(pointer.playback.textContent === 'Reanudar' && pointer.timers.size === 0, 'pointer focus must not invert requested Pause into Resume');
const f = setup({ fail: true }); f.initialize();
check(f.slides.every(s => !s.hidden) && f.controls.hidden && !f.classes.has('is-enhanced'), 'initialization failure restores static presentation');
check(f.timers.size === 0 && f.ios[0].disconnected && f.buttons.every(b => b.count('click') === 0), 'failure removes timers observers listeners');
const absent = setup({ observerAvailable: false }); absent.initialize();
check(absent.slides.every(s => !s.hidden) && absent.controls.hidden, 'missing observer safely keeps static fallback');
check(!/setInterval|keydown|requestAnimationFrame/.test(source), 'no repeating timer, global keys or frame loop');
console.log(`PASS ${checks} identity carousel checks`);
