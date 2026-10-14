<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
require_once dirname(__DIR__) . '/includes/edit_changes.php';

$publicationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($publicationId === false || $publicationId < 1) {
    http_response_code(404);
    exit('No se encontró la publicación solicitada.');
}

try {
    $statement = $pdo->prepare(
        'SELECT id, url_publicacion, titulo_descripcion, visible, orden '
        . 'FROM publicaciones_facebook WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $publicationId]);
    $publication = $statement->fetch();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar la publicación. Intenta nuevamente más tarde.');
}

if (!is_array($publication)) {
    http_response_code(404);
    exit('No se encontró la publicación solicitada.');
}

try {
    $statement = $pdo->prepare(
        'SELECT seccion FROM publicaciones_facebook_secciones '
        . 'WHERE publicacion_facebook_id = :id ORDER BY seccion'
    );
    $statement->execute(['id' => $publicationId]);
    $assignedSections = array_map(
        static fn (array $row): string => (string) $row['seccion'],
        $statement->fetchAll()
    );
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudieron cargar las ubicaciones de la publicación. Intenta nuevamente más tarde.');
}

$values = [
    'url_publicacion' => (string) $publication['url_publicacion'],
    'titulo_descripcion' => (string) ($publication['titulo_descripcion'] ?? ''),
    'orden' => (string) $publication['orden'],
    'visible' => (int) $publication['visible'] === 1 ? '1' : '0',
    'secciones' => $assignedSections,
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
            $resolvedUrl = $originalUrl === (string) $publication['url_publicacion']
                ? $originalUrl : facebook_url_resolver($originalUrl);
            if ($resolvedUrl !== (string) $publication['url_publicacion']
                && facebook_url_ya_registrada($pdo, $resolvedUrl, $originalUrl, (int) $publicationId)) {
                $errors['url_publicacion'] = 'Esta publicación ya está registrada en otro registro. Edita sus ubicaciones allí.';
            } else {
                $values['url_publicacion'] = $resolvedUrl;
            }
        } catch (PDOException) {
            $errors['form'] = 'No se pudo verificar si la publicación ya está registrada. Intenta nuevamente.';
        } catch (Throwable) {
            $errors['url_publicacion'] = 'No se pudo obtener un enlace permanente verificable. Usa el enlace directo de la fecha u opción Insertar. Los cambios no se guardaron.';
        }
    }

    if ($errors === []) {
        try {
            $recoveryAttempted = false;
            if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
            $statement = $pdo->prepare(
                'SELECT id,url_publicacion,titulo_descripcion,orden,visible FROM publicaciones_facebook WHERE id = :id FOR UPDATE'
            );
            $statement->execute(['id' => $publicationId]);
            $currentPublication = $statement->fetch();
            if (!is_array($currentPublication)) {
                throw new RuntimeException('La publicación ya no existe.');
            }

            $statement = $pdo->prepare('SELECT seccion FROM publicaciones_facebook_secciones WHERE publicacion_facebook_id=:id ORDER BY seccion');
            $statement->execute(['id' => $publicationId]);
            $currentSections = $statement->fetchAll(PDO::FETCH_COLUMN);
            $desired = $values;
            unset($desired['secciones']);
            $recordChanged = !admin_edicion_sin_cambios($currentPublication, $desired);
            $sectionsChanged = !admin_edicion_sin_cambios(['secciones' => $currentSections], ['secciones' => $values['secciones']]);
            if (!$recordChanged && !$sectionsChanged) {
                $recoveryAttempted = true;
                if (!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar la recuperación.');
                publicaciones_facebook_redirigir_con_mensaje('No se detectaron cambios.');
            }
            if ($recordChanged) {
                $statement = $pdo->prepare(
                    'UPDATE publicaciones_facebook SET url_publicacion = :url_publicacion, '
                    . 'titulo_descripcion = :titulo_descripcion, orden = :orden, visible = :visible '
                    . 'WHERE id = :id'
                );
                $statement->execute([
                    'url_publicacion' => $values['url_publicacion'],
                    'titulo_descripcion' => $values['titulo_descripcion'] === '' ? null : $values['titulo_descripcion'],
                    'orden' => (int) $values['orden'],
                    'visible' => (int) $values['visible'],
                    'id' => $publicationId,
                ]);

            }
            if ($sectionsChanged) {
                $statement = $pdo->prepare(
                    'DELETE FROM publicaciones_facebook_secciones WHERE publicacion_facebook_id = :id'
                );
                $statement->execute(['id' => $publicationId]);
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

            }
            if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
            publicaciones_facebook_redirigir_con_mensaje('La publicación se actualizó correctamente.');
        } catch (Throwable $exception) {
            $recovered = !$recoveryAttempted && admin_edicion_revertir($pdo);
            if (!$recovered) {
                http_response_code(503);
                $errors['form'] = 'No se pudo confirmar la operación ni su recuperación. Solicita revisión administrativa antes de reintentar.';
            } elseif (publicaciones_facebook_es_conflicto_url($exception)) {
                $errors['url_publicacion'] = 'Esa URL ya está registrada en otra publicación.';
            } else {
                $errors['form'] = 'No se pudo actualizar la publicación. Revisa los datos e intenta nuevamente.';
            }
        }
    }
}

$pageTitle = 'Editar publicación';
$submitLabel = 'Guardar cambios';
$formAction = 'editar.php?id=' . (int) $publication['id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="facebook-publication-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="facebook-publication-form-title">Editar publicación</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
