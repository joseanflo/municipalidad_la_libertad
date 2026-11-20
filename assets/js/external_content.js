(() => {
    'use strict';
    const key = 'municipal.external-content.v1';
    const duration = 30 * 24 * 60 * 60 * 1000;
    const services = ['facebook', 'maps'];
    const labels = { facebook: 'Facebook', maps: 'Google Maps' };
    const empty = () => ({ facebook: false, maps: false, expires: 0 });
    let choice = empty();
    let expiryTimer;
    let remembered = true;
    const decode = (raw) => {
        try {
            const data = JSON.parse(raw);
            if (data && typeof data.facebook === 'boolean' && typeof data.maps === 'boolean'
                && Number.isFinite(data.expires) && data.expires > Date.now()
                && data.expires <= Date.now() + duration) return data;
        } catch (_) { /* Preferencia ausente o inválida: no cargar. */ }
        return empty();
    };
    try { choice = decode(localStorage.getItem(key)); } catch (_) { remembered = false; }

    const render = () => {
        if (choice.expires <= Date.now()) {
            const expired = choice.expires > 0;
            choice = empty();
            if (expired) { try { localStorage.removeItem(key); } catch (_) { /* Sin almacenamiento. */ } }
        }
        document.querySelectorAll('[data-external-service]').forEach((box) => {
            const service = box.dataset.externalService;
            if (!services.includes(service)) return;
            let frame = box.querySelector('iframe');
            if (!choice[service]) {
                if (frame) {
                    document.dispatchEvent(new CustomEvent('external-content:removed', { detail: { frame } }));
                    frame.remove();
                }
            } else if (!frame) {
                const template = box.querySelector('template');
                frame = template?.content.querySelector('iframe')?.cloneNode(true);
                if (frame) {
                    let url;
                    try { url = new URL(frame.dataset.externalSrc); } catch (_) { return; }
                    const expected = service === 'facebook' ? 'www.facebook.com' : 'www.google.com';
                    const path = service === 'facebook' ? '/plugins/post.php' : '/maps/embed';
                    if (url.protocol !== 'https:' || url.hostname !== expected || url.port || url.username || url.password || url.pathname !== path) return;
                    box.append(frame);
                    // Medir con la distribución final antes de asignar el único src inicial.
                    box.querySelector('.external-content-placeholder').hidden = true;
                    if (service === 'facebook') {
                        url.searchParams.set('width', String(Math.min(500, Math.max(180, Math.floor(frame.getBoundingClientRect().width)))));
                    }
                    frame.src = url.href;
                    frame.removeAttribute('data-external-src');
                    document.dispatchEvent(new CustomEvent('external-content:loaded', { detail: { frame } }));
                }
            }
            box.querySelector('.external-content-placeholder').hidden = Boolean(choice[service] && box.querySelector('iframe'));
        });
        document.querySelectorAll('[data-external-state]').forEach((node) => {
            node.textContent = `${labels[node.dataset.externalState]}: ${choice[node.dataset.externalState] ? 'permitido' : 'bloqueado'}.`;
        });
        clearTimeout(expiryTimer);
        if (choice.expires > Date.now()) expiryTimer = setTimeout(render, Math.min(choice.expires - Date.now() + 1, 2147483647));
    };
    const save = (service, allowed) => {
        if (!services.includes(service)) return;
        if (choice.expires <= Date.now()) choice = empty();
        choice = { ...choice, [service]: allowed, expires: Date.now() + duration };
        try { localStorage.setItem(key, JSON.stringify(choice)); remembered = true; }
        catch (_) { remembered = false; }
        render();
        const notice = document.querySelector('[data-external-notice]');
        if (notice) notice.textContent = `${labels[service]} ${allowed ? 'permitido' : 'bloqueado'}. ${remembered ? 'Elección guardada durante 30 días.' : 'No se pudo guardar: la elección solo se conserva en esta página.'} Puedes cambiarla en el pie de página. Retirarla no elimina cookies del proveedor ni deshace conexiones anteriores.`;
    };
    document.querySelectorAll('[data-external-allow], [data-external-deny]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
            // El foco no debe quedar dentro de un reemplazo que acaba de ocultarse.
            const box = button.closest('[data-external-service]');
            if (box && button.dataset.externalAllow) {
                box.focus({ preventScroll: true });
            }
            save(button.dataset.externalAllow || button.dataset.externalDeny, Boolean(button.dataset.externalAllow));
        });
    });
    window.addEventListener('storage', (event) => {
        if (event.key === key || event.key === null) { choice = decode(event.key === null ? null : event.newValue); render(); }
    });
    window.addEventListener('pageshow', () => {
        try { choice = decode(localStorage.getItem(key)); } catch (_) { /* Mantener elección en memoria. */ }
        render();
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) render(); });
    render();
})();
