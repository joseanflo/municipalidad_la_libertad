(() => {
    'use strict';
    const dialog = document.querySelector('#document-delete-dialog');
    if (!dialog) return;
    let pending = null;
    let approved = null;
    let returnFocus = null;
    document.querySelectorAll('form[data-document-delete]').forEach(form => {
        form.addEventListener('submit', event => {
            if (approved === form) { approved = null; return; }
            if (typeof dialog.showModal !== 'function') {
                if (!window.confirm(dialog.querySelector('p').textContent)) event.preventDefault();
                return;
            }
            event.preventDefault();
            if (dialog.open) return;
            pending = form;
            returnFocus = document.activeElement;
            dialog.showModal();
            dialog.querySelector('[data-delete-cancel]').focus();
        });
    });
    const cancel = () => { pending = null; dialog.close(); returnFocus?.focus(); };
    dialog.querySelector('[data-delete-cancel]').addEventListener('click', cancel);
    dialog.addEventListener('cancel', event => { event.preventDefault(); cancel(); });
    dialog.querySelector('[data-delete-confirm]').addEventListener('click', () => {
        if (!pending) return;
        const form = pending;
        pending = null;
        approved = form;
        dialog.close();
        form.requestSubmit();
    });
})();
