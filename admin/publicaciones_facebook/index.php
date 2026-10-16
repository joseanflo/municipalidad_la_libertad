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
        exit('No tienes permisos para eliminar publicaciones de Facebook.');
    }

    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $publicationId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($publicationId === false || $publicationId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare(
            'SELECT id FROM publicaciones_facebook WHERE id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $publicationId]);
        if ($statement->fetch() === false) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            publicaciones_facebook_redirigir_con_mensaje('No se encontró la publicación solicitada.');
        }

        $statement = $pdo->prepare('DELETE FROM publicaciones_facebook WHERE id = :id');
        $statement->execute(['id' => $publicationId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo eliminar la publicación.');
        }

        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        publicaciones_facebook_redirigir_con_mensaje('La publicación de Facebook fue eliminada del portal.');
    } catch (Throwable) {
        $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
        if (!$recovered) {
            http_response_code(503);
            exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
        }
        publicaciones_facebook_redirigir_con_mensaje(
            'No se pudo eliminar la publicación de Facebook. La operación fue revertida.'
        );
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        ($_POST['accion'] ?? null) !== 'cambiar_visibilidad'
        || !admin_validar_csrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $publicationId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($publicationId === false || $publicationId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare(
            'SELECT visible FROM publicaciones_facebook WHERE id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $publicationId]);
        $publication = $statement->fetch();

        if (!is_array($publication)) {
            $recoveryAttempted = true;
            if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
            publicaciones_facebook_redirigir_con_mensaje('No se encontró la publicación solicitada.');
        }

        $visible = (int) $publication['visible'] === 1 ? 0 : 1;
        $statement = $pdo->prepare(
            'UPDATE publicaciones_facebook SET visible = :visible WHERE id = :id'
        );
        $statement->execute(['visible' => $visible, 'id' => $publicationId]);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        publicaciones_facebook_redirigir_con_mensaje(
            $visible === 1 ? 'La publicación ahora está visible.' : 'La publicación quedó oculta.'
        );
    } catch (Throwable) {
        $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
        if (!$recovered) {
            http_response_code(503);
            exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
        }
        publicaciones_facebook_redirigir_con_mensaje('No se pudo cambiar la visibilidad de la publicación.');
    }
}

try {
    $statement = $pdo->query(
        'SELECT id, url_publicacion, titulo_descripcion, visible, orden '
        . 'FROM publicaciones_facebook ORDER BY orden ASC, updated_at DESC, id DESC'
    );
    $publications = $statement->fetchAll();

    $statement = $pdo->query(
        'SELECT publicacion_facebook_id, seccion FROM publicaciones_facebook_secciones '
        . 'ORDER BY publicacion_facebook_id, seccion'
    );
    $sectionRows = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el listado de publicaciones. Intenta nuevamente más tarde.');
}

$sectionsByPublication = [];
foreach ($sectionRows as $sectionRow) {
    $sectionsByPublication[(int) $sectionRow['publicacion_facebook_id']][] = (string) $sectionRow['seccion'];
}

$pageTitle = 'Publicaciones de Facebook';
$message = publicaciones_facebook_obtener_mensaje();
$sectionLabels = publicaciones_facebook_secciones_disponibles();
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="facebook-publications-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="facebook-publications-title">Publicaciones de Facebook</h1>
        </div>
        <a class="admin-button admin-button-primary" href="crear.php">Registrar publicación</a>
    </div>

    <?php if ($message !== null): ?>
        <p class="admin-alert" role="status"><?= admin_escapar($message) ?></p>
    <?php endif; ?>

    <?php if ($publications === []): ?>
        <div class="empty-state">
            <h2>No hay publicaciones registradas.</h2>
            <p>Registra una URL oficial y asígnala a una o varias ubicaciones del portal.</p>
            <a class="admin-button admin-button-primary" href="crear.php">Registrar publicación</a>
        </div>
    <?php else: ?>
        <div class="project-table-wrap">
            <table class="project-table">
                <thead>
                    <tr>
                        <th scope="col">Publicación</th>
                        <th scope="col">Ubicaciones</th>
                        <th scope="col">Orden</th>
                        <th scope="col">Visibilidad</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($publications as $publication): ?>
                        <?php
                        $publicationId = (int) $publication['id'];
                        $url = (string) $publication['url_publicacion'];
                        $urlIsValid = publicaciones_facebook_es_url_publicacion_valida($url);
                        $shortUrl = preg_match('/\A.{0,72}/us', $url, $urlMatch) === 1
                            ? $urlMatch[0]
                            : substr($url, 0, 72);
                        if (strlen($shortUrl) < strlen($url)) {
                            $shortUrl .= '...';
                        }
                        $title = trim((string) ($publication['titulo_descripcion'] ?? ''));
                        if ($title === '') {
                            $title = 'Publicación de Facebook';
                        }
                        $visible = (int) $publication['visible'] === 1;
                        $assignedSections = $sectionsByPublication[$publicationId] ?? [];
                        ?>
                        <tr>
                            <td>
                                <span class="project-title"><?= admin_escapar($title) ?></span>
                                <?php if ($urlIsValid): ?>
                                    <a class="project-summary" href="<?= admin_escapar($url) ?>" target="_blank" rel="noopener noreferrer" title="<?= admin_escapar($url) ?>"><?= admin_escapar($shortUrl) ?></a>
                                <?php else: ?>
                                    <span class="project-summary" title="URL no válida para abrir externamente"><?= admin_escapar($shortUrl) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($assignedSections === []): ?>
                                    <span>Sin ubicación</span>
                                <?php else: ?>
                                    <?php foreach ($assignedSections as $section): ?>
                                        <span class="project-status"><?= admin_escapar($sectionLabels[$section] ?? 'No reconocida: ' . $section) ?></span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $publication['orden'] ?></td>
                            <td><span class="project-status<?= $visible ? ' project-status-visible' : '' ?>"><?= $visible ? 'Visible' : 'Oculto' ?></span></td>
                            <td>
                                <div class="project-actions">
                                    <a class="admin-button" href="editar.php?id=<?= $publicationId ?>">Editar</a>
                                    <form method="post" action="index.php">
                                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                        <input type="hidden" name="accion" value="cambiar_visibilidad">
                                        <input type="hidden" name="id" value="<?= $publicationId ?>">
                                        <button class="admin-button" type="submit"><?= $visible ? 'Ocultar' : 'Hacer visible' ?></button>
                                    </form>
                                </div>
                                <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                    <div class="project-actions project-delete-actions">
                                        <form method="post" action="index.php" onsubmit="return window.confirm('¿Eliminar esta publicación del portal? Esta acción no se puede deshacer.');">
                                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $publicationId ?>">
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