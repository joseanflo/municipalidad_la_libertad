'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
class Target {
    constructor() { this.listeners = {}; }
    addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
    dispatch(type) {
        const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
        for (const fn of this.listeners[type] || []) fn(event);
        return event;
    }
}
const form = new Target();
let submissions = 0;
form.requestSubmit = () => { if (!form.dispatch('submit').defaultPrevented) submissions++; };
const cancel = new Target(); cancel.focus = () => {};
const confirm = new Target();
const dialog = new Target();
dialog.open = false;
dialog.close = () => { dialog.open = false; };
dialog.showModal = () => { dialog.open = true; };
dialog.querySelector = selector => selector.includes('cancel') ? cancel : confirm;
const context = { document: { querySelector: () => dialog, querySelectorAll: () => [form], activeElement: { focus() {} } } };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../admin/assets/js/document_delete.js'), 'utf8'), context);
form.requestSubmit();
assert.equal(submissions, 0); assert.equal(dialog.open, true);
cancel.dispatch('click');
assert.equal(submissions, 0); assert.equal(dialog.open, false);
form.requestSubmit(); confirm.dispatch('click'); confirm.dispatch('click');
assert.equal(submissions, 1); assert.equal(dialog.open, false);
console.log('OK: confirmación independiente, cancelar conserva y confirmar envía una sola vez.');
