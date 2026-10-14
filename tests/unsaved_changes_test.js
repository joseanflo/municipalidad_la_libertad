'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');

class Target {
    constructor() { this.listeners = new Map(); }
    addEventListener(type, callback) {
        const callbacks = this.listeners.get(type) || [];
        callbacks.push(callback);
        this.listeners.set(type, callbacks);
    }
    dispatch(type, properties = {}) {
        const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...properties };
        for (const callback of this.listeners.get(type) || []) callback(event);
        return event;
    }
}

function setup(pending = false) {
    const fields = [
        { name: 'title', value: 'Original', type: 'text' },
        { name: 'description', value: '', type: 'textarea' },
        { name: 'order', value: '0', type: 'number' },
        { name: 'visible', checked: true, type: 'checkbox' },
        { name: 'file', files: [], type: 'file' },
        { name: 'category', value: 'A', tagName: 'SELECT', type: 'select-one' },
        { name: 'csrf_token', value: 'system', type: 'hidden' },
    ];
    const form = new Target();
    form.elements = fields;
    form.querySelector = () => pending ? {} : null;
    const document = new Target();
    document.readyState = 'complete';
    document.querySelectorAll = () => [form];
    document.activeElement = { focus() {} };
    document.body = { append() {} };
    const stay = new Target(); stay.focus = () => {};
    const leave = new Target();
    const dialog = new Target();
    dialog.open = false;
    dialog.setAttribute = () => {};
    dialog.showModal = () => { dialog.open = true; };
    dialog.close = () => { dialog.open = false; };
    dialog.querySelector = selector => selector === 'p' ? {} : selector.includes('stay') ? stay : leave;
    document.createElement = () => dialog;
    const window = new Target();
    const destinations = [];
    const tasks = [];
    const context = {
        document, window, URL, location: { href: 'http://local/edit', origin: 'http://local', pathname: '/edit', search: '', assign: url => destinations.push(url) },
        requestAnimationFrame: callback => callback(), queueMicrotask: callback => tasks.push(callback), setTimeout: callback => callback(),
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../admin/assets/js/unsaved_changes.js'), 'utf8'), context);
    const unload = () => window.dispatch('beforeunload');
    const input = index => form.dispatch('input', { target: fields[index] });
    const click = (href = 'http://local/other') => {
        const link = { href, target: '', hasAttribute: () => false, getAttribute: () => href };
        return document.dispatch('click', { target: { closest: () => link }, button: 0 });
    };
    return { fields, form, document, window, dialog, stay, leave, destinations, tasks, unload, input, click };
}

let test = setup();
assert.equal(test.unload().defaultPrevented, false);
assert.equal(test.click().defaultPrevented, false);
test.fields[0].value = 'Cambios'; test.input(0);
assert.equal(test.unload().defaultPrevented, true);
assert.equal(test.unload().returnValue, '');
assert.equal(test.click().defaultPrevented, true);
assert.equal(test.dialog.open, true);
test.stay.dispatch('click');
assert.equal(test.dialog.open, false);
assert.equal(test.fields[0].value, 'Cambios');
assert.equal(test.destinations.length, 0);
test.fields[0].value = 'Original'; test.input(0);
assert.equal(test.unload().defaultPrevented, false);
for (const [index, property, value] of [[1, 'value', 'Descripción'], [2, 'value', '2'], [3, 'checked', false],
    [4, 'files', [{ name: 'a.pdf', size: 123, type: 'application/pdf', lastModified: 1 }]], [5, 'value', 'B']]) {
    test = setup();
    test.fields[index][property] = value; test.input(index);
    assert.equal(test.unload().defaultPrevented, true);
}
test = setup();
test.fields[6].value = 'csrf-renewed'; test.input(6);
assert.equal(test.unload().defaultPrevented, false);
test.fields[0].value = 'Inicialización sin evento';
assert.equal(test.unload().defaultPrevented, false);
test = setup();
test.fields[0].value = 'Cambios'; test.input(0);
assert.equal(test.click('http://local/edit#anchor').defaultPrevented, false);
test.click(); test.leave.dispatch('click');
assert.deepEqual(test.destinations, ['http://local/other']);
assert.equal(test.unload().defaultPrevented, false);
test.window.dispatch('pageshow', { persisted: true });
assert.equal(test.unload().defaultPrevented, true);
test = setup();
test.fields[0].value = 'Guardar'; test.input(0);
const submit = test.document.dispatch('submit', { target: test.form });
assert.equal(submit.defaultPrevented, false);
test.tasks.forEach(callback => callback());
assert.equal(test.unload().defaultPrevented, false);
test = setup();
test.fields[0].value = 'Guardar cancelado'; test.input(0);
const cancelled = test.document.dispatch('submit', { target: test.form });
cancelled.preventDefault();
test.tasks.forEach(callback => callback());
assert.equal(test.unload().defaultPrevented, true);
test = setup(true);
assert.equal(test.unload().defaultPrevented, true);
test = setup();
test.fields[0].value = 'Cambios'; test.input(0);
let submissions = 0;
const other = { requestSubmit() { submissions++; test.document.dispatch('submit', { target: other }); } };
assert.equal(test.document.dispatch('submit', { target: other }).defaultPrevented, true);
test.leave.dispatch('click');
assert.equal(submissions, 1);
console.log('OK: cambios reales/restaurados, controles/archivos, modal, beforeunload, submit/cancelación, errores del servidor y ausencia de reenvíos duplicados.');
