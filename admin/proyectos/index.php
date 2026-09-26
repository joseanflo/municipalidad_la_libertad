<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        ($_POST['accion'] ?? null) !== 'cambiar_visibilidad'
        || !admin_validar_csrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $projectId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($projectId === false || $projectId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    try {
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT visible FROM proyectos WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $projectId]);
        $project = $statement->fetch();

        if (!is_array($project)) {
            $pdo->rollBack();
            proyectos_redirigir_con_mensaje('No se encontró el proyecto solicitado.');
        }

        $visible = (int) $project['visible'] === 1 ? 0 : 1;
        $statement = $pdo->prepare('UPDATE proyectos SET visible = :visible WHERE id = :id');
        $statement->execute(['visible' => $visible, 'id' => $projectId]);
        $pdo->commit();
        proyectos_redirigir_con_mensaje(
            $visible === 1 ? 'El proyecto ahora está visible.' : 'El proyecto dejó de estar visible.'
        );
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        proyectos_redirigir_con_mensaje('No se pudo cambiar la visibilidad del proyecto.');
    }
}

try {
    $statement = $pdo->query(
        'SELECT id, titulo, resumen, estado, ubicacion, fecha_inicio, fecha_finalizacion, visible, orden '
        . 'FROM proyectos ORDER BY orden ASC, updated_at DESC, id DESC'
    );
    $projects = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el listado de proyectos. Intenta nuevamente más tarde.');
}

$pageTitle = 'Proyectos';
$message = proyectos_obtener_mensaje();
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="projects-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="projects-title">Proyectos</h1>
        </div>
        <a class="admin-button admin-button-primary" href="crear.php">Crear proyecto</a>
    </div>

    <?php if ($message !== null): ?>
        <p class="admin-alert" role="status"><?= admin_escapar($message) ?></p>
    <?php endif; ?>

    <?php if ($projects === []): ?>
        <div class="empty-state">
            <h2>No hay proyectos registrados.</h2>
            <p>Los proyectos que registres aparecerán en este listado.</p>
            <a class="admin-button admin-button-primary" href="crear.php">Crear proyecto</a>
        </div>
    <?php else: ?>
        <div class="project-table-wrap">
            <table class="project-table">
                <thead>
                    <tr>
                        <th scope="col">Proyecto</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Visibilidad</th>
                        <th scope="col">Ubicación</th>
                        <th scope="col">Fechas</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                        <?php
                        $visible = (int) $project['visible'] === 1;
                        $period = trim(
                            (string) ($project['fecha_inicio'] ?? '')
                            . (($project['fecha_inicio'] && $project['fecha_finalizacion']) ? ' – ' : '')
                            . (string) ($project['fecha_finalizacion'] ?? '')
                        );
                        ?>
                        <tr>
                            <td>
                                <span class="project-title"><?= admin_escapar((string) $project['titulo']) ?></span>
                                <?php if ((string) ($project['resumen'] ?? '') !== ''): ?>
                                    <span class="project-summary"><?= admin_escapar((string) $project['resumen']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="project-status"><?= admin_escapar((string) $project['estado']) ?></span></td>
                            <td><span class="project-status<?= $visible ? ' project-status-visible' : '' ?>"><?= $visible ? 'Visible' : 'Oculto' ?></span></td>
                            <td><?= admin_escapar((string) ($project['ubicacion'] ?? '—')) ?></td>
                            <td><?= admin_escapar($period !== '' ? $period : '—') ?></td>
                            <td>
                                <div class="project-actions">
                                    <a class="admin-button" href="editar.php?id=<?= (int) $project['id'] ?>">Editar</a>
                                    <form method="post" action="index.php">
                                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                        <input type="hidden" name="accion" value="cambiar_visibilidad">
                                        <input type="hidden" name="id" value="<?= (int) $project['id'] ?>">
                                        <button class="admin-button" type="submit"><?= $visible ? 'Ocultar' : 'Hacer visible' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>