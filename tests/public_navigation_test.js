'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/main.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function setup(desktop = true) {
	const timers = new Map();
	let serial = 0, initialize;
	function emitter(extra = {}) {
		const handlers = new Map();
		return Object.assign(extra, {
			addEventListener(k, f) { if (!handlers.has(k)) handlers.set(k, []); handlers.get(k).push(f); },
			emit(k, event = {}) { for (const f of handlers.get(k) || []) f(event); }
		});
	}
	const dropdowns = Array.from({ length: 2 }, () => {
		const toggle = emitter({ expanded: false });
		const link = emitter({});
		const item = emitter({});
		const dropdown = emitter({
			querySelector: selector => selector === ".nav-dropdown-toggle" ? toggle : selector === ".nav-link" ? link : item,
			contains: target => target === toggle || target === item || target === link
		});
		toggle.focus = () => dropdown.emit('focusin', { target: toggle });
		link.focus = () => dropdown.emit('focusin', { target: link });
		item.focus = () => dropdown.emit('focusin', { target: item });
		const instance = { show() { toggle.expanded = true; }, hide() { toggle.expanded = false; } };
		toggle.instance = instance;
		return { dropdown, toggle, link, item, instance };
	});
	const window = emitter({
		bootstrap: { Collapse: { getOrCreateInstance: () => ({ hide() {} }) }, Dropdown: { getOrCreateInstance: toggle => toggle.instance } },
		scrollY: 0, matchMedia: query => ({ matches: query.includes('reduced-motion') || desktop }),
		setTimeout(f, delay) { timers.set(++serial, { f, delay }); return serial; },
		clearTimeout(id) { timers.delete(id); }
	});
	const document = {
		documentElement: { classList: { add() {} } },
		querySelector: () => null,
		querySelectorAll: selector => selector === '.nav-item.dropdown' ? dropdowns.map(d => d.dropdown) : [],
		addEventListener: (event, f) => { initialize = f; }
	};
	vm.runInNewContext(source, { window, document, bootstrap: window.bootstrap });
	initialize();
	return { dropdowns, timers, window };
}
const { dropdowns: [a, b], timers, window: events } = setup();
a.dropdown.emit('focusin', { target: a.toggle });
check(!a.toggle.expanded, 'focusing the toggle does not open before native activation');
a.dropdown.emit('focusin', { target: a.item });
check(a.toggle.expanded, 'focus on a link preserves keyboard opening');
// Bootstrap Escape from an item hides, then focuses the toggle.
a.instance.hide(); a.toggle.focus();
check(!a.toggle.expanded, 'Escape focus return must not reopen the menu');
a.dropdown.emit('mouseenter');
check(a.toggle.expanded, 'existing hover opening retained');
events.emit('keydown', { key: 'Escape', target: a.toggle, preventDefault() {}, stopPropagation() {} });
check(!a.toggle.expanded, 'Escape on toggle closes and stays closed');
a.dropdown.emit('mouseenter'); b.dropdown.emit('mouseenter');
check(!a.toggle.expanded && b.toggle.expanded, 'opening another menu closes the previous one');
b.dropdown.emit('mouseleave');
check(timers.size === 1 && [...timers.values()][0].delay === 100, 'existing close delay retained');
b.dropdown.emit('mouseenter');
check(timers.size === 0 && b.toggle.expanded, 'return cancels pending close');
b.dropdown.emit('focusout', { relatedTarget: b.item });
check(timers.size === 0, 'focus within the menu does not schedule close');
b.dropdown.emit('mouseleave'); b.toggle.focus();
check(timers.size === 0, 'toggle focus cancels a pending hover close');
const mobile = setup(false).dropdowns;
mobile[0].instance.show(); mobile[1].toggle.emit('click');
check(!mobile[0].toggle.expanded, 'mobile activation closes the other menu');
mobile[1].dropdown.emit('focusin', { target: mobile[1].toggle });
check(!mobile[1].toggle.expanded, 'mobile focus leaves activation to Bootstrap');


const headerSource = fs.readFileSync(path.join(__dirname, '../includes/header.php'), 'utf8');
check(!headerSource.includes('bi-chevron-down'), 'Public dropdowns have no chevrons');
check((headerSource.match(/class="nav-dropdown-toggle"/g) || []).length === 4, 'Four separate mobile controls preserve category links');
check(!headerSource.includes('departamentos'), 'No canceled department destination in navigation');

a.link.focus();
check(a.toggle.expanded, 'focusing a desktop category opens its submenu');
events.emit('keydown', {key: 'Escape', target: a.item, preventDefault() {}, stopPropagation() {}});
check(!a.toggle.expanded, 'Escape returns focus to category link without reopening');
a.dropdown.emit('keydown', {key: ' ', target: a.link, preventDefault() {}});
check(a.toggle.expanded, 'Space opens category and moves focus into submenu');
a.instance.hide();
a.dropdown.emit('keydown', {key: 'ArrowDown', target: a.link, preventDefault() {}});
check(a.toggle.expanded, 'ArrowDown opens category submenu');
b.dropdown.emit('mouseleave');
for (const { f } of [...timers.values()]) f();
check(!b.toggle.expanded, 'leaving menu actually closes the open state');
const styles = fs.readFileSync(path.join(__dirname, '../assets/css/styles.css'), 'utf8');
check(!styles.includes('.nav-link:focus::after'), 'pointer focus is not conflated with active-page underline');
check(styles.includes('.site-header .nav-link:focus-visible'), 'keyboard keeps a separate visible focus indicator');
console.log(`PASS ${checks} public navigation checks`);
