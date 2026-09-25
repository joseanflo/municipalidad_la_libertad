<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

try {
    $user = admin_exigir_usuario(obtener_conexion());
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

$pageTitle = 'Panel administrativo';
$activePage = 'inicio';
require __DIR__ . '/includes/header.php';
?>
<section class="welcome-panel" aria-labelledby="welcome-title">
    <p class="eyebrow">Alcaldía Municipal · La Libertad, Comayagua</p>
    <h1 id="welcome-title">Panel administrativo</h1>
    <p class="welcome-copy">Desde aquí podrás administrar y mantener actualizado el contenido del portal municipal.</p>
</section>

<section class="module-section" aria-labelledby="module-heading">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h2 id="module-heading">Áreas administrativas</h2>
        </div>
        <span class="section-note">Módulos en preparación</span>
    </div>

    <div class="module-grid">
        <article class="module-card">
            <span class="module-index" aria-hidden="true">01</span>
            <h3>Proyectos</h3>
            <p>Espacio previsto para organizar los proyectos municipales.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">02</span>
            <h3>Programas</h3>
            <p>Gestión futura de los programas y servicios institucionales.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">03</span>
            <h3>Noticias</h3>
            <p>Preparación de noticias y avisos para el portal municipal.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">04</span>
            <h3>Documentos</h3>
            <p>Organización futura de documentos y recursos públicos.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">05</span>
            <h3>Publicaciones de Facebook</h3>
            <p>Espacio previsto para publicaciones oficiales y su distribución por secciones.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">06</span>
            <h3>Mensajes de contacto</h3>
            <p>Área futura para consultar los mensajes recibidos por la Alcaldía.</p>
            <span class="module-status">Próximamente</span>
        </article>
        <article class="module-card">
            <span class="module-index" aria-hidden="true">07</span>
            <h3>Usuarios</h3>
            <p>Administración futura de cuentas y permisos del panel.</p>
            <span class="module-status">Próximamente</span>
        </article>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>