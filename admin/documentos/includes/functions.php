<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/document_repository.php';
require_once dirname(__DIR__, 2) . '/includes/edit_changes.php';

function documentos_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null) ? trim($source[$key]) : '';
    $values = ['titulo' => $read('titulo'), 'descripcion' => $read('descripcion'),
        'categoria' => $read('categoria'), 'orden' => $read('orden'), 'visible' => $read('visible')];
    $errors = [];
    foreach (['titulo' => 200, 'categoria' => 100] as $key => $maximum) {
        $value = $values[$key];
        $validUtf8 = preg_match('//u', $value) === 1;
        $length = $validUtf8 ? preg_match_all('/./us', $value) : 0;
        if ($value === '' || !$validUtf8 || $length > $maximum || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            $errors[$key] = 'Este campo es obligatorio y admite hasta ' . $maximum . ' caracteres, sin caracteres de control.';
        }
    }
    // TEXT tiene un límite en bytes; no depender de un error de truncamiento de MariaDB.
    if (preg_match('//u', $values['descripcion']) !== 1 || strlen($values['descripcion']) > 65535
        || str_contains($values['descripcion'], "\0")) {
        $errors['descripcion'] = 'La descripción no es válida o supera el tamaño permitido.';
    }
    $order = filter_var($values['orden'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    if ($order === false) {
        $errors['orden'] = 'El orden debe ser un entero entre 0 y 2147483647.';
    } else {
        $values['orden'] = (string) $order;
    }
    if (!in_array($values['visible'], ['0', '1'], true)) {
        $errors['visible'] = 'Selecciona una visibilidad válida.';
    }
    return [$values, $errors];
}

function documentos_listar(PDO $pdo): array
{
    return $pdo->query('SELECT d.id,d.titulo,d.categoria,d.visible,d.orden,d.created_at,a.nombre_original,a.tamano_bytes '
        . 'FROM documentos d INNER JOIN archivos a ON a.id=d.archivo_id '
        . 'ORDER BY d.orden ASC,d.created_at DESC,d.id DESC')->fetchAll(PDO::FETCH_ASSOC);
}

function documentos_obtener(PDO $pdo, int $id): ?array
{
    $statement = $pdo->prepare('SELECT d.id,d.archivo_id,d.titulo,d.descripcion,d.categoria,d.visible,d.orden,a.nombre_original,a.tamano_bytes '
        . 'FROM documentos d INNER JOIN archivos a ON a.id=d.archivo_id WHERE d.id=:id LIMIT 1');
    $statement->execute(['id' => $id]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

function documentos_pdf_reemplazo(mixed $file): bool
{
    return $file !== null && !(is_array($file) && ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE);
}

function documentos_actualizar(PDO $pdo, int $id, array $values, mixed $file, int $userId, ?bool &$changed = null): bool
{
    [$values, $errors] = documentos_validar_datos($values);
    $changed = false;
    $replace = documentos_pdf_reemplazo($file);
    if ($id < 1 || $userId < 1 || $pdo->inTransaction() || $errors !== []
        || ($replace && admin_documento_validar_subida($file)['error'] !== null)) {
        throw new RuntimeException('Los datos del documento o el PDF no son válidos.');
    }
    $storedPaths = [];
    $cleanup = ['estado' => 'en_uso'];
    $recoveryAttempted = false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT archivo_id,titulo,descripcion,categoria,visible,orden FROM documentos WHERE id=:id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $old = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($old)) throw new RuntimeException('El documento ya no está disponible.');
        if ($replace) $values['visible'] = '0';
        $oldFileId = (int) $old['archivo_id'];
        $fileId = $replace ? admin_documento_almacenar($pdo, $file, $userId, $storedPaths)['id'] : $oldFileId;
        if (admin_edicion_sin_cambios($old, $values + ['archivo_id' => $fileId])) {
            $recoveryAttempted = true;
            if (!admin_documentos_recuperar_operacion($pdo, [])) throw new RuntimeException('No se pudo confirmar la recuperación.');
            return true;
        }
        $statement = $pdo->prepare('UPDATE documentos SET archivo_id=:archivo,titulo=:titulo,descripcion=:descripcion,categoria=:categoria,visible=:visible,orden=:orden WHERE id=:id');
        $statement->execute(['archivo' => $fileId, 'titulo' => $values['titulo'],
            'descripcion' => $values['descripcion'] === '' ? null : $values['descripcion'],
            'categoria' => $values['categoria'], 'visible' => (int) $values['visible'], 'orden' => (int) $values['orden'], 'id' => $id]);
        if ($fileId !== $oldFileId) $cleanup = admin_documento_preparar_limpieza($pdo, $oldFileId);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
        $changed = true;
    } catch (Throwable $exception) {
        $recovered = !$recoveryAttempted && admin_documentos_recuperar_operacion($pdo, $storedPaths);
        throw new RuntimeException($recovered
            ? 'No se pudo actualizar el documento. La operación fue revertida; selecciona nuevamente el PDF si deseas reemplazarlo.'
            : 'No se pudo confirmar la actualización. La recuperación requiere revisión administrativa antes de reintentar.', 0, $exception);
    }
    // Fuera del catch transaccional: una limpieza pendiente no revierte una actualización confirmada.
    return admin_documento_finalizar_limpieza($pdo, $cleanup);
}

function documentos_eliminar(PDO $pdo, int $id, array $user): bool
{
    if (($user['rol'] ?? null) !== 'Administrador') {
        throw new RuntimeException('No tienes permisos para eliminar documentos.');
    }
    if ($id < 1 || $pdo->inTransaction()) throw new RuntimeException('Solicitud no válida.');
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $statement = $pdo->prepare('SELECT archivo_id FROM documentos WHERE id=:id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $document = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($document)) throw new RuntimeException('El documento ya no está disponible.');
        $statement = $pdo->prepare('DELETE FROM documentos WHERE id=:id');
        $statement->execute(['id' => $id]);
        if ($statement->rowCount() !== 1) throw new RuntimeException('No se pudo retirar el documento.');
        $cleanup = admin_documento_preparar_limpieza($pdo, (int) $document['archivo_id']);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
    } catch (Throwable $exception) {
        $recovered = admin_documentos_recuperar_operacion($pdo, []);
        throw new RuntimeException($recovered
            ? 'No se pudo eliminar el documento. La operación fue revertida.'
            : 'No se pudo confirmar la eliminación. La recuperación requiere revisión administrativa antes de reintentar.', 0, $exception);
    }
    return admin_documento_finalizar_limpieza($pdo, $cleanup);
}

/** Recibe campos previamente validados; vuelve a comprobarlos antes de escribir. */
function documentos_registrar(PDO $pdo, array $values, mixed $file, int $userId): void
{
    [$values, $errors] = documentos_validar_datos($values);
    $validation = admin_documento_validar_subida($file);
    if ($errors !== [] || $validation['error'] !== null || $userId < 1 || $pdo->inTransaction()) {
        throw new RuntimeException('Los datos del documento o el PDF no son válidos.');
    }
    $values['visible'] = '0';
    $storedPaths = [];
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException('No se pudo iniciar la operación.');
        $stored = admin_documento_almacenar($pdo, $file, $userId, $storedPaths);
        $statement = $pdo->prepare('INSERT INTO documentos (archivo_id,creador_id,titulo,descripcion,categoria,visible,orden) '
            . 'VALUES (:archivo,:creador,:titulo,:descripcion,:categoria,:visible,:orden)');
        $statement->execute([
            'archivo' => $stored['id'], 'creador' => $userId, 'titulo' => $values['titulo'],
            'descripcion' => $values['descripcion'] === '' ? null : $values['descripcion'],
            'categoria' => $values['categoria'], 'visible' => (int) $values['visible'], 'orden' => (int) $values['orden'],
        ]);
        if (!$pdo->commit()) throw new RuntimeException('No se pudo confirmar la operación.');
    } catch (Throwable $exception) {
        // El helper comprueba el estado y conserva los archivos ante incertidumbre.
        $recovered = admin_documentos_recuperar_operacion($pdo, $storedPaths);
        throw new RuntimeException($recovered
            ? 'No se pudo guardar el documento. La operación fue revertida; selecciona nuevamente el PDF para reintentar.'
            : 'No se pudo completar el registro del documento. La recuperación debe revisarse antes de reintentar.', 0, $exception);
    }
}
