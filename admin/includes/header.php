<?php
require_once __DIR__.'/message_notifications.php';
$adminMessageNotificationsEnabled=admin_notificaciones_permitidas($user??[]);
$adminMessageNewCount=null;
if($adminMessageNotificationsEnabled && ($pdo??null) instanceof PDO){
    $adminMessageNewCount=isset($adminMessageKnownCount) && is_int($adminMessageKnownCount) && $adminMessageKnownCount>=0
        ? $adminMessageKnownCount : admin_notificaciones_nuevos($pdo,$user);
}
$adminMessageNewUrl=(string)($adminBasePath??'').'mensajes/index.php?estado=nuevo';
$adminMessageRefreshUrl=(string)($adminBasePath??'').'mensajes/notificaciones.php';
$adminMessageLabel=$adminMessageNewCount===null?'Mensajes de contacto. Conteo no disponible. Ver mensajes nuevos.':'Mensajes de contacto. Mensajes nuevos: '.$adminMessageNewCount.'. Ver mensajes nuevos.';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173d32">
    <title><?= admin_escapar((string) ($pageTitle ?? 'Administración')) ?> | Municipalidad de La Libertad</title>
    <link rel="stylesheet" href="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/css/admin.css">
</head>
<body class="admin-page"<?= $adminMessageNotificationsEnabled?' data-message-notifications-url="'.admin_escapar($adminMessageRefreshUrl).'"':'' ?>>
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
                    <?php if($adminMessageNotificationsEnabled): ?>
                    <a class="admin-message-bell" data-message-notification-link data-has-new="<?= ($adminMessageNewCount??0)>0?'1':'0' ?>" href="<?= admin_escapar($adminMessageNewUrl) ?>" aria-label="<?= admin_escapar($adminMessageLabel) ?>" title="<?= admin_escapar($adminMessageLabel) ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span class="admin-message-badge" data-message-new-count aria-hidden="true"<?= ($adminMessageNewCount??0)>0?'':' hidden' ?>><?= $adminMessageNewCount??'' ?></span>
                    </a>
                    <?php endif; ?>
                    <div class="account-copy">
                        <span class="account-name"><?= admin_escapar((string) $user['nombre']) ?></span>
                        <span class="account-role"><?= admin_escapar((string) $user['rol']) ?></span>
                    </div>
                    <form method="post" action="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>logout.php" class="logout-form" data-logout-confirm>
                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                        <button class="logout-button" type="submit">Cerrar sesión</button>
                    </form>
                </div>
            </header>
            <main class="page-content">
