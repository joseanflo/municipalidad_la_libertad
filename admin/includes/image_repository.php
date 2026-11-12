<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/image_paths.php';
require_once __DIR__ . '/image_optimizer.php';

function admin_imagen_validar_subida(mixed $file): array
{
    if (
        !is_array($file)
        || !is_string($file['tmp_name'] ?? null)
        || !is_string($file['name'] ?? null)
    ) {
        return ['error' => 'Selecciona una imagen válida.', 'upload' => null];
    }

    $uploadError = filter_var($file['error'] ?? null, FILTER_VALIDATE_INT);
    if ($uploadError !== UPLOAD_ERR_OK) {
        $message = in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'La imagen supera el tamaño máximo permitido de 5 MB.'
            : 'No se pudo recibir la imagen. Intenta nuevamente.';

        return ['error' => $message, 'upload' => null];
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return ['error' => 'Selecciona una imagen válida.', 'upload' => null];
    }

    $size = @filesize($file['tmp_name']);
    if (!is_int($size) || $size < 1 || $size > 5 * 1024 * 1024) {
        return ['error' => 'La imagen debe pesar como máximo 5 MB.', 'upload' => null];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo === false ? false : @finfo_file($finfo, $file['tmp_name']);
    if ($finfo !== false) {
        finfo_close($finfo);
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (
        !is_string($detectedMime)
        || !isset($extensions[$detectedMime])
        || !is_array($imageInfo)
        || ($imageInfo['mime'] ?? null) !== $detectedMime
        || !isset($imageInfo[0], $imageInfo[1])
        || $imageInfo[0] < 1
        || $imageInfo[1] < 1
        || $imageInfo[0] * $imageInfo[1] > 40000000
    ) {
        return ['error' => 'El archivo no es una imagen JPG, PNG o WEBP válida.', 'upload' => null];
    }

    if (archivos_variantes_activas()) {
        try {
            admin_imagen_optimizador_comprobar();
            admin_imagen_presupuesto((int) $imageInfo[0], (int) $imageInfo[1]);
            if (admin_imagen_es_animada($file['tmp_name'], $detectedMime)) {
                return ['error' => 'Las imágenes animadas no se optimizan. Selecciona una imagen estática; no se guardará una versión incompleta.', 'upload' => null];
            }
        } catch (ImageOptimizerUnavailable | ImageOptimizerResourceLimit $error) {
            return ['error' => $error->getMessage(), 'upload' => null];
        } catch (Throwable) {
            return ['error' => 'No se pudo verificar el contenido de la imagen.', 'upload' => null];
        }
    }

    $hash = @hash_file('sha256', $file['tmp_name']);
    if (!is_string($hash)) {
        return ['error' => 'No se pudo verificar la imagen.', 'upload' => null];
    }

    $originalName = basename(str_replace('\\', '/', $file['name']));
    $originalName = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $originalName);
    $originalName = function_exists('mb_substr')
        ? mb_substr($originalName, 0, 255, 'UTF-8')
        : substr($originalName, 0, 255);
    if ($originalName === '') {
        $originalName = 'imagen.' . $extensions[$detectedMime];
    }

    return [
        'error' => null,
        'upload' => [
            'tmp_name' => $file['tmp_name'],
            'size' => $size,
            'mime' => $detectedMime,
            'extension' => $extensions[$detectedMime],
            'hash' => $hash,
            'original_name' => $originalName,
        ],
    ];
}

function admin_imagenes_normalizar_subidas(mixed $files): array
{
    if ($files === null) {
        return [[], null];
    }

    if (!is_array($files)) {
        return [[], 'No se pudo procesar la selección de imágenes.'];
    }

    foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
        if (!is_array($files[$key] ?? null)) {
            return [[], 'No se pudo procesar la selección de imágenes.'];
        }
    }

    $uploads = [];
    $seenHashes = [];
    foreach (array_keys($files['name']) as $index) {
        $file = [];
        foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
            if (!array_key_exists($index, $files[$key])) {
                return [[], 'No se pudo procesar la selección de imágenes.'];
            }
            $file[$key] = $files[$key][$index];
        }

        $uploadError = filter_var($file['error'], FILTER_VALIDATE_INT);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $validation = admin_imagen_validar_subida($file);
        if (is_string($validation['error'])) {
            return [[], $validation['error']];
        }

        $upload = $validation['upload'];
        if (isset($seenHashes[$upload['hash']])) {
            continue;
        }
        $seenHashes[$upload['hash']] = true;
        $uploads[] = $upload;
    }

    return [$uploads, null];
}

function admin_imagenes_asociar_lote(
    PDO $pdo,
    array $uploads,
    int $userId,
    string $module,
    int $ownerId,
    array &$storedPaths
): array {
    $relation = match ($module) {
        'proyectos' => ['table' => 'archivos_proyectos', 'owner_column' => 'proyecto_id'],
        'programas' => ['table' => 'archivos_programas', 'owner_column' => 'programa_id'],
        default => throw new InvalidArgumentException('El módulo de asociación no está permitido.'),
    };
    $table = $relation['table'];
    $ownerColumn = $relation['owner_column'];

    $statement = $pdo->prepare(
        "SELECT archivo_id, es_principal, orden FROM {$table} WHERE {$ownerColumn} = :owner_id "
        . 'ORDER BY es_principal DESC, orden, archivo_id FOR UPDATE'
    );
    $statement->execute(['owner_id' => $ownerId]);
    $associations = $statement->fetchAll();

    $associatedFileIds = [];
    $principalFileId = null;
    $nextOrder = 0;
    foreach ($associations as $association) {
        $fileId = (int) $association['archivo_id'];
        $associatedFileIds[$fileId] = true;
        $nextOrder = max($nextOrder, (int) $association['orden'] + 1);
        if ($principalFileId === null && (int) $association['es_principal'] === 1) {
            $principalFileId = $fileId;
        }
    }

    if ($associations !== []) {
        $principalFileId ??= (int) $associations[0]['archivo_id'];
        $statement = $pdo->prepare(
            "UPDATE {$table} SET es_principal = 0 WHERE {$ownerColumn} = :owner_id"
        );
        $statement->execute(['owner_id' => $ownerId]);
        $statement = $pdo->prepare(
            "UPDATE {$table} SET es_principal = 1 WHERE {$ownerColumn} = :owner_id AND archivo_id = :archivo_id"
        );
        $statement->execute(['owner_id' => $ownerId, 'archivo_id' => $principalFileId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo conservar la imagen principal.');
        }
    }

    $addedCount = 0;
    $alreadyAssociatedCount = 0;
    foreach ($uploads as $upload) {
        $statement = $pdo->prepare(
            'SELECT id, ruta, nombre_almacenado, mime_type FROM archivos '
            . 'WHERE hash_archivo = :hash FOR UPDATE'
        );
        $statement->execute(['hash' => $upload['hash']]);
        $existingFile = $statement->fetch();

        if (is_array($existingFile)) {
            $managedPath = admin_archivos_imagen_ruta_segura($existingFile);
            if (
                $existingFile['mime_type'] !== $upload['mime']
                || $managedPath === null
                || !is_file($managedPath)
                || is_link($managedPath)
            ) {
                throw new RuntimeException('No se pudo reutilizar el archivo existente con seguridad.');
            }
            $fileId = (int) $existingFile['id'];
        } else {
            $stored = admin_archivos_almacenar_nuevo($pdo, $upload, $userId, $module, $storedPaths);
            $fileId = $stored['id'];
        }

        if (isset($associatedFileIds[$fileId])) {
            $alreadyAssociatedCount++;
            continue;
        }

        $isPrincipal = $principalFileId === null ? 1 : 0;
        $statement = $pdo->prepare(
            "INSERT INTO {$table} (archivo_id, {$ownerColumn}, es_principal, orden) "
            . 'VALUES (:archivo_id, :owner_id, :es_principal, :orden)'
        );
        $statement->execute([
            'archivo_id' => $fileId,
            'owner_id' => $ownerId,
            'es_principal' => $isPrincipal,
            'orden' => $nextOrder,
        ]);

        $associatedFileIds[$fileId] = true;
        $principalFileId ??= $fileId;
        $nextOrder++;
        $addedCount++;
    }

    return ['added' => $addedCount, 'already_associated' => $alreadyAssociatedCount];
}

function admin_archivos_imagen_describir_ruta(mixed $ruta): ?array
{
    return archivos_imagen_describir_ruta($ruta);
}

function admin_archivos_imagen_ruta_segura(array $archivo): ?string
{
    return archivos_imagen_ruta_fisica_segura($archivo);
}

function admin_archivos_imagen_url_segura(array $archivo, string $relativePrefix): ?string
{
    return archivos_imagen_url_segura($archivo, $relativePrefix);
}

function admin_archivos_tiene_referencias(PDO $pdo, int $fileId): bool
{
    foreach (['archivos_proyectos', 'archivos_programas', 'archivos_noticias', 'documentos'] as $table) {
        $statement = $pdo->prepare("SELECT archivo_id FROM {$table} WHERE archivo_id = :archivo_id LIMIT 1 FOR UPDATE");
        $statement->execute(['archivo_id' => $fileId]);
        if ($statement->fetch() !== false) {
            return true;
        }
    }

    return false;
}

function admin_archivos_preparar_limpieza(PDO $pdo, int $fileId, ?array &$pendingCleanup = null): array
{
    $statement = $pdo->prepare(
        'SELECT id, ruta, nombre_almacenado FROM archivos WHERE id = :id FOR UPDATE'
    );
    $statement->execute(['id' => $fileId]);
    $file = $statement->fetch();
    if (!is_array($file)) {
        return ['estado' => 'inexistente', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    if (admin_archivos_tiene_referencias($pdo, $fileId)) {
        return ['estado' => 'en_uso', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    $path = admin_archivos_imagen_ruta_segura($file);
    if ($path === null) {
        return ['estado' => 'ubicacion_no_segura', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    $stagedPath = null;
    if (is_file($path)) {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = dirname($path) . DIRECTORY_SEPARATOR . '.cleanup-' . bin2hex(random_bytes(16));
            if (!file_exists($candidate) && @rename($path, $candidate)) {
                $stagedPath = $candidate;
                break;
            }
        }

        if ($stagedPath === null) {
            return ['estado' => 'ubicacion_no_segura', 'ruta_temporal' => null, 'ruta_original' => null];
        }
    }

    $pendingCleanup = [
        'estado' => 'eliminado',
        'ruta_temporal' => $stagedPath,
        'ruta_original' => $stagedPath === null ? null : $path,
        'variantes' => [],
    ];

    try {
        if (archivos_variantes_activas()) {
            $statement = $pdo->prepare('SELECT ruta, nombre_almacenado FROM archivo_variantes WHERE archivo_id = :id FOR UPDATE');
            $statement->execute(['id' => $fileId]);
            $variantRows = $statement->fetchAll();
            if ($stagedPath === null && $variantRows !== []) throw new RuntimeException('Falta el original; conservar variantes para revisión.');
            foreach ($variantRows as $variant) {
                $variantPath = admin_archivos_imagen_ruta_segura($variant);
                if ($variantPath === null || dirname($variantPath) !== dirname($path)) throw new RuntimeException('Variante fuera del almacenamiento esperado.');
                $sourceCheck = $pdo->prepare('SELECT id FROM archivos WHERE ruta = :ruta OR nombre_almacenado = :nombre LIMIT 1');
                $sourceCheck->execute(['ruta' => $variant['ruta'], 'nombre' => $variant['nombre_almacenado']]);
                if ($sourceCheck->fetch() !== false) throw new RuntimeException('La variante apunta a un original registrado; conservar para revisión.');
                if (!is_file($variantPath)) continue;
                $temporary = dirname($variantPath) . DIRECTORY_SEPARATOR . '.cleanup-' . bin2hex(random_bytes(16));
                if (file_exists($temporary) || !@rename($variantPath, $temporary)) throw new RuntimeException('No se pudo preparar la retirada de variantes.');
                $pendingCleanup['variantes'][] = ['ruta_original' => $variantPath, 'ruta_temporal' => $temporary];
            }
            $statement = $pdo->prepare('DELETE FROM archivo_variantes WHERE archivo_id = :id');
            $statement->execute(['id' => $fileId]);
        }
        $statement = $pdo->prepare('DELETE FROM archivos WHERE id = :id');
        $statement->execute(['id' => $fileId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo retirar el registro del archivo.');
        }
    } catch (Throwable $exception) {
        if (!admin_archivos_finalizar_limpieza($pendingCleanup, true)) {
            throw new RuntimeException('No se pudo restaurar el archivo después de un error.', 0, $exception);
        }
        $pendingCleanup = null;
        throw $exception;
    }

    return $pendingCleanup;
}

function admin_archivos_finalizar_limpieza(array $cleanup, bool $restore = false): bool
{
    $succeeded = true;
    // Attempt every item even when a physical recovery/cleanup fails.
    foreach (array_merge([$cleanup], $cleanup['variantes'] ?? []) as $item) {
        if (!admin_archivos_finalizar_limpieza_uno($item, $restore)) $succeeded = false;
    }
    return $succeeded;
}

function admin_archivos_finalizar_limpieza_uno(array $cleanup, bool $restore = false): bool
{
    $temporaryPath = $cleanup['ruta_temporal'] ?? null;
    $originalPath = $cleanup['ruta_original'] ?? null;
    if ($temporaryPath === null && $originalPath === null) {
        return true;
    }
    if (!is_string($temporaryPath) || !is_string($originalPath)) {
        return false;
    }

    $projectRoot = dirname(__DIR__, 2);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $module = basename(dirname($originalPath));
    $expectedName = basename($originalPath);
    $temporaryName = basename($temporaryPath);
    if (!in_array($module, ['proyectos', 'programas', 'noticias'], true)) {
        return false;
    }

    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    $realManagedDirectory = realpath($uploadsDirectory . DIRECTORY_SEPARATOR . $module);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || $realManagedDirectory === false
        || is_link($uploadsDirectory)
        || is_link($uploadsDirectory . DIRECTORY_SEPARATOR . $module)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
        || strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . $module) !== 0
        || dirname($temporaryPath) !== $realManagedDirectory
        || dirname($originalPath) !== $realManagedDirectory
        || preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $expectedName) !== 1
        || preg_match('/\A\.cleanup-[a-f0-9]{32}\z/', $temporaryName) !== 1
    ) {
        return false;
    }

    if ($restore) {
        return !file_exists($originalPath)
            && is_file($temporaryPath)
            && !is_link($temporaryPath)
            && @rename($temporaryPath, $originalPath);
    }

    if (!file_exists($temporaryPath)) {
        return true;
    }

    $realTemporaryPath = realpath($temporaryPath);

    return is_file($temporaryPath)
        && !is_link($temporaryPath)
        && $realTemporaryPath !== false
        && strcasecmp(dirname($realTemporaryPath), $realManagedDirectory) === 0
        && @unlink($realTemporaryPath);
}

function admin_archivos_nueva_ruta_segura(string $path): ?string
{
    $projectRoot = dirname(__DIR__, 2);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || is_link($uploadsDirectory)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
    ) {
        return null;
    }

    foreach (['proyectos', 'programas', 'noticias'] as $module) {
        $managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . $module;
        $realManagedDirectory = realpath($managedDirectory);
        if (
            $realManagedDirectory === false
            || is_link($managedDirectory)
            || strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . $module) !== 0
            || dirname($path) !== $realManagedDirectory
            || preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', basename($path)) !== 1
            || is_link($path)
        ) {
            continue;
        }

        $realPath = realpath($path);

        return $realPath !== false
            && is_file($realPath)
            && strcasecmp(dirname($realPath), $realManagedDirectory) === 0
            ? $realPath
            : null;
    }

    return null;
}

function admin_archivos_recuperar_operacion(PDO $pdo, ?array $cleanup, array $storedPaths): bool
{
    try {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            return false;
        }
    } catch (Throwable) {
        // Si no se confirmó el rollback, conservar todos los archivos físicos.
        return false;
    }

    $succeeded = true;
    if (is_array($cleanup) && is_string($cleanup['ruta_original'] ?? null)) {
        try {
            $originalPath = $cleanup['ruta_original'];
            $statement = $pdo->prepare('SELECT ruta, nombre_almacenado FROM archivos WHERE nombre_almacenado = :nombre');
            $statement->execute(['nombre' => basename($originalPath)]);
            $file = $statement->fetch();
            // Restaurar únicamente si el registro volvió a existir tras el rollback.
            if (!is_array($file)
                || admin_archivos_imagen_ruta_segura($file) !== $originalPath
                || !admin_archivos_finalizar_limpieza($cleanup, true)) {
                $succeeded = false;
            }
        } catch (Throwable) {
            $succeeded = false;
        }
    }

    foreach (array_unique($storedPaths) as $storedPath) {
        try {
            if (!is_string($storedPath)) {
                $succeeded = false;
                continue;
            }
            $safePath = admin_archivos_nueva_ruta_segura($storedPath);
            if ($safePath === null) {
                $succeeded = false;
                continue;
            }
            $relativePath = 'uploads/' . basename(dirname($safePath)) . '/' . basename($safePath);
            $statement = $pdo->prepare('SELECT id FROM archivos WHERE ruta = :ruta OR nombre_almacenado = :nombre LIMIT 1');
            $statement->execute(['ruta' => $relativePath, 'nombre' => basename($safePath)]);
            $registered = $statement->fetch() !== false;
            if (!$registered && archivos_variantes_activas()) {
                $statement = $pdo->prepare('SELECT id FROM archivo_variantes WHERE ruta = :ruta OR nombre_almacenado = :nombre LIMIT 1');
                $statement->execute(['ruta' => $relativePath, 'nombre' => basename($safePath)]);
                $registered = $statement->fetch() !== false;
            }
            // Conservar cualquier archivo registrado, compartido o de un commit confirmado.
            if ($registered || !@unlink($safePath)) {
                $succeeded = false;
            }
        } catch (Throwable) {
            $succeeded = false;
        }
    }

    return $succeeded;
}

function admin_archivos_almacenar_nuevo(PDO $pdo, array $upload, int $userId, string $module, array &$storedPaths): array
{
    if (archivos_variantes_activas()) {
        try {
            admin_imagen_optimizador_comprobar();
            if (!$pdo->inTransaction()) throw new RuntimeException('Las variantes requieren una transacción activa.');
            // Fail before any upload is moved when activation/schema is incomplete.
            $pdo->query('SELECT archivo_id, version, perfil FROM archivo_variantes LIMIT 0');
        } catch (Throwable $error) {
            error_log('[image-variants] Upload activation check failed: ' . get_class($error));
            throw $error;
        }
    }
    if (!in_array($module, ['proyectos', 'programas', 'noticias'], true)) {
        throw new InvalidArgumentException('El módulo de almacenamiento no está permitido.');
    }

    $projectRoot = dirname(__DIR__, 2);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . $module;
    if (!is_dir($managedDirectory) && !@mkdir($managedDirectory, 0750, true) && !is_dir($managedDirectory)) {
        throw new RuntimeException('No se pudo preparar el almacenamiento.');
    }

    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    $realDirectory = realpath($managedDirectory);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || $realDirectory === false
        || is_link($uploadsDirectory)
        || is_link($managedDirectory)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
        || strcasecmp($realDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . $module) !== 0
    ) {
        throw new RuntimeException('La ubicación de almacenamiento no es válida.');
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
    $storedPath = $realDirectory . DIRECTORY_SEPARATOR . $storedName;
    $reservation = @fopen($storedPath, 'x');
    if ($reservation === false) {
        throw new RuntimeException('No se pudo reservar un nombre para la imagen.');
    }
    fclose($reservation);
    // Registrar la ruta antes de mover o insertar, incluso si esas operaciones fallan.
    $storedPaths[] = $storedPath;

    if (!@move_uploaded_file($upload['tmp_name'], $storedPath)) {
        throw new RuntimeException('No se pudo almacenar la imagen.');
    }

    $variants = [];
    if (archivos_variantes_activas()) {
        try {
            if (filesize($storedPath) !== $upload['size'] || hash_file('sha256', $storedPath) !== $upload['hash']) throw new ImageOptimizerFailure('La fuente recibida cambió.');
            $variants = admin_imagen_generar_variantes($storedPath, $storedPaths);
        }
        catch (Throwable $error) {
            error_log('[image-variants] Upload processing failed: ' . get_class($error));
            throw $error;
        }
    }

    $relativePath = 'uploads/' . $module . '/' . $storedName;
    $statement = $pdo->prepare(
        'INSERT INTO archivos '
        . '(usuario_id, nombre_original, nombre_almacenado, ruta, mime_type, tamano_bytes, hash_archivo, categoria) '
        . 'VALUES (:usuario_id, :nombre_original, :nombre_almacenado, :ruta, :mime_type, :tamano_bytes, :hash_archivo, :categoria)'
    );
    $statement->execute([
        'usuario_id' => $userId,
        'nombre_original' => $upload['original_name'],
        'nombre_almacenado' => $storedName,
        'ruta' => $relativePath,
        'mime_type' => $upload['mime'],
        'tamano_bytes' => $upload['size'],
        'hash_archivo' => $upload['hash'],
        'categoria' => match ($module) {
            'proyectos' => 'proyecto',
            'programas' => 'programa',
            'noticias' => 'noticia',
        },
    ]);

    $fileId = (int) $pdo->lastInsertId();
    admin_imagen_variantes_registrar($pdo, $fileId, $module, $variants);
    return ['id' => $fileId, 'path' => $storedPath];
}

function admin_imagen_variantes_registrar(PDO $pdo, int $fileId, string $module, array $variants): void
{
    try {
    if (!in_array($module, ['proyectos', 'programas', 'noticias'], true)) throw new InvalidArgumentException('Módulo de variantes no permitido.');
    foreach ($variants as $variant) {
        if (preg_match('/\A[a-f0-9]{32}\.webp\z/', $variant['nombre'] ?? '') !== 1) throw new RuntimeException('Nombre de variante no válido.');
        $relative = 'uploads/' . $module . '/' . $variant['nombre'];
        $physical = admin_archivos_imagen_ruta_segura(['ruta' => $relative, 'nombre_almacenado' => $variant['nombre']]);
        if ($physical === null || !is_file($physical) || filesize($physical) !== $variant['tamano'] || hash_file('sha256', $physical) !== $variant['hash']) throw new RuntimeException('Variante incompleta o modificada.');
        $info = @getimagesize($physical);
        if (!$info || $info[0] !== $variant['ancho'] || $info[1] !== $variant['alto'] || ($info['mime'] ?? null) !== 'image/webp' || !in_array($variant['perfil'], [480,960,1600], true)) throw new RuntimeException('Metadatos de variante no válidos.');
        $statement = $pdo->prepare('INSERT INTO archivo_variantes (archivo_id, version, perfil, ruta, nombre_almacenado, mime_type, ancho, alto, tamano_bytes, hash_archivo) VALUES (:archivo_id, 1, :perfil, :ruta, :nombre, :mime, :ancho, :alto, :tamano, :hash)');
        $statement->execute(['archivo_id' => $fileId, 'perfil' => $variant['perfil'], 'ruta' => 'uploads/' . $module . '/' . $variant['nombre'], 'nombre' => $variant['nombre'], 'mime' => 'image/webp', 'ancho' => $variant['ancho'], 'alto' => $variant['alto'], 'tamano' => $variant['tamano'], 'hash' => $variant['hash']]);
    }
    } catch (Throwable $error) {
        error_log('[image-variants] Variant registration failed: ' . get_class($error));
        throw $error;
    }
}
