(() => {
    'use strict';

    const frames = document.querySelectorAll('.facebook-public-post-embed');
    const resizeFrame = (frame) => {
        const width = Math.min(500, Math.max(180, Math.floor(frame.getBoundingClientRect().width)));
        const url = new URL(frame.src);
        if (url.searchParams.get('width') !== String(width)) {
            url.searchParams.set('width', String(width));
            frame.src = url.toString();
        }
    };

    // El ancho del plugin debe coincidir con el de la tarjeta, también al rotar el teléfono.
    frames.forEach(resizeFrame);
    frames.forEach((frame, index) => {
        const card = frame.closest('.facebook-public-post');
        const toggle = card.querySelector('.facebook-public-post-toggle');
        if (!toggle) return;
        frame.id = `facebook-public-post-frame-${index + 1}`;
        toggle.setAttribute('aria-controls', frame.id);
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const expanded = card.classList.toggle('is-expanded');
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.textContent = expanded ? 'Reducir vista' : 'Ampliar publicación';
        });
    });
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver((entries) => {
            entries.forEach(({ target }) => resizeFrame(target));
        });
        frames.forEach((frame) => observer.observe(frame));
    } else {
        window.addEventListener('resize', () => frames.forEach(resizeFrame));
    }
})();
