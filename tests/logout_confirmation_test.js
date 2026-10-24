'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../admin/assets/js/logout_confirmation.js'), 'utf8');
let checks = 0;
function check(value, label) { assert.ok(value, label); checks++; }
function setup(modal = true, fail = false) {
    const handlers = {}, queue = [];
    let field = null, submitted = 0, active = null;
    const button = name => ({ disabled: false, focus() { active = this; }, addEventListener(event, fn) { handlers[name + ':' + event] = fn; } });
    const cancel = button('cancel'), confirm = button('confirm'), origin = button('origin');
    const dialog = { open: false, close() { this.open = false; },
        querySelector(s) { return s.includes('cancel') ? cancel : confirm; },
        addEventListener(event, fn) { handlers['dialog:' + event] = fn; } };
    if (modal) dialog.showModal = () => { if (fail) throw Error('synthetic'); dialog.open = true; };
    const form = { querySelector() { return field; }, querySelectorAll() { return [origin]; },
        append(value) { field = value; value.remove = () => { field = null; }; },
        addEventListener(event, fn) { handlers['form:' + event] = fn; },
        requestSubmit() { const e = { defaultPrevented: false, submitter: origin, preventDefault() { this.defaultPrevented = true; } };
            handlers['form:submit']?.(e); if (!e.defaultPrevented) submitted++;
            while (queue.length) queue.shift()(); return e; } };
    const document = { activeElement: origin, querySelector() { return dialog; }, querySelectorAll() { return [form]; }, createElement() { return {}; } };
    vm.runInNewContext(source, { document, queueMicrotask(fn) { queue.push(fn); }, HTMLFormElement: { prototype: { submit() { submitted++; } } } });
    return { form, dialog, origin, cancel, get active() { return active; }, get submitted() { return submitted; }, get field() { return field; },
        cancelClick() { handlers['cancel:click'](); }, escape() { const e = { prevented: false, preventDefault() { this.prevented = true; } }; handlers['dialog:cancel'](e); return e; },
        confirmClick() { handlers['confirm:click'](); } };
}
for (const role of ['Administrador', 'Editor']) {
    const s = setup();
    check(s.form.requestSubmit().defaultPrevented && s.submitted === 0 && s.dialog.open, role + ': no request before confirmation');
    check(s.active === s.cancel, 'initial focus Cancelar');
    s.cancelClick(); check(!s.dialog.open && s.submitted === 0 && s.active === s.origin, 'cancel returns focus without logout');
    s.form.requestSubmit(); check(s.escape().prevented && !s.dialog.open && s.submitted === 0 && s.active === s.origin, 'Escape cancels without request');
    s.form.requestSubmit(); s.confirmClick(); check(s.submitted === 1 && s.field.name === 'confirmacion' && s.field.value === 'si', 'explicit confirmed POST');
    s.confirmClick(); s.form.requestSubmit(); check(s.submitted === 1 && s.origin.disabled, 'repeat prevented');
}
const fallback = setup(false); fallback.form.requestSubmit(); check(fallback.submitted === 1 && !fallback.field, 'unsupported modal uses server confirmation, never confirmed POST');
const failed = setup(true, true); failed.form.requestSubmit(); check(failed.submitted === 1 && !failed.field, 'modal failure falls back safely to server confirmation');
console.log(`PASS ${checks} logout dialog checks`);
