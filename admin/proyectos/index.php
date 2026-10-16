<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';

    if ($action === 'eliminar') {
        if (($user['rol'] ?? null) !== 'Administrador') {
            http_response_code(403);
            exit('No tienes permisos para eliminar proyectos.');
        }

        if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
            http_response_code(400);
            exit('Solicitud no válida.');
        }

        $projectId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($projectId === false || $projectId < 1) {
            http_response_code(400);
            exit('Solicitud no válida.');
        }

        $cleanups = [];
        $recoveryAttempted = false;
        try {
            if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
            $statement = $pdo->prepare('SELECT id FROM proyectos WHERE id = :id FOR UPDATE');
            $statement->execute(['id' => $projectId]);
            if ($statement->fetch() === false) {
                $recoveryAttempted = true;
                if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
                proyectos_redirigir_con_mensaje('No se encontró el proyecto solicitado.');
            }

            $statement = $pdo->prepare(
                'SELECT archivo_id FROM archivos_proyectos WHERE proyecto_id = :id ORDER BY archivo_id FOR UPDATE'
            );
            $statement->execute(['id' => $projectId]);
            $fileIds = array_map(
                static fn (array $association): int => (int) $association['archivo_id'],
                $statement->fetchAll()
            );

            $statement = $pdo->prepare('DELETE FROM proyectos WHERE id = :id');
            $statement->execute(['id' => $projectId]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo eliminar el proyecto.');
            }

            foreach ($fileIds as $fileId) {
                $cleanups[] = proyectos_archivo_preparar_limpieza($pdo, $fileId);
            }

            if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        } catch (Throwable) {
            $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
            if (!$recovered) {
                http_response_code(503);
                exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
            }

            $restoreFailed = false;
            foreach (array_reverse($cleanups) as $cleanup) {
                try {
                    if (!proyectos_archivo_finalizar_limpieza($cleanup, true)) {
                        $restoreFailed = true;
                    }
                } catch (Throwable) {
                    $restoreFailed = true;
                }
            }

            $message = 'No se pudo eliminar definitivamente el proyecto. La operación fue revertida.';
            if ($restoreFailed) {
                http_response_code(503);
                exit('La base de datos fue revertida, pero la recuperación de imágenes requiere revisión administrativa antes de reintentar.');
            }
            proyectos_redirigir_con_mensaje($message);
        }

        $sharedFilesPreserved = false;
        $unverifiedFilesPreserved = false;
        $physicalCleanupIncomplete = false;
        foreach ($cleanups as $cleanup) {
            if (($cleanup['estado'] ?? null) === 'en_uso') {
                $sharedFilesPreserved = true;
            } elseif (($cleanup['estado'] ?? null) === 'ubicacion_no_segura') {
                $unverifiedFilesPreserved = true;
            } elseif (($cleanup['estado'] ?? null) === 'eliminado') {
                try {
                    if (!proyectos_archivo_finalizar_limpieza($cleanup)) {
                        $physicalCleanupIncomplete = true;
                    }
                } catch (Throwable) {
                    $physicalCleanupIncomplete = true;
                }
            }
        }

        $message = 'El proyecto fue eliminado.';
        if ($sharedFilesPreserved) {
            $message .= ' Las imágenes que siguen en uso por otro contenido se conservaron.';
        }
        if ($unverifiedFilesPreserved) {
            $message .= ' Se conservaron los archivos cuya ubicación no pudo verificarse.';
        }
        if ($physicalCleanupIncomplete) {
            $message .= ' No se pudo completar la limpieza física de una o más imágenes sin referencias.';
        }
        proyectos_redirigir_con_mensaje($message);
    }

    if (
        $action !== 'cambiar_visibilidad'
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

    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT visible FROM proyectos WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $projectId]);
        $project = $statement->fetch();

        if (!is_array($project)) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            proyectos_redirigir_con_mensaje('No se encontró el proyecto solicitado.');
        }

        $visible = (int) $project['visible'] === 1 ? 0 : 1;
        $statement = $pdo->prepare('UPDATE proyectos SET visible = :visible WHERE id = :id');
        $statement->execute(['visible' => $visible, 'id' => $projectId]);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        proyectos_redirigir_con_mensaje(
            $visible === 1 ? 'El proyecto ahora está visible.' : 'El proyecto dejó de estar visible.'
        );
    } catch (Throwable) {
        $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
        if (!$recovered) {
            http_response_code(503);
            exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
        }
        proyectos_redirigir_con_mensaje('No se pudo cambiar la visibilidad del proyecto.');
    }
}

try {
    $statement = $pdo->query(
        'SELECT id, titulo, resumen, ubicacion, fecha_inicio, fecha_finalizacion, visible, orden '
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
                                <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                    <div class="project-actions project-delete-actions">
                                        <form method="post" action="index.php" onsubmit="return window.confirm('¿Eliminar este proyecto? Esta acción no se puede deshacer.');">
                                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int) $project['id'] ?>">
                                            <button class="admin-button project-image-delete" type="submit">Eliminar</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>