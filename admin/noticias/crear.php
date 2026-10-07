<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

$values = [
    'titulo' => '',
    'resumen' => '',
    'contenido' => '',
    'fecha_publicacion' => '',
    'orden' => '0',
];
$errors = [];
$imageUploads = [];
$imageUploadError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = noticias_validar_datos($_POST);
    [$imageUploads, $imageUploadError] = noticias_imagenes_validar_subidas($_FILES['imagenes'] ?? null);

    if ($errors === [] && $imageUploadError === null) {
        $storedPaths = [];
        try {
            $pdo->beginTransaction();
            $saved = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $slug = noticias_generar_slug($pdo, $values['titulo']);
                try {
                    $statement = $pdo->prepare(
                        'INSERT INTO noticias '
                        . '(autor_id, titulo, slug, resumen, contenido, fecha_publicacion, visible, orden) '
                        . 'VALUES (:autor_id, :titulo, :slug, :resumen, :contenido, :fecha_publicacion, 0, :orden)'
                    );
                    $statement->execute([
                        'autor_id' => (int) $user['id'],
                        'titulo' => $values['titulo'],
                        'slug' => $slug,
                        'resumen' => noticias_valor_bd($values['resumen']),
                        'contenido' => $values['contenido'],
                        'fecha_publicacion' => noticias_fecha_publicacion_bd($values['fecha_publicacion']),
                        'orden' => (int) $values['orden'],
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

            $newsId = (int) $pdo->lastInsertId();
            noticias_imagenes_agregar($pdo, $newsId, (int) $user['id'], $imageUploads, $storedPaths);
            $pdo->commit();
            noticias_redirigir_con_mensaje('La noticia se creó correctamente.');
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $cleanupSucceeded = noticias_imagenes_limpiar_subidas_revertidas($storedPaths);
            $errors['form'] = 'No se pudo guardar la noticia. Revisa los datos e intenta nuevamente.';
            if (!$cleanupSucceeded) {
                $errors['form'] .= ' Una imagen temporal requiere revisión.';
            }
        }
    }
}

$pageTitle = 'Crear noticia';
$submitLabel = 'Crear noticia';
$formAction = 'crear.php';
$allowNewsImageUpload = true;
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="news-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="news-form-title">Crear noticia</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>