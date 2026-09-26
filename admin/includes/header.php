<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173d32">
    <title><?= admin_escapar((string) ($pageTitle ?? 'Administración')) ?> | Municipalidad de La Libertad</title>
    <link rel="stylesheet" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/css/admin.css">
</head>
<body class="admin-page">
    <div class="admin-shell">
        <button class="sidebar-scrim" type="button" data-sidebar-close aria-label="Cerrar menú"></button>
        <?php require __DIR__ . '/sidebar.php'; ?>
        <div class="admin-main">
            <header class="topbar">
                <div class="topbar-leading">
                    <button class="sidebar-toggle" type="button" data-sidebar-toggle aria-controls="admin-sidebar" aria-expanded="false">
                        <span class="menu-glyph" aria-hidden="true"><span></span><span></span><span></span></span>
                        <span>Menú</span>
                    </button>
                    <div class="topbar-context">
                        <span class="topbar-kicker">Portal municipal</span>
                        <span class="topbar-current"><?= admin_escapar((string) ($pageTitle ?? 'Administración')) ?></span>
                    </div>
                </div>
                <div class="account-area">
                    <div class="account-copy">
                        <span class="account-name"><?= admin_escapar((string) $user['nombre']) ?></span>
                        <span class="account-role"><?= admin_escapar((string) $user['rol']) ?></span>
                    </div>
                    <form method="post" action="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>logout.php" class="logout-form">
                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                        <button class="logout-button" type="submit">Cerrar sesión</button>
                    </form>
                </div>
            </header>
            <main class="page-content">