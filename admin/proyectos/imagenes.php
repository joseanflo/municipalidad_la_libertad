<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

function proyectos_imagen_redirigir(int $projectId, string $message, bool $isError = false): never
{
    admin_sesion_guardar('proyectos_imagen_mensaje', [
        'texto' => $message,
        'error' => $isError,
    ]);
    header('Location: editar.php?id=' . $projectId, true, 303);
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] !== 'POST'
    || !admin_validar_csrf($_POST['csrf_token'] ?? null)
) {
    http_response_code(400);
    exit('Solicitud no válida.');
}

$projectId = filter_var($_POST['proyecto_id'] ?? null, FILTER_VALIDATE_INT);
$action = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
if ($projectId === false || $projectId < 1 || !in_array($action, ['subir', 'reemplazar', 'principal', 'eliminar'], true)) {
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

$upload = null;
if (in_array($action, ['subir', 'reemplazar'], true)) {
    $validation = admin_imagen_validar_subida($_FILES['imagen'] ?? null);
    if (is_string($validation['error'])) {
        proyectos_imagen_redirigir((int) $projectId, $validation['error'], true);
    }
    $upload = $validation['upload'];
}

$storedPath = null;
$cleanup = null;
try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare('SELECT id FROM proyectos WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => $projectId]);
    if ($statement->fetch() === false) {
        $pdo->rollBack();
        proyectos_imagen_redirigir((int) $projectId, 'No se encontró el proyecto solicitado.', true);
    }

    $replacementAssociation = null;
    if ($action === 'reemplazar') {
        $statement = $pdo->prepare(
            'SELECT es_principal, orden FROM archivos_proyectos '
            . 'WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);
        $replacementAssociation = $statement->fetch();
        if (!is_array($replacementAssociation)) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'La imagen no está asociada a este proyecto.', true);
        }

        $statement = $pdo->prepare('SELECT id FROM archivos WHERE hash_archivo = :hash FOR UPDATE');
        $statement->execute(['hash' => $upload['hash']]);
        $sameFile = $statement->fetch();
        if (is_array($sameFile) && (int) $sameFile['id'] === (int) $imageId) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'La imagen seleccionada es la misma; no se realizaron cambios.', true);
        }
    }

    if ($action === 'principal') {
        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_proyectos WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);
        if ($statement->fetch() === false) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'La imagen no está asociada a este proyecto.', true);
        }

        $statement = $pdo->prepare('UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id');
        $statement->execute(['proyecto_id' => $projectId]);
        $statement = $pdo->prepare(
            'UPDATE archivos_proyectos SET es_principal = 1 WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
        );
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);
        $pdo->commit();
        proyectos_imagen_redirigir((int) $projectId, 'La imagen principal se actualizó.');
    }

    if ($action === 'eliminar') {
        $statement = $pdo->prepare(
            'SELECT es_principal FROM archivos_proyectos WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);
        $association = $statement->fetch();
        if (!is_array($association)) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'La imagen no está asociada a este proyecto.', true);
        }

        $statement = $pdo->prepare('DELETE FROM archivos_proyectos WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id');
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);

        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_proyectos WHERE proyecto_id = :proyecto_id '
            . 'ORDER BY es_principal DESC, orden, archivo_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId]);
        $nextImage = $statement->fetch();
        $statement = $pdo->prepare('UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id');
        $statement->execute(['proyecto_id' => $projectId]);
        if (is_array($nextImage)) {
            $statement = $pdo->prepare(
                'UPDATE archivos_proyectos SET es_principal = 1 WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $nextImage['archivo_id']]);
        }

        $cleanup = proyectos_archivo_preparar_limpieza($pdo, (int) $imageId);
        $pdo->commit();
        $physicalCleanupSucceeded = proyectos_archivo_finalizar_limpieza($cleanup);
        $message = match ($cleanup['estado']) {
            'en_uso' => 'La imagen se retiró del proyecto, pero se conservó porque sigue utilizada por otro contenido.',
            'ubicacion_no_segura' => 'La imagen se retiró del proyecto, pero el archivo se conservó porque no se pudo verificar su ubicación.',
            'eliminado' => $physicalCleanupSucceeded
                ? 'La imagen se retiró y se eliminó del repositorio porque ya no tenía referencias.'
                : 'La imagen se retiró del proyecto y del repositorio, pero no se pudo completar la limpieza física.',
            default => 'La imagen se retiró del proyecto.',
        };
        proyectos_imagen_redirigir((int) $projectId, $message, !$physicalCleanupSucceeded);
    }

    $associationCount = 0;
    if ($action === 'subir') {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM archivos_proyectos WHERE proyecto_id = :proyecto_id');
        $statement->execute(['proyecto_id' => $projectId]);
        $associationCount = (int) $statement->fetchColumn();
    }

    if ($action === 'subir' && $associationCount > 0) {
        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_proyectos WHERE proyecto_id = :proyecto_id '
            . 'ORDER BY es_principal DESC, orden, archivo_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId]);
        $currentPrincipal = $statement->fetch();
        $statement = $pdo->prepare('UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id');
        $statement->execute(['proyecto_id' => $projectId]);
        if (is_array($currentPrincipal)) {
            $statement = $pdo->prepare(
                'UPDATE archivos_proyectos SET es_principal = 1 WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $currentPrincipal['archivo_id']]);
        }
    }

    $statement = $pdo->prepare(
        'SELECT id, ruta, nombre_almacenado, mime_type FROM archivos WHERE hash_archivo = :hash FOR UPDATE'
    );
    $statement->execute(['hash' => $upload['hash']]);
    $existingFile = $statement->fetch();
    $targetAssociation = null;

    if (is_array($existingFile)) {
        $managedPath = proyectos_archivo_ruta_segura($existingFile);
        if (
            $existingFile['mime_type'] !== $upload['mime']
            || $managedPath === null
            || !is_file($managedPath)
            || is_link($managedPath)
        ) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'No se pudo reutilizar el archivo existente con seguridad.', true);
        }

        $fileId = (int) $existingFile['id'];
        $statement = $pdo->prepare(
            'SELECT es_principal, orden FROM archivos_proyectos '
            . 'WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $fileId]);
        $targetAssociation = $statement->fetch();
        if ($action === 'subir' && $targetAssociation !== false) {
            $pdo->rollBack();
            proyectos_imagen_redirigir((int) $projectId, 'Esta imagen ya está asociada a este proyecto.', true);
        }
    } else {
        $stored = admin_archivos_almacenar_nuevo($pdo, $upload, (int) $user['id'], 'proyectos');
        $storedPath = $stored['path'];
        $fileId = $stored['id'];
    }

    if ($action === 'reemplazar') {
        $oldWasPrincipal = (int) $replacementAssociation['es_principal'] === 1;
        if (is_array($targetAssociation)) {
            $statement = $pdo->prepare(
                'DELETE FROM archivos_proyectos WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $imageId]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo reemplazar la asociación.');
            }
            $statement = $pdo->prepare(
                'UPDATE archivos_proyectos SET orden = :orden WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute([
                'orden' => $replacementAssociation['orden'],
                'proyecto_id' => $projectId,
                'archivo_id' => $fileId,
            ]);
            if ($oldWasPrincipal) {
                $statement = $pdo->prepare(
                    'UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id'
                );
                $statement->execute(['proyecto_id' => $projectId]);
                $statement = $pdo->prepare(
                    'UPDATE archivos_proyectos SET es_principal = 1 WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
                );
                $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $fileId]);
            }
        } else {
            if ($oldWasPrincipal) {
                $statement = $pdo->prepare(
                    'UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id'
                );
                $statement->execute(['proyecto_id' => $projectId]);
            }
            $statement = $pdo->prepare(
                'UPDATE archivos_proyectos SET archivo_id = :nuevo_archivo_id, es_principal = :es_principal, orden = :orden '
                . 'WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute([
                'nuevo_archivo_id' => $fileId,
                'es_principal' => $oldWasPrincipal ? 1 : 0,
                'orden' => $replacementAssociation['orden'],
                'proyecto_id' => $projectId,
                'archivo_id' => $imageId,
            ]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('No se pudo reemplazar la asociación.');
            }
        }

        $statement = $pdo->prepare(
            'SELECT archivo_id FROM archivos_proyectos WHERE proyecto_id = :proyecto_id '
            . 'ORDER BY es_principal DESC, orden, archivo_id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['proyecto_id' => $projectId]);
        $principal = $statement->fetch();
        $statement = $pdo->prepare('UPDATE archivos_proyectos SET es_principal = 0 WHERE proyecto_id = :proyecto_id');
        $statement->execute(['proyecto_id' => $projectId]);
        if (is_array($principal)) {
            $statement = $pdo->prepare(
                'UPDATE archivos_proyectos SET es_principal = 1 WHERE proyecto_id = :proyecto_id AND archivo_id = :archivo_id'
            );
            $statement->execute(['proyecto_id' => $projectId, 'archivo_id' => $principal['archivo_id']]);
        }

        $cleanup = proyectos_archivo_preparar_limpieza($pdo, (int) $imageId);
        $pdo->commit();
        $physicalCleanupSucceeded = proyectos_archivo_finalizar_limpieza($cleanup);
        $message = 'La imagen se reemplazó correctamente.';
        if ($cleanup['estado'] === 'en_uso') {
            $message .= ' La anterior se conservó porque sigue utilizada por otro contenido.';
        } elseif ($cleanup['estado'] === 'ubicacion_no_segura') {
            $message .= ' El archivo anterior se conservó porque no se pudo verificar su ubicación.';
        } elseif ($cleanup['estado'] === 'eliminado' && $physicalCleanupSucceeded) {
            $message .= ' El archivo anterior sin referencias se eliminó del repositorio.';
        } elseif ($cleanup['estado'] === 'eliminado') {
            $message .= ' No se pudo completar la limpieza física del archivo anterior.';
        }
        proyectos_imagen_redirigir((int) $projectId, $message, !$physicalCleanupSucceeded);
    }

    $statement = $pdo->prepare(
        'INSERT INTO archivos_proyectos (archivo_id, proyecto_id, es_principal, orden) '
        . 'VALUES (:archivo_id, :proyecto_id, :es_principal, :orden)'
    );
    $statement->execute([
        'archivo_id' => $fileId,
        'proyecto_id' => $projectId,
        'es_principal' => $associationCount === 0 ? 1 : 0,
        'orden' => $associationCount,
    ]);
    $pdo->commit();
    proyectos_imagen_redirigir(
        (int) $projectId,
        $associationCount === 0 ? 'La imagen se subió y quedó como principal.' : 'La imagen se asoció al proyecto.'
    );
} catch (Throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_array($cleanup)) {
        proyectos_archivo_finalizar_limpieza($cleanup, true);
    }
    if ($storedPath !== null) {
        $safeNewPath = proyectos_archivo_nuevo_ruta_segura($storedPath);
        if ($safeNewPath !== null) {
            @unlink($safeNewPath);
        }
    }
    proyectos_imagen_redirigir((int) $projectId, 'No se pudo completar la operación de imagen.', true);
}