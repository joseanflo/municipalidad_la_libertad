(() => {
    'use strict';
    const frames = new Set();
    const controls = new WeakSet();
    let nextId = 0;
    const resizeFrame = (frame) => {
        if (!frames.has(frame) || !frame.isConnected || !frame.src) return;
        const width = Math.min(500, Math.max(180, Math.floor(frame.getBoundingClientRect().width)));
        const url = new URL(frame.src);
        if (url.searchParams.get('width') !== String(width)) {
            url.searchParams.set('width', String(width));
            frame.src = url.toString();
        }
    };
    const observer = 'ResizeObserver' in window
        ? new ResizeObserver((entries) => entries.forEach(({ target }) => resizeFrame(target))) : null;
    const init = (frame) => {
        if (!frame.matches('.facebook-public-post-embed') || frames.has(frame)) return;
        frames.add(frame);
        const card = frame.closest('.facebook-public-post');
        const toggle = card?.querySelector('.facebook-public-post-toggle');
        if (toggle) {
            frame.id = `facebook-public-post-frame-${++nextId}`;
            toggle.setAttribute('aria-controls', frame.id);
            toggle.hidden = false;
            if (!controls.has(toggle)) {
                controls.add(toggle);
                toggle.addEventListener('click', () => {
                    const expanded = card.classList.toggle('is-expanded');
                    toggle.setAttribute('aria-expanded', String(expanded));
                    toggle.textContent = expanded ? 'Reducir vista' : 'Ampliar publicación';
                });
            }
        }
        observer?.observe(frame);
    };
    document.addEventListener('external-content:loaded', ({ detail }) => init(detail.frame));
    document.addEventListener('external-content:removed', ({ detail }) => {
        const frame = detail.frame;
        frames.delete(frame);
        observer?.unobserve(frame);
        const card = frame.closest('.facebook-public-post');
        const toggle = card?.querySelector('.facebook-public-post-toggle');
        if (toggle) {
            toggle.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            toggle.removeAttribute('aria-controls');
            toggle.textContent = 'Ampliar publicación';
            card.classList.remove('is-expanded');
        }
    });
    document.querySelectorAll('.facebook-public-post-embed[src]').forEach(init);
    if (!observer) window.addEventListener('resize', () => frames.forEach(resizeFrame));
})();
