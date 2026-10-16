<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['accion'] ?? null) === 'eliminar'
) {
    if (($user['rol'] ?? null) !== 'Administrador') {
        http_response_code(403);
        exit('No tienes permisos para eliminar programas.');
    }

    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $programId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($programId === false || $programId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $cleanups = [];
    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT id FROM programas WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $programId]);
        if ($statement->fetch() === false) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            programas_redirigir_con_mensaje('No se encontró el programa solicitado.');
        }

        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_programas WHERE programa_id = :id ORDER BY archivo_id FOR UPDATE'
        );
        $statement->execute(['id' => $programId]);
        $fileIds = array_map(
            static fn (array $association): int => (int) $association['archivo_id'],
            $statement->fetchAll()
        );

        $statement = $pdo->prepare('DELETE FROM programas WHERE id = :id');
        $statement->execute(['id' => $programId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo eliminar el programa.');
        }

        foreach ($fileIds as $fileId) {
            $cleanups[] = admin_archivos_preparar_limpieza($pdo, $fileId);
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
                if (!admin_archivos_finalizar_limpieza($cleanup, true)) {
                    $restoreFailed = true;
                }
            } catch (Throwable) {
                $restoreFailed = true;
            }
        }

        $message = 'No se pudo eliminar el programa. La operación fue revertida.';
        if ($restoreFailed) {
            http_response_code(503);
            exit('La base de datos fue revertida, pero la recuperación de imágenes requiere revisión administrativa antes de reintentar.');
        }
        programas_redirigir_con_mensaje($message);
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
                if (!admin_archivos_finalizar_limpieza($cleanup)) {
                    $physicalCleanupIncomplete = true;
                }
            } catch (Throwable) {
                $physicalCleanupIncomplete = true;
            }
        }
    }

    $message = 'El programa fue eliminado.';
    if ($sharedFilesPreserved) {
        $message .= ' Las imágenes que siguen en uso por otro contenido se conservaron.';
    }
    if ($unverifiedFilesPreserved) {
        $message .= ' Se conservaron los archivos cuya ubicación no pudo verificarse.';
    }
    if ($physicalCleanupIncomplete) {
        $message .= ' No se pudo completar la limpieza física de una o más imágenes sin referencias.';
    }
    programas_redirigir_con_mensaje($message);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        ($_POST['accion'] ?? null) !== 'cambiar_visibilidad'
        || !admin_validar_csrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $programId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($programId === false || $programId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT visible FROM programas WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $programId]);
        $program = $statement->fetch();

        if (!is_array($program)) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            programas_redirigir_con_mensaje('No se encontró el programa solicitado.');
        }

        $visible = (int) $program['visible'] === 1 ? 0 : 1;
        $statement = $pdo->prepare('UPDATE programas SET visible = :visible WHERE id = :id');
        $statement->execute(['visible' => $visible, 'id' => $programId]);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        programas_redirigir_con_mensaje(
            $visible === 1 ? 'El programa ahora está visible.' : 'El programa dejó de estar visible.'
        );
    } catch (Throwable) {
        $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
        if (!$recovered) {
            http_response_code(503);
            exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
        }
        programas_redirigir_con_mensaje('No se pudo cambiar la visibilidad del programa.');
    }
}

try {
    $statement = $pdo->query(
        'SELECT id, titulo, resumen, visible, orden '
        . 'FROM programas ORDER BY orden ASC, updated_at DESC, id DESC'
    );
    $programs = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el listado de programas. Intenta nuevamente más tarde.');
}

$pageTitle = 'Programas';
$message = programas_obtener_mensaje();
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="programs-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="programs-title">Programas</h1>
        </div>
        <a class="admin-button admin-button-primary" href="crear.php">Crear programa</a>
    </div>

    <?php if ($message !== null): ?>
        <p class="admin-alert" role="status"><?= admin_escapar($message) ?></p>
    <?php endif; ?>

    <?php if ($programs === []): ?>
        <div class="empty-state">
            <h2>No hay programas registrados.</h2>
            <p>Los programas que registres aparecerán en este listado.</p>
            <a class="admin-button admin-button-primary" href="crear.php">Crear programa</a>
        </div>
    <?php else: ?>
        <div class="project-table-wrap">
            <table class="project-table">
                <thead>
                    <tr>
                        <th scope="col">Programa</th>
                        <th scope="col">Visibilidad</th>
                        <th scope="col">Orden</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($programs as $program): ?>
                        <?php $visible = (int) $program['visible'] === 1; ?>
                        <tr>
                            <td>
                                <span class="project-title"><?= admin_escapar((string) $program['titulo']) ?></span>
                                <?php if ((string) ($program['resumen'] ?? '') !== ''): ?>
                                    <span class="project-summary"><?= admin_escapar((string) $program['resumen']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="project-status<?= $visible ? ' project-status-visible' : '' ?>"><?= $visible ? 'Visible' : 'Oculto' ?></span></td>
                            <td><?= (int) $program['orden'] ?></td>
                            <td>
                                <div class="project-actions">
                                    <a class="admin-button" href="editar.php?id=<?= (int) $program['id'] ?>">Editar</a>
                                    <form method="post" action="index.php">
                                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                        <input type="hidden" name="accion" value="cambiar_visibilidad">
                                        <input type="hidden" name="id" value="<?= (int) $program['id'] ?>">
                                        <button class="admin-button" type="submit"><?= $visible ? 'Ocultar' : 'Hacer visible' ?></button>
                                    </form>
                                </div>
                                <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                    <div class="project-actions project-delete-actions">
                                        <form method="post" action="index.php" onsubmit="return window.confirm('¿Eliminar este programa? Esta acción no se puede deshacer.');">
                                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= (int) $program['id'] ?>">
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