<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

$projectId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($projectId === false || $projectId < 1) {
    http_response_code(404);
    exit('No se encontró el proyecto solicitado.');
}

try {
    $statement = $pdo->prepare('SELECT id, titulo, slug, resumen, descripcion, ubicacion, fecha_inicio, fecha_finalizacion, orden FROM proyectos WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $projectId]);
    $project = $statement->fetch();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el proyecto. Intenta nuevamente más tarde.');
}

if (!is_array($project)) {
    http_response_code(404);
    exit('No se encontró el proyecto solicitado.');
}

try {
    $statement = $pdo->prepare(
        'SELECT a.id, a.nombre_original, a.ruta, a.mime_type, a.tamano_bytes, ap.es_principal, ap.orden '
        . 'FROM archivos_proyectos ap INNER JOIN archivos a ON a.id = ap.archivo_id '
        . 'WHERE ap.proyecto_id = :proyecto_id ORDER BY ap.orden, ap.archivo_id'
    );
    $statement->execute(['proyecto_id' => $projectId]);
    $projectImages = $statement->fetchAll();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudieron cargar las imágenes del proyecto. Intenta nuevamente más tarde.');
}

$values = [
    'titulo' => (string) $project['titulo'],
    'resumen' => (string) ($project['resumen'] ?? ''),
    'descripcion' => (string) ($project['descripcion'] ?? ''),
    'ubicacion' => (string) ($project['ubicacion'] ?? ''),
    'fecha_inicio' => (string) ($project['fecha_inicio'] ?? ''),
    'fecha_finalizacion' => (string) ($project['fecha_finalizacion'] ?? ''),
    'orden' => (string) $project['orden'],
];
$originalTitle = $values['titulo'];
$errors = [];
$imageMessage = $_SESSION['proyectos_imagen_mensaje'] ?? null;
unset($_SESSION['proyectos_imagen_mensaje']);
if (!is_array($imageMessage) || !is_string($imageMessage['texto'] ?? null)) {
    $imageMessage = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = proyectos_validar_datos($_POST);

    if ($errors === []) {
        try {
            $slug = $values['titulo'] === $originalTitle
                ? (string) $project['slug']
                : proyectos_generar_slug($pdo, $values['titulo'], (int) $project['id']);
            $statement = $pdo->prepare(
                'UPDATE proyectos SET titulo = :titulo, slug = :slug, resumen = :resumen, '
                . 'descripcion = :descripcion, ubicacion = :ubicacion, fecha_inicio = :fecha_inicio, '
                . 'fecha_finalizacion = :fecha_finalizacion, orden = :orden WHERE id = :id'
            );
            $statement->execute([
                'titulo' => $values['titulo'],
                'slug' => $slug,
                'resumen' => proyectos_valor_bd($values['resumen']),
                'descripcion' => proyectos_valor_bd($values['descripcion']),
                'ubicacion' => proyectos_valor_bd($values['ubicacion']),
                'fecha_inicio' => proyectos_valor_bd($values['fecha_inicio']),
                'fecha_finalizacion' => proyectos_valor_bd($values['fecha_finalizacion']),
                'orden' => (int) $values['orden'],
                'id' => (int) $project['id'],
            ]);

            proyectos_redirigir_con_mensaje('El proyecto se actualizó correctamente.');
        } catch (Throwable) {
            $errors['form'] = 'No se pudo actualizar el proyecto. Revisa los datos e intenta nuevamente.';
        }
    }
}

$pageTitle = 'Editar proyecto';
$submitLabel = 'Guardar cambios';
$formAction = 'editar.php?id=' . (int) $project['id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="project-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="project-form-title">Editar proyecto</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<section class="project-images-section" aria-labelledby="project-images-title">
    <div class="project-images-heading">
        <div>
            <p class="eyebrow">Gestión de imágenes</p>
            <h2 id="project-images-title">Imágenes del proyecto</h2>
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
        <input type="hidden" name="proyecto_id" value="<?= (int) $project['id'] ?>">
        <input type="hidden" name="accion" value="subir">
        <div class="project-upload-controls">
            <label class="project-field" for="imagen-proyecto">
                <span>Seleccionar imagen</span>
                <input type="file" id="imagen-proyecto" name="imagen" accept="image/jpeg,image/png,image/webp" required>
            </label>
            <button class="admin-button admin-button-primary" type="submit">Subir imagen</button>
        </div>
    </form>

    <?php if ($projectImages === []): ?>
        <p class="project-images-empty">Este proyecto todavía no tiene imágenes asociadas.</p>
    <?php else: ?>
        <div class="project-image-grid">
            <?php foreach ($projectImages as $image): ?>
                <?php
                $storedName = proyectos_nombre_imagen_administrada((string) $image['ruta']);
                $storedFile = $storedName === null
                    ? null
                    : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'proyectos' . DIRECTORY_SEPARATOR . $storedName;
                $previewUrl = $storedFile !== null && is_file($storedFile) && !is_link($storedFile)
                    ? '../../uploads/proyectos/' . rawurlencode($storedName)
                    : null;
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
                        <form class="project-image-replace-form" id="form-reemplazar-imagen-<?= (int) $image['id'] ?>" method="post" action="imagenes.php" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                            <input type="hidden" name="proyecto_id" value="<?= (int) $project['id'] ?>">
                            <input type="hidden" name="archivo_id" value="<?= (int) $image['id'] ?>">
                            <input type="hidden" name="accion" value="reemplazar">
                            <label for="reemplazar-imagen-<?= (int) $image['id'] ?>">Seleccionar nueva imagen</label>
                            <input type="file" id="reemplazar-imagen-<?= (int) $image['id'] ?>" name="imagen" accept="image/jpeg,image/png,image/webp" required>
                        </form>
                        <div class="project-image-button-row">
                            <button class="admin-button" type="submit" form="form-reemplazar-imagen-<?= (int) $image['id'] ?>">Reemplazar imagen</button>
                            <form method="post" action="imagenes.php" onsubmit="return window.confirm('¿Desea retirar esta imagen del proyecto?');">
                                <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                <input type="hidden" name="proyecto_id" value="<?= (int) $project['id'] ?>">
                                <input type="hidden" name="archivo_id" value="<?= (int) $image['id'] ?>">
                                <input type="hidden" name="accion" value="eliminar">
                                <button class="admin-button project-image-delete" type="submit">Eliminar</button>
                            </form>
                            <?php if (!$isPrincipal): ?>
                                <form method="post" action="imagenes.php">
                                    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                    <input type="hidden" name="proyecto_id" value="<?= (int) $project['id'] ?>">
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