<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

function noticias_imagen_redirigir_error(int $newsId, string $message): never
{
    noticias_imagen_redirigir($newsId, $message, true);
}

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !admin_validar_csrf($_POST['csrf_token'] ?? null)
) {
    http_response_code(400);
    exit('Solicitud no válida.');
}

$newsId = filter_var($_POST['noticia_id'] ?? null, FILTER_VALIDATE_INT);
$action = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
if ($newsId === false || $newsId < 1 || !in_array($action, ['subir', 'reemplazar', 'principal', 'eliminar'], true)) {
    http_response_code(400);
    exit('Solicitud no válida.');
}

$imageId = null;
if (in_array($action, ['reemplazar', 'principal', 'eliminar'], true)) {
    $imageId = filter_var($_POST['archivo_id'] ?? null, FILTER_VALIDATE_INT);
    if ($imageId === false || $imageId < 1) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }
}

$uploads = [];
if ($action === 'subir') {
    [$uploads, $uploadError] = noticias_imagenes_validar_subidas($_FILES['imagenes'] ?? null);
    if ($uploadError !== null) {
        noticias_imagen_redirigir_error((int) $newsId, $uploadError);
    }
    if ($uploads === []) {
        noticias_imagen_redirigir_error((int) $newsId, 'Selecciona al menos una imagen válida.');
    }
} elseif ($action === 'reemplazar') {
    $validation = admin_imagen_validar_subida($_FILES['imagen'] ?? null);
    if (is_string($validation['error'])) {
        noticias_imagen_redirigir_error((int) $newsId, $validation['error']);
    }
    $replacementUpload = $validation['upload'];
}

$storedPaths = [];
$cleanup = null;
try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT id FROM noticias WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => $newsId]);
    if ($statement->fetch() === false) {
        $pdo->rollBack();
        noticias_imagen_redirigir_error((int) $newsId, 'No se encontró la noticia solicitada.');
    }

    if ($action === 'subir') {
        $addedCount = noticias_imagenes_agregar($pdo, (int) $newsId, (int) $user['id'], $uploads, $storedPaths);
        $pdo->commit();
        noticias_imagen_redirigir(
            (int) $newsId,
            $addedCount > 0
                ? 'Se agregaron ' . $addedCount . ($addedCount === 1 ? ' imagen a la noticia.' : ' imágenes a la noticia.')
                : 'Las imágenes seleccionadas ya estaban asociadas a esta noticia.'
        );
    }

    if ($action === 'principal') {
        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_noticias '
            . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
        if ($statement->fetch() === false) {
            $pdo->rollBack();
            noticias_imagen_redirigir_error((int) $newsId, 'La imagen no está asociada a esta noticia.');
        }

        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 0 WHERE noticia_id = :noticia_id'
        );
        $statement->execute(['noticia_id' => $newsId]);
        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 1 '
            . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
        );
        $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo establecer la imagen principal.');
        }

        $pdo->commit();
        noticias_imagen_redirigir((int) $newsId, 'La imagen principal se actualizó.');
    }

    if ($action === 'reemplazar') {
        $statement = $pdo->prepare(
            'SELECT es_principal, orden FROM archivos_noticias '
            . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
        $oldAssociation = $statement->fetch();
        if (!is_array($oldAssociation)) {
            $pdo->rollBack();
            noticias_imagen_redirigir_error((int) $newsId, 'La imagen no está asociada a esta noticia.');
        }

        $statement = $pdo->prepare(
            'SELECT id, ruta, nombre_almacenado, mime_type FROM archivos '
            . 'WHERE hash_archivo = :hash FOR UPDATE'
        );
        $statement->execute(['hash' => $replacementUpload['hash']]);
        $existingFile = $statement->fetch();
        $targetFileId = null;
        $targetAssociation = null;

        if (is_array($existingFile)) {
            $managedPath = admin_archivos_imagen_ruta_segura($existingFile);
            if (
                $existingFile['mime_type'] !== $replacementUpload['mime']
                || $managedPath === null
                || !is_file($managedPath)
                || is_link($managedPath)
            ) {
                throw new RuntimeException('No se pudo reutilizar el archivo existente con seguridad.');
            }

            $targetFileId = (int) $existingFile['id'];
            if ($targetFileId === (int) $imageId) {
                $pdo->rollBack();
                noticias_imagen_redirigir_error((int) $newsId, 'La imagen seleccionada ya es la asociada a esta noticia.');
            }

            $statement = $pdo->prepare(
                'SELECT es_principal, orden FROM archivos_noticias '
                . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id FOR UPDATE'
            );
            $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $targetFileId]);
            $targetAssociation = $statement->fetch();
        } else {
            $stored = admin_archivos_almacenar_nuevo($pdo, $replacementUpload, (int) $user['id'], 'noticias');
            $storedPaths[] = $stored['path'];
            $targetFileId = $stored['id'];
        }

        $oldWasPrincipal = (int) $oldAssociation['es_principal'] === 1;
        if (is_array($targetAssociation)) {
            $statement = $pdo->prepare(
                'DELETE FROM archivos_noticias WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
            );
            $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo reemplazar la asociación de imagen.');
            }

            $statement = $pdo->prepare(
                'UPDATE archivos_noticias SET orden = :orden '
                . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
            );
            $statement->execute([
                'orden' => (int) $oldAssociation['orden'],
                'noticia_id' => $newsId,
                'archivo_id' => $targetFileId,
            ]);

            if ($oldWasPrincipal || (int) $targetAssociation['es_principal'] === 1) {
                $statement = $pdo->prepare(
                    'UPDATE archivos_noticias SET es_principal = 0 WHERE noticia_id = :noticia_id'
                );
                $statement->execute(['noticia_id' => $newsId]);
                $statement = $pdo->prepare(
                    'UPDATE archivos_noticias SET es_principal = 1 '
                    . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
                );
                $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $targetFileId]);
                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException('No se pudo conservar la imagen principal.');
                }
            }
        } else {
            $statement = $pdo->prepare(
                'UPDATE archivos_noticias SET archivo_id = :new_file_id '
                . 'WHERE noticia_id = :noticia_id AND archivo_id = :old_file_id'
            );
            $statement->execute([
                'new_file_id' => $targetFileId,
                'noticia_id' => $newsId,
                'old_file_id' => $imageId,
            ]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo reemplazar la asociación de imagen.');
            }
        }

        $cleanup = admin_archivos_preparar_limpieza($pdo, (int) $imageId);
        $pdo->commit();
    } else {
    $statement = $pdo->prepare(
        'SELECT es_principal FROM archivos_noticias '
        . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id FOR UPDATE'
    );
    $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
    $association = $statement->fetch();
    if (!is_array($association)) {
        $pdo->rollBack();
        noticias_imagen_redirigir_error((int) $newsId, 'La imagen no está asociada a esta noticia.');
    }

    $statement = $pdo->prepare(
        'DELETE FROM archivos_noticias WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
    );
    $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $imageId]);
    if ($statement->rowCount() !== 1) {
        throw new RuntimeException('No se pudo retirar la imagen de la noticia.');
    }

    $statement = $pdo->prepare(
        'SELECT archivo_id FROM archivos_noticias WHERE noticia_id = :noticia_id '
        . 'ORDER BY es_principal DESC, orden, archivo_id FOR UPDATE'
    );
    $statement->execute(['noticia_id' => $newsId]);
    $remainingImages = $statement->fetchAll();
    $nextPrincipalId = $remainingImages === [] ? null : (int) $remainingImages[0]['archivo_id'];

    if ($nextPrincipalId !== null) {
        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 0 WHERE noticia_id = :noticia_id'
        );
        $statement->execute(['noticia_id' => $newsId]);
        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 1 '
            . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
        );
        $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $nextPrincipalId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo mantener una imagen principal.');
        }
    }

    $cleanup = admin_archivos_preparar_limpieza($pdo, (int) $imageId);
    $pdo->commit();
    }
} catch (Throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $restoreFailed = false;
    if (is_array($cleanup)) {
        try {
            $restoreFailed = !admin_archivos_finalizar_limpieza($cleanup, true);
        } catch (Throwable) {
            $restoreFailed = true;
        }
    }
    if (!noticias_imagenes_limpiar_subidas_revertidas($storedPaths)) {
        $restoreFailed = true;
    }

    $message = 'No se pudo completar la operación de imagen. La noticia no fue modificada.';
    if ($restoreFailed) {
        $message .= ' Un archivo temporal requiere revisión.';
    }
    noticias_imagen_redirigir_error((int) $newsId, $message);
}

$physicalCleanupSucceeded = admin_archivos_finalizar_limpieza($cleanup);
$message = $action === 'reemplazar'
    ? 'La imagen se reemplazó en la noticia.'
    : 'La imagen se retiró de la noticia.';
if (($cleanup['estado'] ?? null) === 'en_uso') {
    $message .= $action === 'reemplazar'
        ? ' La imagen anterior se conservó porque sigue utilizada por otro contenido.'
        : ' Se conservó porque sigue utilizada por otro contenido.';
} elseif (($cleanup['estado'] ?? null) === 'ubicacion_no_segura') {
    $message .= ' El archivo se conservó porque no se pudo verificar su ubicación.';
} elseif (($cleanup['estado'] ?? null) === 'eliminado' && !$physicalCleanupSucceeded) {
    $message .= ' No se pudo completar la limpieza física del archivo sin referencias.';
}
noticias_imagen_redirigir((int) $newsId, $message, !$physicalCleanupSucceeded);