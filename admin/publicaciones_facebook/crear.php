<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

$values = [
    'url_publicacion' => '',
    'titulo_descripcion' => '',
    'orden' => '0',
    'visible' => '1',
    'secciones' => [],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = publicaciones_facebook_validar_datos($_POST);

    if ($errors === []) {
        try {
            $originalUrl = $values['url_publicacion'];
            $resolvedUrl = facebook_url_resolver($originalUrl);
            if (facebook_url_ya_registrada($pdo, $resolvedUrl, $originalUrl)) {
                $errors['url_publicacion'] = 'Esta publicación ya está registrada. Edita sus ubicaciones en el registro existente.';
            } else {
                $values['url_publicacion'] = $resolvedUrl;
            }
        } catch (PDOException) {
            $errors['form'] = 'No se pudo verificar si la publicación ya está registrada. Intenta nuevamente.';
        } catch (Throwable) {
            $errors['url_publicacion'] = 'No se pudo obtener un enlace permanente verificable. Usa el enlace directo de la fecha u opción Insertar. La publicación no se guardó.';
        }
    }

    if ($errors === []) {
        $recoveryAttempted = false;
        try {
            if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
            $statement = $pdo->prepare(
                'INSERT INTO publicaciones_facebook '
                . '(usuario_id, url_publicacion, titulo_descripcion, orden, visible) '
                . 'VALUES (:usuario_id, :url_publicacion, :titulo_descripcion, :orden, :visible)'
            );
            $statement->execute([
                'usuario_id' => (int) $user['id'],
                'url_publicacion' => $values['url_publicacion'],
                'titulo_descripcion' => $values['titulo_descripcion'] === '' ? null : $values['titulo_descripcion'],
                'orden' => (int) $values['orden'],
                'visible' => (int) $values['visible'],
            ]);
            $publicationId = (int) $pdo->lastInsertId();
            if ($publicationId < 1) {
                throw new RuntimeException('No se pudo obtener el identificador de la publicación.');
            }

            $statement = $pdo->prepare(
                'INSERT INTO publicaciones_facebook_secciones (publicacion_facebook_id, seccion) '
                . 'VALUES (:publicacion_facebook_id, :seccion)'
            );
            foreach ($values['secciones'] as $section) {
                $statement->execute([
                    'publicacion_facebook_id' => $publicationId,
                    'seccion' => $section,
                ]);
            }

            if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
            publicaciones_facebook_redirigir_con_mensaje('La publicación se registró correctamente.');
        } catch (Throwable $exception) {
            $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
            if (!$recovered) {
                http_response_code(503);
                exit('No se pudo confirmar la operación ni su recuperación. Solicite revisión administrativa antes de reintentar.');
            }
            if (publicaciones_facebook_es_conflicto_url($exception)) {
                $errors['url_publicacion'] = 'Esa URL ya está registrada. Edita la publicación existente para cambiar sus ubicaciones.';
            } else {
                $errors['form'] = 'No se pudo guardar la publicación. Revisa los datos e intenta nuevamente.';
            }
        }
    }
}

$pageTitle = 'Registrar publicación';
$submitLabel = 'Registrar publicación';
$formAction = 'crear.php';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="facebook-publication-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="facebook-publication-form-title">Registrar publicación</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
