const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../assets/js/documents_navigation.js'), 'utf8');
for (const hash of ['#documentos-requisitos', '#tramites', '']) {
    const classes = new Set();
    const listeners = {};
    const window = { location: { hash }, addEventListener: (name, callback) => { listeners[name] = callback; } };
    vm.runInNewContext(source, { window, document: { documentElement: { classList: { toggle: (value, enabled) => enabled ? classes.add(value) : classes.delete(value) } } } });
    assert.equal(classes.has('documents-anchor-navigation'), hash === '#documentos-requisitos');
    window.location.hash = '#tramites';
    listeners.hashchange();
    assert.equal(classes.size, 0);
}
console.log('OK: desplazamiento directo solo para el catálogo; otros fragmentos conservan su comportamiento');
