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

$statistics = [];
$statisticsUnavailable = false;
try {
    $statement = $pdo->query(
        "SELECT 'proyectos' AS modulo, COUNT(*) AS total, "
        . 'COALESCE(SUM(visible = 1), 0) AS visibles, '
        . 'COALESCE(SUM(visible = 0), 0) AS ocultos FROM proyectos '
        . 'UNION ALL '
        . "SELECT 'programas' AS modulo, COUNT(*) AS total, "
        . 'COALESCE(SUM(visible = 1), 0) AS visibles, '
        . 'COALESCE(SUM(visible = 0), 0) AS ocultos FROM programas'
    );

    foreach ($statement->fetchAll() as $row) {
        $statistics[$row['modulo']] = [
            'total' => (int) $row['total'],
            'visibles' => (int) $row['visibles'],
            'ocultos' => (int) $row['ocultos'],
        ];
    }

    $statisticsUnavailable = !isset($statistics['proyectos'], $statistics['programas']);
} catch (Throwable) {
    $statisticsUnavailable = true;
}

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

<section class="dashboard-section" aria-labelledby="dashboard-title">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Estado del contenido</p>
            <h2 id="dashboard-title">Resumen general</h2>
        </div>
    </div>

    <?php if ($statisticsUnavailable): ?>
        <p class="admin-alert admin-alert-error" role="status">No fue posible cargar las estadísticas en este momento.</p>
    <?php else: ?>
        <div class="dashboard-groups">
            <?php foreach (['proyectos' => 'Proyectos', 'programas' => 'Programas'] as $module => $label): ?>
                <section class="dashboard-group dashboard-group-<?= admin_escapar($module) ?>" aria-labelledby="dashboard-<?= admin_escapar($module) ?>-title">
                    <h3 id="dashboard-<?= admin_escapar($module) ?>-title"><?= admin_escapar($label) ?></h3>
                    <dl class="dashboard-metrics">
                        <div class="dashboard-metric">
                            <dt>Total</dt>
                            <dd><?= $statistics[$module]['total'] ?></dd>
                        </div>
                        <div class="dashboard-metric dashboard-metric-visible">
                            <dt>Visibles</dt>
                            <dd><?= $statistics[$module]['visibles'] ?></dd>
                        </div>
                        <div class="dashboard-metric dashboard-metric-hidden">
                            <dt>Ocultos</dt>
                            <dd><?= $statistics[$module]['ocultos'] ?></dd>
                        </div>
                    </dl>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>