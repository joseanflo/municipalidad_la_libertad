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
        exit('No tienes permisos para eliminar noticias.');
    }

    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $newsId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($newsId === false || $newsId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $cleanups = [];
    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT id FROM noticias WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $newsId]);
        if ($statement->fetch() === false) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            noticias_redirigir_con_mensaje('No se encontró la noticia solicitada.');
        }

        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_noticias WHERE noticia_id = :id ORDER BY archivo_id FOR UPDATE'
        );
        $statement->execute(['id' => $newsId]);
        $fileIds = array_map(
            static fn (array $association): int => (int) $association['archivo_id'],
            $statement->fetchAll()
        );

        $statement = $pdo->prepare('DELETE FROM noticias WHERE id = :id');
        $statement->execute(['id' => $newsId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo eliminar la noticia.');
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

        $message = 'No se pudo eliminar la noticia. La operación fue revertida.';
        if ($restoreFailed) {
            http_response_code(503);
            exit('La base de datos fue revertida, pero la recuperación de imágenes requiere revisión administrativa antes de reintentar.');
        }
        noticias_redirigir_con_mensaje($message);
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

    $message = 'La noticia fue eliminada.';
    if ($sharedFilesPreserved) {
        $message .= ' Las imágenes que siguen en uso por otro contenido se conservaron.';
    }
    if ($unverifiedFilesPreserved) {
        $message .= ' Se conservaron los archivos cuya ubicación no pudo verificarse.';
    }
    if ($physicalCleanupIncomplete) {
        $message .= ' No se pudo completar la limpieza física de una o más imágenes sin referencias.';
    }
    noticias_redirigir_con_mensaje($message);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        ($_POST['accion'] ?? null) !== 'cambiar_visibilidad'
        || !admin_validar_csrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $newsId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($newsId === false || $newsId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT visible FROM noticias WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $newsId]);
        $news = $statement->fetch();

        if (!is_array($news)) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            noticias_redirigir_con_mensaje('No se encontró la noticia solicitada.');
        }

        $visible = (int) $news['visible'] === 1 ? 0 : 1;
        $statement = $pdo->prepare('UPDATE noticias SET visible = :visible WHERE id = :id');
        $statement->execute(['visible' => $visible, 'id' => $newsId]);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        noticias_redirigir_con_mensaje(
            $visible === 1 ? 'La noticia ahora está visible.' : 'La noticia quedó oculta.'
        );
    } catch (Throwable) {
        $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
        if (!$recovered) {
            http_response_code(503);
            exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
        }
        noticias_redirigir_con_mensaje('No se pudo cambiar la visibilidad de la noticia.');
    }
}

try {
    $statement = $pdo->query(
        'SELECT id, titulo, resumen, fecha_publicacion, visible, orden '
        . 'FROM noticias ORDER BY orden ASC, fecha_publicacion DESC, updated_at DESC, id DESC'
    );
    $newsItems = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el listado de noticias. Intenta nuevamente más tarde.');
}

$pageTitle = 'Noticias';
$message = noticias_obtener_mensaje();
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="news-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="news-title">Noticias</h1>
        </div>
        <a class="admin-button admin-button-primary" href="crear.php">Crear noticia</a>
    </div>

    <?php if ($message !== null): ?>
        <p class="admin-alert" role="status"><?= admin_escapar($message) ?></p>
    <?php endif; ?>

    <?php if ($newsItems === []): ?>
        <div class="empty-state">
            <h2>No hay noticias registradas.</h2>
            <p>Las noticias, comunicados y avisos propios del portal aparecerán en este listado.</p>
            <a class="admin-button admin-button-primary" href="crear.php">Crear noticia</a>
        </div>
    <?php else: ?>
        <div class="project-table-wrap">
            <table class="project-table">
                <thead>
                    <tr>
                        <th scope="col">Noticia</th>
                        <th scope="col">Fecha de publicación</th>
                        <th scope="col">Orden</th>
                        <th scope="col">Visibilidad</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($newsItems as $newsItem): ?>
                        <?php
                        $newsId = (int) $newsItem['id'];
                        $visible = (int) $newsItem['visible'] === 1;
                        $summary = trim((string) ($newsItem['resumen'] ?? ''));
                        $dateValue = (string) ($newsItem['fecha_publicacion'] ?? '');
                        $date = $dateValue !== ''
                            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dateValue)
                            : false;
                        $dateLabel = $date instanceof DateTimeImmutable ? $date->format('d/m/Y H:i') : '—';
                        ?>
                        <tr>
                            <td>
                                <span class="project-title"><?= admin_escapar((string) $newsItem['titulo']) ?></span>
                                <?php if ($summary !== ''): ?>
                                    <span class="project-summary"><?= admin_escapar($summary) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= admin_escapar($dateLabel) ?></td>
                            <td><?= (int) $newsItem['orden'] ?></td>
                            <td><span class="project-status<?= $visible ? ' project-status-visible' : '' ?>"><?= $visible ? 'Visible' : 'Oculto' ?></span></td>
                            <td>
                                <div class="project-actions">
                                    <a class="admin-button" href="editar.php?id=<?= $newsId ?>">Editar</a>
                                    <form method="post" action="index.php">
                                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                        <input type="hidden" name="accion" value="cambiar_visibilidad">
                                        <input type="hidden" name="id" value="<?= $newsId ?>">
                                        <button class="admin-button" type="submit"><?= $visible ? 'Ocultar' : 'Hacer visible' ?></button>
                                    </form>
                                </div>
                                <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                    <div class="project-actions project-delete-actions">
                                        <form method="post" action="index.php" onsubmit="return window.confirm('¿Eliminar esta noticia? Esta acción no se puede deshacer.');">
                                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $newsId ?>">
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