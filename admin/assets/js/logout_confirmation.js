(() => {
    'use strict';
    const dialog = document.querySelector('#admin-logout-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return; // Confirmación POST del servidor.
    let pending = null, approved = null, returnFocus = null, sending = false;
    const cancel = () => {
        pending = null;
        dialog.close();
        returnFocus?.focus();
    };
    document.querySelectorAll('form[data-logout-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
            if (sending) { event.preventDefault(); return; }
            if (approved === form) {
                approved = null;
                queueMicrotask(() => {
                    if (!event.defaultPrevented) {
                        sending = true;
                        form.querySelectorAll('button').forEach(button => { button.disabled = true; });
                    }
                });
                return;
            }
            event.preventDefault();
            if (dialog.open) return;
            form.querySelector('[name="confirmacion"]')?.remove();
            pending = form;
            returnFocus = event.submitter || document.activeElement;
            try {
                dialog.showModal();
                dialog.querySelector('[data-logout-cancel]').focus();
            } catch {
                pending = null;
                // Nunca cerrar sin confirmar: enviar solo el paso de confirmación del servidor.
                form.querySelector('[name="confirmacion"]')?.remove();
                HTMLFormElement.prototype.submit.call(form);
            }
        });
    });
    dialog.querySelector('[data-logout-cancel]').addEventListener('click', cancel);
    dialog.addEventListener('cancel', event => { event.preventDefault(); cancel(); });
    dialog.querySelector('[data-logout-submit]').addEventListener('click', () => {
        if (!pending || sending) return;
        const form = pending;
        pending = null;
        let confirmation = form.querySelector('[name="confirmacion"]');
        if (!confirmation) {
            confirmation = document.createElement('input');
            confirmation.type = 'hidden';
            confirmation.name = 'confirmacion';
            form.append(confirmation);
        }
        confirmation.value = 'si';
        approved = form;
        dialog.close();
        form.requestSubmit();
    });
})();
