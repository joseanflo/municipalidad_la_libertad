<?php

declare(strict_types=1);

require_once __DIR__ . '/image_repository.php';
require_once dirname(__DIR__, 2) . '/includes/document_paths.php';

/** Lee solo diccionarios de metadatos estructurales; no interpreta streams de contenido. */
function admin_documento_pdf_diccionario(string $data, int &$position): ?array
{
    $tokens = [];
    $stack = [];
    $pattern = '~\G(?:[\x00\x09\x0a\x0c\x0d\x20]+|%[^\r\n]*(?:\r\n|\r|\n|$))*'
        . '(<<|>>|\[|\]|\((?:\\\\[\s\S]|[^()\\\\])*\)|<[0-9A-Fa-f\s]*>|/[^\s\x00()<>\[\]{}/%]+|[^\s\x00()<>\[\]{}/%]+)~';
    for ($count = 0; $count < 10000; $count++) {
        if (preg_match($pattern, $data, $match, 0, $position) !== 1) {
            return null;
        }
        $position += strlen($match[0]);
        $token = $match[1];
        if ($tokens === [] && $token !== '<<') {
            return null;
        }
        if ($token === '<<' || $token === '[') {
            $stack[] = $token;
            if (count($stack) > 16) return null;
        } elseif ($token === '>>' || $token === ']') {
            if (array_pop($stack) !== ($token === '>>' ? '<<' : '[')) return null;
        }
        $tokens[] = $token;
        if ($stack === []) break;
    }
    if ($stack !== [] || end($tokens) !== '>>') return null;
    $fields = [];
    for ($i = 1; $i < count($tokens) - 1;) {
        $key = $tokens[$i++];
        if (!str_starts_with($key, '/') || $i >= count($tokens) - 1) return null;
        $key = preg_replace_callback('/#([0-9a-f]{2})/i', static fn ($m) => chr(hexdec($m[1])), substr($key, 1));
        if (isset($fields[$key])) return null;
        $value = [$tokens[$i++]];
        if ($value[0] === '<<' || $value[0] === '[') {
            $depth = 1;
            while ($depth > 0 && $i < count($tokens) - 1) {
                $token = $tokens[$i++];
                if ($token === '<<' || $token === '[') $depth++;
                if ($token === '>>' || $token === ']') $depth--;
                $value[] = $token;
            }
            if ($depth !== 0) return null;
        } elseif (ctype_digit($value[0]) && isset($tokens[$i + 1])
            && ctype_digit($tokens[$i]) && $tokens[$i + 1] === 'R') {
            $value[] = $tokens[$i++];
            $value[] = $tokens[$i++];
        }
        $fields[$key] = implode(' ', $value);
    }
    return $fields;
}

/** Deshacer filtros PNG exclusivamente para filas XRef de 8 bits y un componente. */
function admin_documento_pdf_png(string $payload, int $columns, int $rows, int $predictor): ?string
{
    if ($columns < 1 || $columns > 12 || $rows < 1 || $rows > 100000
        || $predictor < 10 || $predictor > 15 || strlen($payload) !== ($columns + 1) * $rows) return null;
    $previous = array_fill(0, $columns, 0);
    $result = '';
    $position = 0;
    for ($row = 0; $row < $rows; $row++) {
        $filter = ord($payload[$position++]);
        // PDF codifica el filtro de cada fila; Predictor >= 10 no exige un tag fijo.
        if ($filter > 4) return null;
        $current = [];
        for ($column = 0; $column < $columns; $column++) {
            $left = $column === 0 ? 0 : $current[$column - 1];
            $up = $previous[$column];
            $upperLeft = $column === 0 ? 0 : $previous[$column - 1];
            $prediction = 0;
            if ($filter === 1) $prediction = $left;
            elseif ($filter === 2) $prediction = $up;
            elseif ($filter === 3) $prediction = intdiv($left + $up, 2);
            elseif ($filter === 4) {
                $p = $left + $up - $upperLeft;
                $a = abs($p - $left); $b = abs($p - $up); $c = abs($p - $upperLeft);
                $prediction = $a <= $b && $a <= $c ? $left : ($b <= $c ? $up : $upperLeft);
            }
            $current[$column] = (ord($payload[$position++]) + $prediction) & 255;
            $result .= chr($current[$column]);
        }
        $previous = $current;
    }
    return $result;
}

/** Referencias cruzadas acotadas; $reason identifica un rechazo sin rutas ni trazas. */
function admin_documento_pdf_estructura_valida(string $data, ?string &$reason = null): bool
{
    $reason = 'pdf_structure_invalid';
    $length = strlen($data);
    if ($length > 25 * 1024 * 1024
        || preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $data) !== 1
        || preg_match('/startxref\s+(\d{1,10})\s+%%EOF[\x00\x09\x0a\x0c\x0d\x20]*\z/', $data, $match) !== 1) return false;
    $offset = (int) $match[1];
    $entries = [];
    $root = null;
    $visited = [];
    $integer = static fn (string $v): bool => preg_match('/\A\d{1,10}\z/', $v) === 1;
    $numbers = static function (string $v): ?array {
        if (preg_match('/\A\[\s*(?:\d{1,10}\s*)+\]\z/', $v) !== 1) return null;
        preg_match_all('/\d+/', $v, $m);
        return array_map('intval', $m[0]);
    };
    for ($revision = 0; $revision < 32; $revision++) {
        if ($offset < 9 || $offset >= $length || isset($visited[$offset])) return false;
        $visited[$offset] = true;
        $position = $offset;
        $current = [];
        if (substr($data, $position, 4) === 'xref') {
            $position += 4;
            while (preg_match('/\G\s*(\d{1,10})\s+(\d{1,10})[ \t]*(?:\r\n|\r|\n)/', $data, $section, 0, $position) === 1) {
                $position += strlen($section[0]);
                $count = (int) $section[2];
                if ($count < 1 || $count > 100000 || count($current) + $count > 100000) return false;
                for ($i = 0; $i < $count; $i++) {
                    if (preg_match('/\G(\d{10})[ \t]+(\d{5})[ \t]+([nf])[ \t]*(?:\r\n|\r|\n)/', $data, $entry, 0, $position) !== 1) return false;
                    $position += strlen($entry[0]);
                    $id = (int) $section[1] + $i;
                    if (isset($current[$id])) return false;
                    $current[$id] = [$entry[3] === 'n' ? 1 : 0, (int) $entry[1], (int) $entry[2]];
                }
            }
            if ($current === [] || preg_match('/\G\s*trailer\s*/', $data, $trailer, 0, $position) !== 1) return false;
            $position += strlen($trailer[0]);
            $dictionary = admin_documento_pdf_diccionario($data, $position);
        } else {
            if (preg_match('/\G(\d{1,10})\s+(\d{1,5})\s+obj\s*/', $data, $object, 0, $position) !== 1) return false;
            $position += strlen($object[0]);
            $dictionary = admin_documento_pdf_diccionario($data, $position);
            if ($dictionary !== null && isset($dictionary['Length']) && str_ends_with($dictionary['Length'], ' R')) {
                $reason = 'pdf_structure_unsupported';
                return false;
            }
            if ($dictionary === null || ($dictionary['Type'] ?? '') !== '/XRef'
                || !$integer($dictionary['Length'] ?? '') || !$integer($dictionary['Size'] ?? '')
                || isset($dictionary['F'])
                || preg_match('/\G[\x00\x09\x0a\x0c\x0d\x20]*stream(?:\r\n|\n|\r)/', $data, $start, 0, $position) !== 1) return false;
            $position += strlen($start[0]);
            $bytes = (int) $dictionary['Length'];
            if ($bytes < 1 || $bytes > $length - $position) return false;
            $payload = substr($data, $position, $bytes);
            $position += $bytes;
            if (preg_match('/\G(?:\r\n|\r|\n)?endstream\s+endobj\b/', $data, $end, 0, $position) !== 1) return false;
            $widths = $numbers($dictionary['W'] ?? '');
            $size = (int) $dictionary['Size'];
            $index = isset($dictionary['Index']) ? $numbers($dictionary['Index']) : [0, $size];
            if ($widths === null || count($widths) !== 3 || max($widths) > 4 || array_sum($widths) < 1
                || $index === null || count($index) % 2 !== 0 || $size < 1 || $size > 100000) return false;
            $rows = 0;
            for ($j = 0; $j < count($index); $j += 2) {
                if ($index[$j + 1] < 1 || $index[$j] + $index[$j + 1] > $size) return false;
                $rows += $index[$j + 1];
                if ($rows > 100000) return false;
            }
            $columns = array_sum($widths);
            $filter = $dictionary['Filter'] ?? '';
            if ($filter === '/FlateDecode' || $filter === '[ /FlateDecode ]') {
                if (!function_exists('gzuncompress')) return false;
                $payload = @gzuncompress($payload, ($columns + 1) * $rows);
                if (!is_string($payload)) return false;
            } elseif ($filter !== '') { $reason = 'pdf_structure_unsupported'; return false; }
            if (isset($dictionary['DecodeParms']) && $dictionary['DecodeParms'] !== 'null') {
                $parameters = $dictionary['DecodeParms'];
                if (str_starts_with($parameters, '[ ') && str_ends_with($parameters, ' ]')) {
                    $parameters = substr($parameters, 2, -2);
                }
                $parameterData = $parameters;
                $parameterPosition = 0;
                $parameters = $parameterData === 'null' ? [] : admin_documento_pdf_diccionario($parameterData, $parameterPosition);
                if ($parameterData !== 'null' && trim(substr($parameterData, $parameterPosition)) !== '') return false;
                if ($parameters === null || array_diff(array_keys($parameters), ['Predictor', 'Columns', 'Colors', 'BitsPerComponent']) !== []) {
                    $reason = 'pdf_structure_unsupported'; return false;
                }
                foreach ($parameters as $parameter) if (!$integer($parameter)) return false;
                $predictor = (int) ($parameters['Predictor'] ?? 1);
                if ($predictor !== 1) {
                    if (!in_array($filter, ['/FlateDecode', '[ /FlateDecode ]'], true)
                        || (int) ($parameters['Colors'] ?? 1) !== 1 || (int) ($parameters['BitsPerComponent'] ?? 8) !== 8
                        || $predictor < 10 || $predictor > 15) {
                        $reason = 'pdf_structure_unsupported'; return false;
                    }
                    if ((int) ($parameters['Columns'] ?? 1) !== $columns) return false;
                    $decoded = admin_documento_pdf_png($payload, $columns, $rows, $predictor);
                    if ($decoded === null) return false;
                    $payload = $decoded;
                }
            }
            $cursor = 0;
            for ($j = 0; $j < count($index); $j += 2) {
                if ($index[$j + 1] < 1 || $index[$j] + $index[$j + 1] > $size || count($current) + $index[$j + 1] > 100000) return false;
                for ($i = 0; $i < $index[$j + 1]; $i++) {
                    $values = [];
                    foreach ($widths as $k => $width) {
                        $number = $k === 0 && $width === 0 ? 1 : 0;
                        for ($b = 0; $b < $width; $b++) {
                            if ($cursor >= strlen($payload)) return false;
                            $number = ($number << 8) | ord($payload[$cursor++]);
                        }
                        $values[] = $number;
                    }
                    $id = $index[$j] + $i;
                    if (isset($current[$id]) || !in_array($values[0], [0, 1, 2], true)) return false;
                    $current[$id] = $values;
                }
            }
            if ($cursor !== strlen($payload)) return false;
        }
        if ($dictionary !== null && (isset($dictionary['Encrypt']) || isset($dictionary['XRefStm']))) {
            $reason = 'pdf_structure_unsupported'; return false;
        }
        if ($dictionary === null
            || !$integer($dictionary['Size'] ?? '') || (int) $dictionary['Size'] < 1
            || (int) $dictionary['Size'] > 100000) return false;
        if ($root === null && isset($dictionary['Root'])) {
            if (preg_match('/\A(\d{1,10}) (\d{1,5}) R\z/', $dictionary['Root'], $reference) !== 1) return false;
            $root = [(int) $reference[1], (int) $reference[2]];
        }
        foreach ($current as $id => $entry) {
            if ($id >= (int) $dictionary['Size']) return false;
            if ($entry[0] === 1 && ($entry[1] >= $length
                || preg_match('/\G' . $id . '\s+' . $entry[2] . '\s+obj\b/', $data, $header, 0, $entry[1]) !== 1)) return false;
            // La revisión más reciente prevalece, también si declara un objeto libre.
            $entries[$id] ??= $entry;
        }
        if (count($entries) > 100000) return false;
        if (!isset($dictionary['Prev'])) break;
        if (!$integer($dictionary['Prev']) || (int) $dictionary['Prev'] >= $offset || $revision === 31) return false;
        $offset = (int) $dictionary['Prev'];
    }
    if ($root === null || !isset($entries[$root[0]])) return false;
    $catalog = $entries[$root[0]];
    // Catálogos comprimidos en ObjStm requieren un parser especializado: rechazo cerrado.
    if ($catalog[0] === 2) { $reason = 'pdf_structure_unsupported'; return false; }
    if ($catalog[0] !== 1 || $catalog[2] !== $root[1]) return false;
    $position = $catalog[1];
    if (preg_match('/\G\d+\s+\d+\s+obj\s*/', $data, $header, 0, $position) !== 1) return false;
    $position += strlen($header[0]);
    $dictionary = admin_documento_pdf_diccionario($data, $position);
    $valid = $dictionary !== null && ($dictionary['Type'] ?? '') === '/Catalog'
        && preg_match('/\G\s*endobj\b/', $data, $end, 0, $position) === 1;
    if ($valid) $reason = null;
    return $valid;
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
    $reason = null;
    if (!admin_documento_pdf_estructura_valida($data, $reason)) {
        return $invalid($reason === 'pdf_structure_unsupported'
            ? 'Este PDF utiliza una estructura que todavía no podemos verificar. Prueba otra exportación PDF.'
            : 'El PDF no supera las comprobaciones estructurales. Puede estar incompleto o usar una variante no reconocida.', $reason ?? 'pdf_structure_invalid');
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
