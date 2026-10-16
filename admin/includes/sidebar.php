<aside class="sidebar" id="admin-sidebar" aria-label="Navegación administrativa">
    <a class="institution-brand" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>index.php" aria-label="Inicio del panel administrativo">
        <span class="brand-logo-frame">
            <img class="brand-logo" src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>../assets/img/logo_municipalidad.jpeg" alt="Logotipo de la Municipalidad de La Libertad">
        </span>
        <span class="brand-copy">
            <span class="brand-overline">Alcaldía Municipal</span>
            <span class="brand-name">La Libertad</span>
            <span class="brand-location">Comayagua, Honduras</span>
        </span>
    </a>

    <div class="sidebar-divider"></div>
    <p class="nav-caption">Administración</p>
    <nav class="admin-nav" aria-label="Secciones del panel">
        <a class="nav-item<?= ($activePage ?? '') === 'inicio' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>index.php"<?= ($activePage ?? '') === 'inicio' ? ' aria-current="page"' : '' ?>>
            <span class="nav-index" aria-hidden="true">IN</span>
            <span class="nav-label">Inicio</span>
        </a>
        <a class="nav-item<?= ($activePage ?? '') === 'proyectos' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>proyectos/index.php"<?= ($activePage ?? '') === 'proyectos' ? ' aria-current="page"' : '' ?>>
            <span class="nav-index" aria-hidden="true">PR</span>
            <span class="nav-label">Proyectos</span>
        </a>
        <a class="nav-item<?= ($activePage ?? '') === 'programas' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>programas/index.php"<?= ($activePage ?? '') === 'programas' ? ' aria-current="page"' : '' ?>>
            <span class="nav-index" aria-hidden="true">PG</span>
            <span class="nav-label">Programas</span>
        </a>
        <a class="nav-item<?= ($activePage ?? '') === 'noticias' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>noticias/index.php"<?= ($activePage ?? '') === 'noticias' ? ' aria-current="page"' : '' ?>>
            <span class="nav-index" aria-hidden="true">NT</span>
            <span class="nav-label">Noticias</span>
        </a>
        <a class="nav-item<?= ($activePage ?? '') === 'tramites' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>tramites/index.php"<?= ($activePage ?? '') === 'tramites' ? ' aria-current="page"' : '' ?>><span class="nav-index" aria-hidden="true">TR</span><span class="nav-label">Trámites municipales</span></a>
        <a class="nav-item<?= ($activePage ?? '') === 'documentos' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>documentos/index.php"<?= ($activePage ?? '') === 'documentos' ? ' aria-current="page"' : '' ?>><span class="nav-index" aria-hidden="true">DC</span><span class="nav-label">Documentos</span></a>
        <a class="nav-item<?= ($activePage ?? '') === 'facebook' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>publicaciones_facebook/index.php"<?= ($activePage ?? '') === 'facebook' ? ' aria-current="page"' : '' ?>>
            <span class="nav-index" aria-hidden="true">FB</span>
            <span class="nav-label">Publicaciones de Facebook</span>
        </a>
        <a class="nav-item<?= ($activePage ?? '') === 'mensajes' ? ' is-active' : '' ?>" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>mensajes/index.php"<?= ($activePage ?? '') === 'mensajes' ? ' aria-current="page"' : '' ?><?= !empty($adminMessageNotificationsEnabled)?' data-message-notification-link aria-label="'.admin_escapar(str_replace('Ver mensajes nuevos.', 'Ver todos los mensajes.', $adminMessageLabel)).'"':'' ?>><span class="nav-index" aria-hidden="true">MC</span><span class="nav-label">Mensajes de contacto</span><?php if(!empty($adminMessageNotificationsEnabled)):?><span class="admin-message-badge" data-message-new-count aria-hidden="true"<?= ($adminMessageNewCount??0)>0?'':' hidden' ?>><?= $adminMessageNewCount??'' ?></span><?php endif;?></a>
        <?php if(($user['rol']??null)==='Administrador'): ?><a class="nav-item<?= ($activePage??'')==='usuarios'?' is-active':'' ?>" href="<?= admin_escapar((string)($adminBasePath??'')) ?>usuarios/index.php"<?= ($activePage??'')==='usuarios'?' aria-current="page"':'' ?>><span class="nav-index" aria-hidden="true">US</span><span class="nav-label">Usuarios</span></a><?php endif; ?>
    </nav>

    <div class="sidebar-bottom">
        <span class="sidebar-bottom-rule"></span>
        <span>Gestión institucional</span>
    </div>
</aside>
