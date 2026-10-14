(() => {
    'use strict';

    const initialize = () => {
        const forms = [...document.querySelectorAll('form.project-form, form.project-upload-form, form.project-image-replace-form')];
        if (!forms.length) return;
        const valueOf = (field) => {
            if (field.type === 'file') {
                return JSON.stringify([...field.files].map(file => [file.name, file.size, file.type, file.lastModified]));
            }
            if (field.type === 'checkbox' || field.type === 'radio') return String(field.checked);
            if (field.tagName === 'SELECT' && field.multiple) {
                return JSON.stringify([...field.selectedOptions].map(option => option.value));
            }
            return field.value;
        };
        const states = forms.map(form => {
            const fields = [...form.elements].filter(field => field.name && !field.disabled
                && !['hidden', 'submit', 'button', 'reset'].includes(field.type));
            return {
                form, fields, baseline: new Map(fields.map(field => [field, valueOf(field)])), touched: new Set(),
                pending: Boolean(form.querySelector('.project-field-error')
                    || form.previousElementSibling?.matches('.admin-alert-error')),
            };
        });
        const dirty = state => state.pending || state.fields.some(field => state.touched.has(field)
            && valueOf(field) !== state.baseline.get(field));
        let leaving = false;
        const hasChanges = (except = null) => !leaving && states.some(state => state.form !== except && dirty(state));

        states.forEach(state => {
            const changed = event => {
                if (!state.baseline.has(event.target)) return;
                state.touched.add(event.target);
            };
            state.form.addEventListener('input', changed);
            state.form.addEventListener('change', changed);
            state.form.addEventListener('reset', () => setTimeout(() => {
                state.touched.clear();
                state.fields.forEach(field => {
                    if (valueOf(field) !== state.baseline.get(field)) state.touched.add(field);
                });
            }, 0));
        });

        const message = 'Tienes cambios sin guardar. Si sales de esta página, perderás la información ingresada. ¿Deseas continuar?';
        const dialog = document.createElement('dialog');
        dialog.className = 'admin-unsaved-dialog';
        dialog.setAttribute('aria-labelledby', 'admin-unsaved-title');
        dialog.setAttribute('aria-describedby', 'admin-unsaved-message');
        dialog.innerHTML = '<h2 id="admin-unsaved-title">Cambios sin guardar</h2>'
            + '<p id="admin-unsaved-message"></p><div class="admin-unsaved-actions">'
            + '<button type="button" class="admin-button admin-button-primary" data-unsaved-stay>Seguir editando</button>'
            + '<button type="button" class="admin-button" data-unsaved-leave>Salir sin guardar</button></div>';
        dialog.querySelector('p').textContent = message;
        document.body.append(dialog);
        let proceed = null;
        let returnFocus = null;
        const cancel = () => {
            proceed = null;
            if (dialog.open) dialog.close();
            returnFocus?.focus();
        };
        dialog.querySelector('[data-unsaved-stay]').addEventListener('click', cancel);
        dialog.addEventListener('cancel', event => { event.preventDefault(); cancel(); });
        dialog.querySelector('[data-unsaved-leave]').addEventListener('click', () => {
            const action = proceed;
            proceed = null;
            dialog.close();
            if (action) { leaving = true; action(); }
        });
        const confirmLeave = action => {
            if (dialog.open) return;
            if (typeof dialog.showModal !== 'function') {
                if (window.confirm(message)) { leaving = true; action(); }
                return;
            }
            returnFocus = document.activeElement;
            proceed = action;
            dialog.showModal();
            dialog.querySelector('[data-unsaved-stay]').focus();
        };
        document.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
                || event.shiftKey || event.altKey || link.hasAttribute('download')
                || (link.target && link.target !== '_self')) return;
            const url = new URL(link.href, location.href);
            if (!['http:', 'https:'].includes(url.protocol)) return;
            // Los anclajes dentro de esta página no abandonan el formulario.
            if (url.origin === location.origin && url.pathname === location.pathname
                && url.search === location.search && link.getAttribute('href').includes('#')) return;
            if (!hasChanges()) return;
            event.preventDefault();
            confirmLeave(() => location.assign(url.href));
        });
        document.addEventListener('submit', event => {
            if (event.defaultPrevented || leaving) return;
            const protectedForm = states.some(state => state.form === event.target);
            if (hasChanges(protectedForm ? event.target : null)) {
                event.preventDefault();
                const submitter = event.submitter;
                confirmLeave(() => event.target.requestSubmit(submitter || undefined));
                return;
            }
            // El submit se emite tras la validación HTML. Si otro listener cancela el
            // guardado, conservar la protección. No se envía ni reenvía desde aquí.
            queueMicrotask(() => {
                if (!event.defaultPrevented) leaving = true;
            });
        });
        window.addEventListener('beforeunload', event => {
            if (!hasChanges()) return;
            event.preventDefault();
            event.returnValue = '';
        });
        // Si el navegador restaura esta página desde su caché, reactivar protección.
        window.addEventListener('pageshow', event => { if (event.persisted) leaving = false; });
    };
    const ready = () => requestAnimationFrame(initialize);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, { once: true });
    else ready();
})();
