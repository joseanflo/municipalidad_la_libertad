<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

require_once __DIR__ . '/includes/dashboard.php';
$modules = admin_dashboard_modulos($user);
$statistics = admin_dashboard_estadisticas($pdo, $user);
if (isset($statistics['contacto']['Nuevos'])) $adminMessageKnownCount = $statistics['contacto']['Nuevos'];

$pageTitle = 'Panel administrativo';
$activePage = 'inicio';
require __DIR__ . '/includes/header.php';
?>
<section class="welcome-panel" aria-labelledby="welcome-title">
    <p class="eyebrow">Alcaldía Municipal · La Libertad, Comayagua</p>
    <h1 id="welcome-title">Panel administrativo</h1>
    <p class="welcome-copy">Gestione desde aquí el contenido del Portal Municipal.</p>
    <?php if($adminMessageNotificationsEnabled): ?><div class="admin-message-summary"><p data-message-new-summary><?= admin_escapar(admin_notificaciones_resumen($adminMessageNewCount)) ?></p><a class="admin-button" href="<?= admin_escapar($adminMessageNewUrl) ?>">Ver mensajes nuevos</a></div><?php endif; ?>
</section>

<?php require __DIR__ . '/includes/dashboard_summary.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
