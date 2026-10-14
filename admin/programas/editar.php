<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

$programId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($programId === false || $programId < 1) {
    http_response_code(404);
    exit('No se encontró el programa solicitado.');
}

try {
    $statement = $pdo->prepare(
        'SELECT id, titulo, slug, resumen, descripcion, orden FROM programas WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $programId]);
    $program = $statement->fetch();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el programa. Intenta nuevamente más tarde.');
}

if (!is_array($program)) {
    http_response_code(404);
    exit('No se encontró el programa solicitado.');
}

try {
    $statement = $pdo->prepare(
        'SELECT a.id, a.nombre_original, a.ruta, a.nombre_almacenado, a.mime_type, a.tamano_bytes, '
        . 'ap.es_principal, ap.orden '
        . 'FROM archivos_programas ap INNER JOIN archivos a ON a.id = ap.archivo_id '
        . 'WHERE ap.programa_id = :programa_id ORDER BY ap.orden, ap.archivo_id'
    );
    $statement->execute(['programa_id' => $programId]);
    $programImages = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudieron cargar las imágenes del programa. Intenta nuevamente más tarde.');
}

$values = [
    'titulo' => (string) $program['titulo'],
    'resumen' => (string) ($program['resumen'] ?? ''),
    'descripcion' => (string) ($program['descripcion'] ?? ''),
    'orden' => (string) $program['orden'],
];
$originalTitle = $values['titulo'];
$errors = [];
$imageMessage = admin_sesion_consumir('programas_imagen_mensaje');
if (!is_array($imageMessage) || !is_string($imageMessage['texto'] ?? null)) {
    $imageMessage = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = programas_validar_datos($_POST);

    if ($errors === []) {
        try {
            $recoveryAttempted = false;
            if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
            $statement = $pdo->prepare('SELECT * FROM programas WHERE id=:id FOR UPDATE');
            $statement->execute(['id' => $programId]);
            $program = $statement->fetch();
            if (!is_array($program)) throw new RuntimeException('El registro ya no existe.');
            $originalTitle = (string) $program['titulo'];
            $desired = $values;
            if (admin_edicion_sin_cambios($program, $desired)) {
                $recoveryAttempted = true;
                if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
                programas_redirigir_con_mensaje('No se detectaron cambios.');
            }
            $slug = $values['titulo'] === $originalTitle
                ? (string) $program['slug']
                : programas_generar_slug($pdo, $values['titulo'], (int) $program['id']);
            $statement = $pdo->prepare(
                'UPDATE programas SET titulo = :titulo, slug = :slug, resumen = :resumen, '
                . 'descripcion = :descripcion, orden = :orden WHERE id = :id'
            );
            $statement->execute([
                'titulo' => $values['titulo'],
                'slug' => $slug,
                'resumen' => programas_valor_bd($values['resumen']),
                'descripcion' => programas_valor_bd($values['descripcion']),
                'orden' => (int) $values['orden'],
                'id' => (int) $program['id'],
            ]);

            if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
            programas_redirigir_con_mensaje('El programa se actualizó correctamente.');
        } catch (Throwable) {
            $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
            if (!$recovered) http_response_code(503);
            $errors['form'] = $recovered ? 'No se pudo actualizar el programa. Revisa los datos e intenta nuevamente.'
                : 'No se pudo confirmar la operación ni su recuperación. Solicita revisión administrativa antes de reintentar.';
        }
    }
}

$pageTitle = 'Editar programa';
$submitLabel = 'Guardar cambios';
$formAction = 'editar.php?id=' . (int) $program['id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="program-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="program-form-title">Editar programa</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<section class="project-images-section" aria-labelledby="program-images-title">
    <div class="project-images-heading">
        <div>
            <p class="eyebrow">Gestión de imágenes</p>
            <h2 id="program-images-title">Imágenes del programa</h2>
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
        <input type="hidden" name="programa_id" value="<?= (int) $program['id'] ?>">
        <input type="hidden" name="accion" value="subir">
        <div class="project-upload-controls">
            <label class="project-field" for="imagen-programa">
                <span>Seleccionar imágenes</span>
                <input type="file" id="imagen-programa" name="imagenes[]" accept="image/jpeg,image/png,image/webp" multiple required>
            </label>
            <button class="admin-button admin-button-primary" type="submit">Subir imágenes</button>
        </div>
    </form>

    <?php if ($programImages === []): ?>
        <p class="project-images-empty">Este programa todavía no tiene imágenes asociadas.</p>
    <?php else: ?>
        <div class="project-image-grid">
            <?php foreach ($programImages as $image): ?>
                <?php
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
                        <form class="project-image-replace-form" id="form-reemplazar-programa-<?= (int) $image['id'] ?>" method="post" action="imagenes.php" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                            <input type="hidden" name="programa_id" value="<?= (int) $program['id'] ?>">
                            <input type="hidden" name="archivo_id" value="<?= (int) $image['id'] ?>">
                            <input type="hidden" name="accion" value="reemplazar">
                            <label for="reemplazar-imagen-programa-<?= (int) $image['id'] ?>">Seleccionar nueva imagen</label>
                            <input type="file" id="reemplazar-imagen-programa-<?= (int) $image['id'] ?>" name="imagen" accept="image/jpeg,image/png,image/webp" required>
                        </form>
                        <div class="project-image-button-row">
                            <button class="admin-button" type="submit" form="form-reemplazar-programa-<?= (int) $image['id'] ?>">Reemplazar imagen</button>
                            <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                <form method="post" action="imagenes.php" onsubmit="return window.confirm('¿Desea retirar esta imagen del programa?');">
                                    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                    <input type="hidden" name="programa_id" value="<?= (int) $program['id'] ?>">
                                    <input type="hidden" name="archivo_id" value="<?= (int) $image['id'] ?>">
                                    <input type="hidden" name="accion" value="eliminar">
                                    <button class="admin-button project-image-delete" type="submit">Eliminar</button>
                                </form>
                            <?php endif; ?>
                            <?php if (!$isPrincipal): ?>
                                <form method="post" action="imagenes.php">
                                    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                    <input type="hidden" name="programa_id" value="<?= (int) $program['id'] ?>">
                                    <input type="hidden" name="archivo_id" value="<?= (int) $image['id'] ?>">
                                    <input type="hidden" name="accion" value="principal">
                                    <button class="admin-button" type="submit">Establecer como principal</button>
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
