// Ejecutar en el encabezado, antes del desplazamiento inicial al fragmento.
(() => {
    const updateAnchor = () => document.documentElement.classList.toggle(
        'documents-anchor-navigation', window.location.hash === '#documentos-requisitos'
    );
    updateAnchor();
    window.addEventListener('hashchange', updateAnchor);
})();
