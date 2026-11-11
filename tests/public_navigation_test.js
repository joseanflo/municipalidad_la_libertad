'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/main.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function setup(desktop = true, hover = true) {
	const timers = new Map();
	let serial = 0, initialize;
	function emitter(extra = {}) {
		const handlers = new Map();
		return Object.assign(extra, {
			addEventListener(k, f) { if (!handlers.has(k)) handlers.set(k, []); handlers.get(k).push(f); },
			emit(k, event = {}) { for (const f of handlers.get(k) || []) f(event); },
			count(k) { return (handlers.get(k) || []).length; }
		});
	}
	const dropdowns = Array.from({ length: 2 }, () => {
		const toggle = emitter({ expanded: false, getAttribute(name) { return name === 'aria-expanded' ? String(this.expanded) : null; } });
		const link = emitter({});
		const item = emitter({});
		const tokens = new Set(), properties = new Map();
		const menu = { classList: { contains: value => tokens.has(value) }, scrollHeight: 100, offsetHeight: 100, clientHeight: 100, contains: target => target === item };
		const classes = new Set();
		const dropdown = emitter({
			classList: {add: name => classes.add(name), remove: name => classes.delete(name), contains: name => classes.has(name)},
			style: {setProperty: (name,value) => properties.set(name,value), removeProperty: name => properties.delete(name), getPropertyValue: name => properties.get(name)},
			getBoundingClientRect: () => ({top: 300, bottom: 344}),
			querySelector: selector => selector === ".nav-dropdown-toggle" ? toggle : selector === ".nav-link" ? link : selector === ".dropdown-menu" ? menu : item,
			contains: target => target === toggle || target === item || target === link
		});
		toggle.focus = () => { document.activeElement = toggle; dropdown.emit('focusin', { target: toggle }); };
		link.focus = () => { document.activeElement = link; dropdown.emit('focusin', { target: link }); };
		item.focus = () => { document.activeElement = item; dropdown.emit('focusin', { target: item }); };
		const instance = { show() { toggle.expanded = true; tokens.add('show'); }, hide() { toggle.expanded = false; tokens.delete('show'); dropdown.emit('hidden.bs.dropdown'); } };
		toggle.instance = instance;
		return { dropdown, toggle, link, item, menu, instance };
	});
	const layout = emitter({ matches: desktop });
	const pointer = emitter({ matches: hover });
	const panel = emitter({ contains: target => dropdowns.some(d => d.dropdown.contains(target)) });
	const window = emitter({
		bootstrap: { Collapse: { getOrCreateInstance: () => ({ hide() {} }) }, Dropdown: { getOrCreateInstance: toggle => toggle.instance } },
		scrollY: 0, matchMedia: query => query.includes('reduced-motion') ? {matches: true} : query.includes('any-hover') ? pointer : layout,
		setTimeout(f, delay) { timers.set(++serial, { f, delay }); return serial; },
		clearTimeout(id) { timers.delete(id); }
	});
	const document = {
		documentElement: { clientHeight: 900, classList: { add() {} } },
		activeElement: null,
		querySelector: selector => selector === '#menu-principal' ? panel : null,
		querySelectorAll: selector => selector === '.nav-item.dropdown' ? dropdowns.map(d => d.dropdown) : [],
		addEventListener: (event, f) => { initialize = f; }
	};
	vm.runInNewContext(source, { window, document, bootstrap: window.bootstrap });
	initialize();
	return { dropdowns, timers, window, document, panel, layout, pointer,
		resize(wide) { layout.matches = wide; layout.emit('change'); },
		setHover(value) { pointer.matches = value; pointer.emit('change'); },
		flush() { const pending = [...timers.values()]; timers.clear(); pending.forEach(t => t.f()); }
	};
}
const { dropdowns: [a, b], timers, window: events } = setup();
a.dropdown.emit('focusin', { target: a.toggle });
check(!a.toggle.expanded, 'focusing the toggle does not open before native activation');
a.dropdown.emit('focusin', { target: a.item });
check(a.toggle.expanded, 'focus on a link preserves keyboard opening');
// Bootstrap Escape from an item hides, then focuses the toggle.
a.instance.hide(); a.toggle.focus();
check(!a.toggle.expanded, 'Escape focus return must not reopen the menu');
a.dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(a.toggle.expanded, 'existing hover opening retained');
events.emit('keydown', { key: 'Escape', target: a.toggle, preventDefault() {}, stopPropagation() {} });
check(!a.toggle.expanded, 'Escape on toggle closes and stays closed');
a.dropdown.emit('pointerenter', {pointerType: 'mouse'}); b.dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(!a.toggle.expanded && b.toggle.expanded, 'opening another menu closes the previous one');
b.dropdown.emit('pointerleave', {pointerType: 'mouse'});
check(timers.size === 1 && [...timers.values()][0].delay === 100, 'existing close delay retained');
b.dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(timers.size === 0 && b.toggle.expanded, 'return cancels pending close');
b.dropdown.emit('focusout', { relatedTarget: b.item });
check(timers.size === 0, 'focus within the menu does not schedule close');
b.dropdown.emit('pointerleave', {pointerType: 'mouse'}); b.toggle.focus();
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
b.dropdown.emit('pointerleave', {pointerType: 'mouse'});
for (const { f } of [...timers.values()]) f();
check(!b.toggle.expanded, 'leaving menu actually closes the open state');
const styles = fs.readFileSync(path.join(__dirname, '../assets/css/styles.css'), 'utf8');
check(!styles.includes('.nav-link:focus::after'), 'pointer focus is not conflated with active-page underline');
check(styles.includes('.site-header .nav-link:focus-visible'), 'keyboard keeps a separate visible focus indicator');
// The confirmed regression: load wide, then narrow without reloading.
const dynamic = setup(true, true);
const [programs, other] = dynamic.dropdowns;
programs.dropdown.emit('pointerenter', {pointerType: 'mouse'});
programs.dropdown.emit('pointerleave', {pointerType: 'mouse'});
check(dynamic.timers.size === 1, 'wide hover retains its original close delay');
dynamic.resize(false);
check(!programs.toggle.expanded && dynamic.timers.size === 0, 'narrow resize clears old open state and pending close');
programs.dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(programs.dropdown.classList.contains('narrow-pointer-menu'), 'narrow mouse hover opts into out-of-flow presentation');
programs.dropdown.emit('pointerleave', {pointerType: 'mouse'});
check(dynamic.timers.size === 1, 'leaving option/submenu schedules the existing close, not a panel-wide hold');
dynamic.flush();
check(!programs.toggle.expanded, 'Programas closes while pointer moves toward Noticias inside panel');
check(!programs.dropdown.classList.contains('narrow-pointer-menu'), 'closing removes mouse-only presentation');
programs.dropdown.emit('pointerenter', {pointerType: 'mouse'});
other.dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(!programs.toggle.expanded && other.toggle.expanded, 'narrow hover closes previous flyout without moving inline rows');
check(dynamic.panel.count('pointerleave') === 0, 'no panel-wide hold-open handler remains');
other.dropdown.emit('pointerleave', {pointerType: 'mouse'}); dynamic.flush();
check(!other.toggle.expanded, 'closing does not require leaving panel');
programs.dropdown.emit('pointerenter', {pointerType: 'mouse'});
dynamic.resize(true);
check(!programs.toggle.expanded, 'returning to wide layout clears inline open states');
programs.dropdown.emit('pointerenter', {pointerType: 'mouse'});
programs.dropdown.emit('pointerleave', {pointerType: 'mouse'});
dynamic.flush();
check(!programs.toggle.expanded, 'wide layout regains mouseleave closing without reload');
for (let i = 0; i < 5; i++) { dynamic.resize(false); dynamic.resize(true); }
check(programs.dropdown.count('pointerenter') === 1 && programs.dropdown.count('pointerleave') === 1, 'resize never duplicates pointer handlers');
check(dynamic.window.count('keydown') === 1, 'resize never duplicates Escape handler');
const narrowMouse = setup(false, true);
narrowMouse.dropdowns[0].dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(narrowMouse.dropdowns[0].toggle.expanded, 'initial narrow load supports real mouse hover');
narrowMouse.setHover(false);
check(!narrowMouse.dropdowns[0].toggle.expanded, 'pointer capability change clears stale states');
narrowMouse.dropdowns[0].dropdown.emit('pointerenter', {pointerType: 'mouse'});
check(!narrowMouse.dropdowns[0].toggle.expanded, 'hover capability is required independently of width');
const touch = setup(false, false);
touch.dropdowns[0].dropdown.emit('pointerenter', {pointerType: 'touch'});
check(!touch.dropdowns[0].toggle.expanded, 'touch pointer never opens by synthetic hover');
touch.dropdowns[0].instance.show(); touch.dropdowns[1].toggle.emit('click');
check(!touch.dropdowns[0].toggle.expanded, 'explicit touch control still closes other submenus');
const hybrid = setup(false, true);
hybrid.dropdowns[0].dropdown.emit('pointerenter', {pointerType: 'touch'});
check(!hybrid.dropdowns[0].toggle.expanded, 'touch does not hover even on a mouse-capable hybrid');
const focused = hybrid.dropdowns[0];
focused.dropdown.emit('pointerenter', {pointerType: 'mouse'});
hybrid.panel.emit('keydown', {key: 'Tab'});
check(!focused.dropdown.classList.contains('narrow-pointer-menu') && focused.toggle.expanded, 'keyboard switches back to existing inline presentation without closing content');
focused.item.focus();
hybrid.window.emit('keydown', {key: 'Escape', target: focused.item, preventDefault() {}, stopPropagation() {}});
check(!focused.toggle.expanded && hybrid.document.activeElement === focused.toggle, 'narrow Escape returns to visible control and stays closed');
focused.instance.show(); hybrid.resize(true);
check(!focused.toggle.expanded && hybrid.document.activeElement === focused.link, 'resizing restores focus when mobile control becomes hidden');
focused.instance.show(); hybrid.panel.emit('hidden.bs.collapse');
check(!focused.toggle.expanded, 'closing navigation panel clears submenu state');
const pointerOnly = setup(false, true), target = pointerOnly.dropdowns[0];
target.dropdown.emit('pointerenter', {pointerType: 'mouse'});
target.dropdown.emit('pointerleave', {pointerType: 'mouse'});
target.dropdown.emit('pointerenter', {pointerType: 'mouse'});
pointerOnly.flush();
check(target.toggle.expanded, 'entering or returning to submenu cancels pending close');
target.dropdown.emit('pointerleave', {pointerType: 'mouse'});
pointerOnly.panel.emit('keydown', {key: 'Tab'});
check(pointerOnly.timers.size === 0 && target.toggle.expanded, 'keyboard takeover cancels pending pointer close');
target.toggle.emit('click', {pointerType: 'touch'});
check(!target.dropdown.classList.contains('narrow-pointer-menu'), 'touch control removes mouse-only layout on hybrid');
target.dropdown.emit('pointerenter', {pointerType: 'mouse'});
pointerOnly.document.documentElement.clientHeight = 340;
pointerOnly.window.emit('resize');
check(target.dropdown.style.getPropertyValue('--pointer-menu-top') === '-100px', 'flyout fits a short viewport by changing only its offset');
pointerOnly.window.emit('scroll', {target: target.item});
check(target.dropdown.style.getPropertyValue('--pointer-menu-top') === '-100px', 'scroll inside flyout does not move the panel or page');
pointerOnly.resize(true);
check(!target.dropdown.classList.contains('narrow-pointer-menu'), 'wide layout never retains narrow overlay class');
check(styles.includes('.navigation-enhanced .nav-item.dropdown.narrow-pointer-menu > .dropdown-menu'), 'flyout CSS is opt-in and component-scoped');
console.log(`PASS ${checks} public navigation checks`);
