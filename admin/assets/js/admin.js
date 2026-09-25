(() => {
    const sidebar = document.querySelector('#admin-sidebar');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const closeButton = document.querySelector('[data-sidebar-close]');

    if (!sidebar || !toggle || !closeButton) {
        return;
    }

    const mobileViewport = window.matchMedia('(max-width: 900px)');

    const setSidebarOpen = (open) => {
        const isOpen = mobileViewport.matches && open;
        document.body.classList.toggle('sidebar-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        sidebar.setAttribute('aria-hidden', String(mobileViewport.matches && !isOpen));
        sidebar.inert = mobileViewport.matches && !isOpen;
    };

    toggle.addEventListener('click', () => {
        setSidebarOpen(!document.body.classList.contains('sidebar-open'));
    });
    closeButton.addEventListener('click', () => setSidebarOpen(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
            setSidebarOpen(false);
            toggle.focus();
        }
    });

    mobileViewport.addEventListener('change', () => setSidebarOpen(false));
    setSidebarOpen(false);
})();