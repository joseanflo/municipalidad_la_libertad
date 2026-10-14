<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

$newsId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($newsId === false || $newsId < 1) {
    http_response_code(404);
    exit('No se encontró la noticia solicitada.');
}

try {
    $statement = $pdo->prepare(
        'SELECT id, titulo, slug, resumen, contenido, fecha_publicacion, orden '
        . 'FROM noticias WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $newsId]);
    $news = $statement->fetch();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar la noticia. Intenta nuevamente más tarde.');
}

if (!is_array($news)) {
    http_response_code(404);
    exit('No se encontró la noticia solicitada.');
}

try {
    $statement = $pdo->prepare(
        'SELECT a.id, a.nombre_original, a.ruta, a.nombre_almacenado, a.mime_type, a.tamano_bytes, '
        . 'an.es_principal, an.orden '
        . 'FROM archivos_noticias an INNER JOIN archivos a ON a.id = an.archivo_id '
        . 'WHERE an.noticia_id = :noticia_id ORDER BY an.orden, an.archivo_id'
    );
    $statement->execute(['noticia_id' => $newsId]);
    $newsImages = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudieron cargar las imágenes de la noticia. Intenta nuevamente más tarde.');
}

$values = [
    'titulo' => (string) $news['titulo'],
    'resumen' => (string) ($news['resumen'] ?? ''),
    'contenido' => (string) $news['contenido'],
    'fecha_publicacion' => noticias_fecha_publicacion_formulario($news['fecha_publicacion'] ?? null),
    'orden' => (string) $news['orden'],
];
$originalTitle = $values['titulo'];
$errors = [];
$imageMessage = admin_sesion_consumir('noticias_imagen_mensaje');
if (!is_array($imageMessage) || !is_string($imageMessage['texto'] ?? null)) {
    $imageMessage = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = noticias_validar_datos($_POST);

    if ($errors === []) {
        try {
            $recoveryAttempted = false;
            if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
            $statement = $pdo->prepare('SELECT * FROM noticias WHERE id=:id FOR UPDATE');
            $statement->execute(['id' => $newsId]);
            $news = $statement->fetch();
            if (!is_array($news)) throw new RuntimeException('El registro ya no existe.');
            $originalTitle = (string) $news['titulo'];
            $desired = $values;
            $newsDate = $values['fecha_publicacion'] === noticias_fecha_publicacion_formulario($news['fecha_publicacion'] ?? null)
                ? $news['fecha_publicacion'] : noticias_fecha_publicacion_bd($values['fecha_publicacion']);
            $desired['fecha_publicacion'] = $newsDate;
            if (admin_edicion_sin_cambios($news, $desired)) {
                $recoveryAttempted = true;
                if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
                noticias_redirigir_con_mensaje('No se detectaron cambios.');
            }
            $saved = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $slug = $values['titulo'] === $originalTitle
                    ? (string) $news['slug']
                    : noticias_generar_slug($pdo, $values['titulo'], (int) $news['id']);
                try {
                    $statement = $pdo->prepare(
                        'UPDATE noticias SET titulo = :titulo, slug = :slug, resumen = :resumen, '
                        . 'contenido = :contenido, fecha_publicacion = :fecha_publicacion, orden = :orden '
                        . 'WHERE id = :id'
                    );
                    $statement->execute([
                        'titulo' => $values['titulo'],
                        'slug' => $slug,
                        'resumen' => noticias_valor_bd($values['resumen']),
                        'contenido' => $values['contenido'],
                        'fecha_publicacion' => $newsDate,
                        'orden' => (int) $values['orden'],
                        'id' => (int) $news['id'],
                    ]);
                    $saved = true;
                    break;
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000' || $attempt === 4) {
                        throw $exception;
                    }
                }
            }

            if (!$saved) {
                throw new RuntimeException('No se pudo reservar un slug único.');
            }

            if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
            noticias_redirigir_con_mensaje('La noticia se actualizó correctamente.');
        } catch (Throwable) {
            $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
            if (!$recovered) http_response_code(503);
            $errors['form'] = $recovered ? 'No se pudo actualizar la noticia. Revisa los datos e intenta nuevamente.'
                : 'No se pudo confirmar la operación ni su recuperación. Solicita revisión administrativa antes de reintentar.';
        }
    }
}

$pageTitle = 'Editar noticia';
$submitLabel = 'Guardar cambios';
$formAction = 'editar.php?id=' . (int) $news['id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="news-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="news-form-title">Editar noticia</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<section class="project-images-section" aria-labelledby="news-images-title">
    <div class="project-images-heading">
        <div>
            <p class="eyebrow">Gestión de imágenes</p>
            <h2 id="news-images-title">Imágenes de la noticia</h2>
        </div>
        <span class="project-form-note">JPG, PNG o WEBP · Máximo 5 MB por imagen</span>
    </div>

    <?php if ($imageMessage !== null): ?>
        <p class="admin-alert<?= !empty($imageMessage['error']) ? ' admin-alert-error' : '' ?>" role="status">
            <?= admin_escapar($imageMessage['texto']) ?>
        </p>
    <?php endif; ?>

    <form class="project-upload-form" method="post" action="imagenes.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
        <input type="hidden" name="noticia_id" value="<?= (int) $news['id'] ?>">
        <input type="hidden" name="accion" value="subir">
        <div class="project-upload-controls">
            <label class="project-field" for="imagenes-noticia">
                <span>Seleccionar imágenes</span>
                <input type="file" id="imagenes-noticia" name="imagenes[]" accept="image/jpeg,image/png,image/webp" multiple>
            </label>
            <button class="admin-button admin-button-primary" type="submit">Subir imágenes</button>
        </div>
    </form>

    <?php if ($newsImages === []): ?>
        <p class="project-images-empty">Esta noticia todavía no tiene imágenes asociadas.</p>
    <?php else: ?>
        <div class="project-image-grid">
            <?php foreach ($newsImages as $image): ?>
                <?php
                $imageId = (int) $image['id'];
                $previewUrl = admin_archivos_imagen_url_segura($image, '../../');
                $isPrincipal = (int) $image['es_principal'] === 1;
                ?>
                <article class="project-image-item">
                    <div class="project-image-preview">
                        <?php if ($previewUrl !== null): ?>
                            <img src="<?= admin_escapar($previewUrl) ?>" alt="<?= admin_escapar((string) $image['nombre_original']) ?>" loading="lazy">
                        <?php else: ?>
                            <span>Vista previa no disponible</span>
                        <?php endif; ?>
                    </div>
                    <div class="project-image-copy">
                        <span class="project-image-name" title="<?= admin_escapar((string) $image['nombre_original']) ?>"><?= admin_escapar((string) $image['nombre_original']) ?></span>
                        <span class="project-image-meta"><?= admin_escapar(strtoupper(str_replace('image/', '', (string) $image['mime_type']))) ?> · <?= number_format((int) $image['tamano_bytes'] / 1024, 0) ?> KB</span>
                        <?php if ($isPrincipal): ?>
                            <span class="project-status project-status-visible">Principal</span>
                        <?php endif; ?>
                    </div>
                    <div class="project-image-actions">
                        <div class="project-image-button-row">
                            <form class="project-image-replace-form" id="form-reemplazar-noticia-<?= $imageId ?>" method="post" action="imagenes.php" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                <input type="hidden" name="noticia_id" value="<?= (int) $news['id'] ?>">
                                <input type="hidden" name="archivo_id" value="<?= $imageId ?>">
                                <input type="hidden" name="accion" value="reemplazar">
                                <label for="reemplazar-imagen-noticia-<?= $imageId ?>">Seleccionar nueva imagen</label>
                                <input type="file" id="reemplazar-imagen-noticia-<?= $imageId ?>" name="imagen" accept="image/jpeg,image/png,image/webp" required>
                            </form>
                            <button class="admin-button" type="submit" form="form-reemplazar-noticia-<?= $imageId ?>">Reemplazar imagen</button>
                            <?php if (!$isPrincipal): ?>
                                <form method="post" action="imagenes.php">
                                    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                    <input type="hidden" name="noticia_id" value="<?= (int) $news['id'] ?>">
                                    <input type="hidden" name="archivo_id" value="<?= $imageId ?>">
                                    <input type="hidden" name="accion" value="principal">
                                    <button class="admin-button" type="submit">Establecer como principal</button>
                                </form>
                            <?php endif; ?>
                            <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                <form method="post" action="imagenes.php" onsubmit="return window.confirm('¿Retirar esta imagen de la noticia?');">
                                    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                    <input type="hidden" name="noticia_id" value="<?= (int) $news['id'] ?>">
                                    <input type="hidden" name="archivo_id" value="<?= $imageId ?>">
                                    <input type="hidden" name="accion" value="eliminar">
                                    <button class="admin-button project-image-delete" type="submit">Eliminar</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
