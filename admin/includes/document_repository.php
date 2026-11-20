<?php

declare(strict_types=1);

require_once __DIR__ . '/image_repository.php';
require_once dirname(__DIR__, 2) . '/includes/document_paths.php';

/** Recepción básica: no valida estructura completa, cifrado ni malware. */
function admin_documento_pdf_recepcion(string $bytes): array {
    $size = strlen($bytes);
    if ($size < 1 || $size > 26214400) return ['accepted'=>false,'reason'=>'size'];
    if (!extension_loaded('fileinfo')) return ['accepted'=>false,'reason'=>'fileinfo_unavailable'];
    if ((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') return ['accepted'=>false,'reason'=>'mime'];
    if (!preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)(?:\r\n|\r|\n)/', $bytes)) return ['accepted'=>false,'reason'=>'header'];
    // Inspect a bounded final window. No stream decoding or recursive parsing.
    $tail = substr($bytes, -8192);
    if (!preg_match('/(?:\r|\n)startxref[\x00\x09\x0a\x0c\x0d\x20]+([0-9]{1,10})[\x00\x09\x0a\x0c\x0d\x20]+%%EOF[\x00\x09\x0a\x0c\x0d\x20]*\z/', $tail, $m)) return ['accepted'=>false,'reason'=>'closure'];
    $offset = (int)$m[1];
    if ($offset < 9 || $offset >= $size) return ['accepted'=>false,'reason'=>'offset_range'];
    $at = substr($bytes, $offset, 96);
    if (!preg_match('/\A(?:xref(?=[\x00\x09\x0a\x0c\x0d\x20])|[0-9]+[\x00\x09\x0a\x0c\x0d\x20]+[0-9]+[\x00\x09\x0a\x0c\x0d\x20]+obj(?=[\x00\x09\x0a\x0c\x0d\x20<]))/', $at)) return ['accepted'=>false,'reason'=>'offset_target'];
    return ['accepted'=>true,'reason'=>'identified_only'];
}

function admin_documento_validar_subida(mixed $file): array
{
    $invalid = static fn (string $message, string $code = 'pdf_upload_invalid'): array => ['error' => $message, 'upload' => null, 'code' => $code];
    if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_string($file['name'] ?? null)) {
        return $invalid('Selecciona un archivo PDF válido.');
    }
    $error = filter_var($file['error'] ?? null, FILTER_VALIDATE_INT);
    if ($error !== UPLOAD_ERR_OK) {
        return $invalid(in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'El PDF supera el tamaño permitido. Tamaño máximo: 26,21 MB.' : 'No se pudo recibir el PDF.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return $invalid('El archivo debe recibirse mediante una subida válida.');
    }
    $name = basename(str_replace('\\', '/', $file['name']));
    if (preg_match('/[\x00-\x1f\x7f]/', $name) === 1
        || preg_match('//u', $name) !== 1
        || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
        return $invalid('Solo se permiten archivos con extensión PDF y un nombre válido.');
    }
    $size = @filesize($file['tmp_name']);
    if (!is_int($size) || $size < 1 || $size > 25 * 1024 * 1024) {
        return $invalid('El PDF no puede estar vacío ni superar el límite permitido. Tamaño máximo: 26,21 MB.');
    }
    if (!extension_loaded('fileinfo')) {
        return $invalid('La validación de PDF no está disponible.');
    }
    $data = @file_get_contents($file['tmp_name'], false, null, 0, 25 * 1024 * 1024 + 1);
    if (!is_string($data) || strlen($data) !== $size) {
        return $invalid('No se pudo leer el PDF completo. Selecciona nuevamente el archivo.', 'pdf_read_failed');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($data);
    if ($mime !== 'application/pdf') {
        return $invalid('El contenido del archivo no corresponde a un PDF.', 'pdf_mime_invalid');
    }
    $reception = admin_documento_pdf_recepcion($data);
    if (!$reception['accepted']) {
        return $invalid('El archivo no cumple las comprobaciones básicas de recepción PDF. Puede estar incompleto o no corresponder al formato admitido.', 'pdf_reception_invalid');
    }
    // Mantener solo un nombre de presentación, nunca usarlo como ruta ni cabecera HTTP sin escape.
    $stem = preg_replace('/[^\pL\pN ._-]/u', '_', pathinfo($name, PATHINFO_FILENAME)) ?? '';
    $stem = trim($stem, '. ');
    $stem = function_exists('mb_strcut') ? mb_strcut($stem, 0, 240, 'UTF-8') : substr($stem, 0, 240);
    return ['error' => null, 'code' => null, 'upload' => [
        'tmp_name' => $file['tmp_name'], 'size' => $size, 'mime' => 'application/pdf',
        'extension' => 'pdf', 'hash' => hash('sha256', $data),
        'original_name' => ($stem === '' ? 'documento' : $stem) . '.pdf',
    ]];
}

/** El controlador futuro es dueño de la transacción y de los permisos/CSRF. */
function admin_documento_almacenar(PDO $pdo, mixed $file, int $userId, array &$storedPaths): array
{
    if (!$pdo->inTransaction() || $userId < 1) {
        throw new RuntimeException('La operación requiere una transacción y un usuario válido.');
    }
    $validation = admin_documento_validar_subida($file);
    if ($validation['error'] !== null) {
        throw new RuntimeException($validation['error']);
    }
    $upload = $validation['upload'];
    $statement = $pdo->prepare('SELECT id, ruta, nombre_almacenado, mime_type, tamano_bytes FROM archivos WHERE hash_archivo = :hash FOR UPDATE');
    $statement->execute(['hash' => $upload['hash']]);
    $existing = $statement->fetch(PDO::FETCH_ASSOC);
    if (is_array($existing)) {
        $path = documentos_archivo_ruta_segura($existing);
        if ($path === null || $existing['mime_type'] !== 'application/pdf'
            || (int) $existing['tamano_bytes'] !== $upload['size']
            || @hash_file('sha256', $path) !== $upload['hash']) {
            throw new RuntimeException('No se pudo reutilizar el PDF existente con seguridad.');
        }
        return ['id' => (int) $existing['id'], 'reutilizado' => true];
    }
    $directory = documentos_directorio_privado(true);
    $name = bin2hex(random_bytes(16)) . '.pdf';
    $path = $directory . DIRECTORY_SEPARATOR . $name;
    $reservation = @fopen($path, 'x+b');
    if ($reservation === false) {
        throw new RuntimeException('No se pudo reservar el almacenamiento del PDF.');
    }
    $storedPaths[] = $path;
    // Conservar el objeto creado aquí: mover el temporal puede importar su DACL NTFS.
    // La lista permite recuperar también si falla la copia o la inserción.
    try {
        $source = null;
        try {
            // 0600 protege en POSIX; en Windows se necesitan ACL correctas del directorio.
            if (!@chmod($path, 0600)) {
                throw new RuntimeException('No se pudo proteger el almacenamiento del PDF.');
            }
            $source = @fopen($upload['tmp_name'], 'rb');
            if ($source === false) {
                throw new RuntimeException('No se pudo abrir el PDF recibido.');
            }
            $copied = 0;
            while ($copied < $upload['size']) {
                $chunk = @fread($source, min(65536, $upload['size'] - $copied));
                if (!is_string($chunk) || $chunk === '') {
                    throw new RuntimeException('No se pudo leer el PDF completo.');
                }
                $length = strlen($chunk);
                for ($offset = 0; $offset < $length; $offset += $written) {
                    $written = @fwrite($reservation, substr($chunk, $offset));
                    if (!is_int($written) || $written < 1 || $written > $length - $offset) {
                        throw new RuntimeException('No se pudo escribir el PDF completo.');
                    }
                }
                $copied += $length;
            }
            if (@fread($source, 1) !== '' || !feof($source)) {
                throw new RuntimeException('El tamaño del PDF recibido cambió.');
            }
            if (!@fflush($reservation)) {
                throw new RuntimeException('No se pudo vaciar el almacenamiento del PDF.');
            }
            $stat = fstat($reservation);
            if ($stat === false || $stat['size'] !== $upload['size'] || !@rewind($reservation)) {
                throw new RuntimeException('No se pudo verificar el tamaño del PDF almacenado.');
            }
            $hash = hash_init('sha256');
            if (@hash_update_stream($hash, $reservation, $upload['size'] + 1) !== $upload['size']
                || !hash_equals($upload['hash'], hash_final($hash))) {
                throw new RuntimeException('No se pudo verificar la integridad del PDF almacenado.');
            }
        } finally {
            $closed = true;
            foreach ([$source, $reservation] as $handle) {
                if (is_resource($handle)) {
                    try {
                        if (!@fclose($handle)) $closed = false;
                    } catch (Throwable) {
                        $closed = false;
                    }
                }
            }
            if (!$closed) {
                throw new RuntimeException('No se pudo confirmar el cierre de los archivos del PDF.');
            }
        }
        $statement = $pdo->prepare('INSERT INTO archivos (usuario_id,nombre_original,nombre_almacenado,ruta,mime_type,tamano_bytes,hash_archivo,categoria) VALUES (:usuario,:original,:nombre,:ruta,:mime,:tamano,:hash,:categoria)');
        $statement->execute([
            'usuario' => $userId, 'original' => $upload['original_name'], 'nombre' => $name,
            'ruta' => 'privados/documentos/' . $name, 'mime' => 'application/pdf',
            'tamano' => $upload['size'], 'hash' => $upload['hash'], 'categoria' => 'documento',
        ]);
        return ['id' => (int) $pdo->lastInsertId(), 'reutilizado' => false];
    } catch (Throwable $exception) {
        // Antes de limpiar, confirmar rollback y ausencia de registro; conservar ante incertidumbre.
        if (!admin_documentos_recuperar_operacion($pdo, $storedPaths)) {
            throw new RuntimeException('La operación falló y la recuperación requiere revisión administrativa.', 0, $exception);
        }
        throw new RuntimeException('No se pudo registrar el PDF. La operación fue revertida.', 0, $exception);
    }
}

/** Rollback de la transacción completa; nunca borrar una ruta que siga registrada. */
function admin_documentos_recuperar_operacion(PDO $pdo, array $storedPaths): bool
{
    try {
        if (!$pdo->inTransaction() || !$pdo->rollBack()) {
            return false;
        }
        if ($storedPaths === []) {
            return true;
        }
        $directory = documentos_directorio_privado();
        foreach (array_unique($storedPaths) as $path) {
            if (!is_string($path) || dirname($path) !== $directory
                || preg_match('/\A[a-f0-9]{32}\.pdf\z/', basename($path)) !== 1
                || is_link($path)) {
                return false;
            }
            $statement = $pdo->prepare('SELECT id FROM archivos WHERE ruta = :ruta OR nombre_almacenado = :nombre LIMIT 1');
            $statement->execute(['ruta' => 'privados/documentos/' . basename($path), 'nombre' => basename($path)]);
            if ($statement->fetch() !== false) {
                return false;
            }
            if (file_exists($path) && (!is_file($path) || !@unlink($path))) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

/** Solo tras retirar asociaciones, dentro de una transacción. */
function admin_documento_preparar_limpieza(PDO $pdo, int $fileId): array
{
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('La limpieza requiere una transacción.');
    }
    $statement = $pdo->prepare('SELECT id,ruta,nombre_almacenado FROM archivos WHERE id=:id FOR UPDATE');
    $statement->execute(['id' => $fileId]);
    $file = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($file)) {
        return ['estado' => 'inexistente'];
    }
    if (admin_archivos_tiene_referencias($pdo, $fileId)) {
        return ['estado' => 'en_uso'];
    }
    $path = documentos_archivo_ruta_segura($file);
    if ($path === null) {
        throw new RuntimeException('No se pudo verificar el PDF para su retirada.');
    }
    // La fila permanece hasta commit; el archivo no se toca antes de confirmar la BD.
    $statement = $pdo->prepare('DELETE FROM archivos WHERE id=:id');
    $statement->execute(['id' => $fileId]);
    if ($statement->rowCount() !== 1) {
        throw new RuntimeException('No se pudo retirar el registro del PDF.');
    }
    return ['estado' => 'pendiente', 'ruta' => $file['ruta'], 'nombre_almacenado' => $file['nombre_almacenado']];
}

/** Después de commit: comprobar otra vez BD. Fallo físico se informa, nunca se oculta. */
function admin_documento_finalizar_limpieza(PDO $pdo, array $cleanup): bool
{
    if (($cleanup['estado'] ?? null) !== 'pendiente') {
        return in_array($cleanup['estado'] ?? null, ['en_uso', 'inexistente'], true);
    }
    try {
        if ($pdo->inTransaction()) {
            return false;
        }
        $statement = $pdo->prepare('SELECT id FROM archivos WHERE ruta=:ruta OR nombre_almacenado=:nombre LIMIT 1');
        $statement->execute(['ruta' => $cleanup['ruta'], 'nombre' => $cleanup['nombre_almacenado']]);
        if ($statement->fetch() !== false) {
            return false;
        }
        $path = documentos_archivo_ruta_segura($cleanup);
        return $path !== null && @unlink($path);
    } catch (Throwable) {
        return false;
    }
}
