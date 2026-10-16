(() => {
    'use strict';
    const root = document.querySelector('[data-message-notifications-url]');
    if (!root || typeof fetch !== 'function' || typeof AbortController !== 'function') return;
    const endpoint = new URL(root.dataset.messageNotificationsUrl, window.location.href);
    if (endpoint.origin !== window.location.origin) return;
    const interval = 60000;
    let timer = null;
    let controller = null;
    let inFlight = false;
    let stopped = false;
    let paused = false;
    let lastAttempt = Date.now(); // El HTML ya contiene el conteo de esta carga.

    const render = (count) => {
        const available = count !== null;
        const hasNew = available && count > 0;
        const label = available ? `Mensajes de contacto. Mensajes nuevos: ${count}. Ver mensajes nuevos.` : 'Mensajes de contacto. Conteo no disponible. Ver mensajes nuevos.';
        for (const badge of document.querySelectorAll('[data-message-new-count]')) {
            badge.textContent = available ? String(count) : '';
            badge.hidden = !hasNew;
        }
        for (const link of document.querySelectorAll('[data-message-notification-link]')) {
            const linkLabel = link.getAttribute('href')?.includes('estado=nuevo') ? label : label.replace('Ver mensajes nuevos.', 'Ver todos los mensajes.');
            link.setAttribute('aria-label', linkLabel);
            link.setAttribute('title', linkLabel);
            link.dataset.hasNew = hasNew ? '1' : '0';
        }
        const text = !available ? 'El conteo de mensajes nuevos no está disponible temporalmente.'
            : count === 0 ? 'No hay mensajes nuevos.'
                : count === 1 ? 'Hay 1 mensaje nuevo pendiente de revisión.' : `Hay ${count} mensajes nuevos pendientes de revisión.`;
        for (const summary of document.querySelectorAll('[data-message-new-summary]')) summary.textContent = text;
    };
    const clearTimer = () => { if (timer !== null) window.clearTimeout(timer); timer = null; };
    const schedule = () => {
        clearTimer();
        if (stopped || paused || document.hidden || inFlight) return;
        timer = window.setTimeout(refresh, Math.max(0, interval - (Date.now() - lastAttempt)));
    };
    const refresh = async () => {
        clearTimer();
        if (stopped || paused || document.hidden || inFlight) return;
        inFlight = true;
        lastAttempt = Date.now();
        controller = new AbortController();
        const timeout = window.setTimeout(() => controller?.abort(), 10000);
        try {
            const response = await fetch(endpoint.href, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'manual',
                headers: { Accept: 'application/json' }, signal: controller.signal,
            });
            if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) {
                stopped = true;
                render(null);
                return;
            }
            if (!response.ok) throw new Error('Conteo no disponible');
            const data = await response.json();
            if (!Number.isSafeInteger(data.nuevos) || data.nuevos < 0) throw new Error('Conteo no válido');
            render(data.nuevos);
        } catch {
            // Un error o aborto no equivale a cero mensajes. Conservar los enlaces funcionales.
            render(null);
        } finally {
            window.clearTimeout(timeout);
            controller = null;
            inFlight = false;
            schedule();
        }
    };
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { clearTimer(); controller?.abort(); }
        else schedule();
    });
    window.addEventListener('pagehide', () => { paused = true; clearTimer(); controller?.abort(); });
    window.addEventListener('pageshow', () => { paused = false; schedule(); });
    schedule();
})();
