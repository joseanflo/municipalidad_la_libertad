<?php

declare(strict_types=1);

namespace DocumentRepositoryTest;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

function file_get_contents(string $path, bool $useIncludePath = false, mixed $context = null, int $offset = 0, ?int $length = null): string|false
{
    if (($GLOBALS['fail_read_path'] ?? null) === $path) return false;
    return \file_get_contents($path, $useIncludePath, $context, $offset, $length);
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/admin/includes/image_repository.php';

// Dobles de la frontera HTTP: nunca aceptar archivos locales en el código de producción.
function is_uploaded_file(string $path): bool { return isset($GLOBALS['test_uploads'][$path]); }
function move_uploaded_file(string $from, string $to): bool { throw new RuntimeException('No sustituir el destino reservado.'); }

// Inyección de fallos solo en este namespace CLI; producción conserva las funciones PHP.
function fopen(string $path, string $mode): mixed
{
    $role = $mode === 'x+b' ? 'destination' : ($mode === 'rb' ? 'source' : 'other');
    $failure = $GLOBALS['pdf_io_failure'] ?? null;
    if ($failure === 'open_' . $role) return false;
    if ($role === 'source' && isset($GLOBALS['test_uploads'][$path])) {
        if ($failure === 'grown') \file_put_contents($path, 'x', FILE_APPEND);
        if ($failure === 'truncated') \file_put_contents($path, substr(\file_get_contents($path), 0, -1));
        if ($failure === 'changed') {
            $bytes = \file_get_contents($path); $bytes[0] = '!'; \file_put_contents($path, $bytes);
        }
    }
    $handle = \fopen($path, $mode);
    if (is_resource($handle)) {
        $GLOBALS['pdf_io_handles'][(int) $handle] = $role;
        if ($role === 'destination') $GLOBALS['pdf_destination_opens'] = ($GLOBALS['pdf_destination_opens'] ?? 0) + 1;
    }
    return $handle;
}

function fread($handle, int $length): string|false
{
    if (($GLOBALS['pdf_io_handles'][(int) $handle] ?? null) === 'source') {
        $GLOBALS['pdf_max_read'] = max($GLOBALS['pdf_max_read'] ?? 0, $length);
        if (($GLOBALS['pdf_io_failure'] ?? null) === 'read') return false;
    }
    return \fread($handle, $length);
}

function fwrite($handle, string $bytes): int|false
{
    $failure = $GLOBALS['pdf_io_failure'] ?? null;
    if ($failure === 'write') return false;
    if ($failure === 'zero') return 0;
    if ($failure === 'partial_fail' && ($GLOBALS['pdf_writes'] ?? 0) > 0) return false;
    $GLOBALS['pdf_writes'] = ($GLOBALS['pdf_writes'] ?? 0) + 1;
    if (in_array($failure, ['partial', 'partial_fail'], true)) $bytes = substr($bytes, 0, 7);
    if ($failure === 'corrupt') $bytes[0] = '!';
    return \fwrite($handle, $bytes);
}

function fflush($handle): bool { return ($GLOBALS['pdf_io_failure'] ?? null) !== 'flush' && \fflush($handle); }
function rewind($handle): bool { return ($GLOBALS['pdf_io_failure'] ?? null) !== 'rewind' && \rewind($handle); }
function chmod(string $path, int $mode): bool { return ($GLOBALS['pdf_io_failure'] ?? null) !== 'chmod' && \chmod($path, $mode); }
function fstat($handle): array|false
{
    $stat = \fstat($handle);
    if (($GLOBALS['pdf_io_failure'] ?? null) === 'stat') return false;
    if (($GLOBALS['pdf_io_failure'] ?? null) === 'size' && is_array($stat)) $stat['size']++;
    return $stat;
}
function hash_update_stream(\HashContext $context, $handle, int $length = -1): int
{
    $GLOBALS['pdf_hash_read_limit'] = $length;
    if (($GLOBALS['pdf_io_failure'] ?? null) === 'hash_read') return 0;
    return \hash_update_stream($context, $handle, $length);
}
function fclose($handle): bool
{
    $role = $GLOBALS['pdf_io_handles'][(int) $handle] ?? 'other';
    unset($GLOBALS['pdf_io_handles'][(int) $handle]);
    $closed = \fclose($handle); // Cerrar físicamente incluso al simular un error informado.
    if (($GLOBALS['pdf_io_failure'] ?? null) === 'close_throw_' . $role) throw new RuntimeException('Cierre simulado fallido');
    return ($GLOBALS['pdf_io_failure'] ?? null) !== 'close_' . $role && $closed;
}

foreach (['includes/document_paths.php', 'admin/includes/document_repository.php'] as $file) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $file);
    $source = preg_replace('/^require_once .*;\R/m', '', $source);
    $source = substr($source, strpos($source, 'function '));
    eval('namespace DocumentRepositoryTest; use PDO; use RuntimeException; use Throwable; use finfo; ' . $source);
}

class MemoryDatabase extends PDO
{
    public bool $failInsert = false;
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->exec('CREATE TABLE archivos (id INTEGER PRIMARY KEY,usuario_id INTEGER,nombre_original TEXT,nombre_almacenado TEXT UNIQUE,ruta TEXT,mime_type TEXT,tamano_bytes INTEGER,hash_archivo TEXT UNIQUE,categoria TEXT)');
        foreach (['documentos', 'archivos_proyectos', 'archivos_programas', 'archivos_noticias'] as $table) {
            $this->exec('CREATE TABLE ' . $table . ' (archivo_id INTEGER)');
        }
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failInsert && str_starts_with($query, 'INSERT INTO archivos ')) {
            throw new RuntimeException('Inserción simulada fallida');
        }
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FALLO: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}

function pdf(): string
{
    $data = "%PDF-1.4\n";
    $offsets = [strlen($data)];
    $data .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
    $offsets[] = strlen($data);
    $data .= "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n";
    $xref = strlen($data);
    return $data . "xref\n0 3\n0000000000 65535 f \n"
        . sprintf('%010d 00000 n ', $offsets[0]) . "\n"
        . sprintf('%010d 00000 n ', $offsets[1]) . "\n"
        . "trailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function pdf_xref_stream(bool $compressed = false, int $predictor = 1, string $streamEol = "\n"): string
{
    $data = "%PDF-1.5\n";
    $catalog = strlen($data);
    $data .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
    $pages = strlen($data);
    $data .= "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n";
    $xref = strlen($data);
    $payload = pack('CNn', 0, 0, 65535) . pack('CNn', 1, $catalog, 0)
        . pack('CNn', 1, $pages, 0) . pack('CNn', 1, $xref, 0);
    if ($predictor === 12) {
        $encoded = '';
        $previous = str_repeat("\0", 7);
        foreach (str_split($payload, 7) as $row) {
            $encoded .= chr(2);
            for ($column = 0; $column < 7; $column++) $encoded .= chr((ord($row[$column]) - ord($previous[$column])) & 255);
            $previous = $row;
        }
        $payload = $encoded;
    }
    if ($compressed) $payload = gzcompress($payload);
    $filter = $compressed ? ' /Filter /FlateDecode' : '';
    $parameters = $predictor === 12 ? ' /DecodeParms << /Predictor 12 /Columns 7 /Colors 1 /BitsPerComponent 8 >>' : '';
    return $data . '3 0 obj' . "\n<< /Type /XRef /Root 1 0 R /Size 4 /W [1 4 2] /Length "
        . strlen($payload) . $filter . $parameters . " >>\nstream" . $streamEol . $payload
        . "\nendstream\nendobj\nstartxref\n$xref\n%%EOF\n";
}

function pdf_incremental(): string
{
    $data = pdf();
    preg_match('/startxref\s+(\d+)/', $data, $old);
    $pages = strlen($data);
    $data .= "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n";
    $xref = strlen($data);
    // Root se hereda del trailer anterior, sin buscarlo en todo el archivo.
    return $data . "xref\n2 1\n" . sprintf('%010d 00000 n ', $pages)
        . "\ntrailer\n<< /Size 3 /Prev {$old[1]} >>\nstartxref\n$xref\n%%EOF\n";
}

$temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'muni-pdf-test-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$previousStorage = getenv('DOCUMENT_STORAGE_DIR');
putenv('DOCUMENT_STORAGE_DIR=' . $temporary . '/private');
$GLOBALS['test_uploads'] = [];
$make = static function (string $data, string $name = 'documento.pdf') use ($temporary): array {
    $path = $temporary . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8));
    file_put_contents($path, $data);
    $GLOBALS['test_uploads'][$path] = true;
    return ['tmp_name' => $path, 'name' => $name, 'error' => UPLOAD_ERR_OK];
};

try {
    $valid = $make(pdf());
    check(admin_documento_validar_subida($valid)['error'] === null, 'PDF válido');
    check(admin_documento_pdf_estructura_valida(pdf()), 'XRef tradicional válido');
    check(admin_documento_pdf_estructura_valida(pdf_xref_stream()), 'XRef stream válido');
    check(admin_documento_pdf_estructura_valida(pdf_xref_stream(true)), 'XRef stream comprimido Flate válido');
    check(admin_documento_pdf_estructura_valida(pdf_xref_stream(true, 12)), 'XRef Flate con predictor PNG Up válido');
    check(admin_documento_pdf_estructura_valida(pdf_xref_stream(true, 12, "\r")), 'stream con fin de línea CR válido');
    check(admin_documento_validar_subida($make(pdf_xref_stream(true, 12)))['error'] === null, 'subida con predictor admitida');
    $mixed = "\0\x0a\x14\x1e\x01\x28\x0a\x0a\x02\x01\x02\x03\x03\x0a\x14\x1e\x04\x01\x02\x03";
    $expected = "\x0a\x14\x1e\x28\x32\x3c\x29\x34\x3f\x1e\x3d\x5c\x1f\x3f\x5f";
    foreach (range(10, 15) as $predictor) {
        check(admin_documento_pdf_png($mixed, 3, 5, $predictor) === $expected, 'filtros PNG 0-4 por fila con Predictor ' . $predictor);
    }
    check(admin_documento_pdf_png("\x05abc", 3, 1, 12) === null, 'filtro PNG inválido rechazado');
    check(admin_documento_pdf_png(substr($mixed, 0, -1), 3, 5, 12) === null, 'fila PNG truncada rechazada');
    check(admin_documento_pdf_png('', 13, 100001, 12) === null, 'límites de filas y columnas antes de asignar memoria');
    $bomb = gzcompress(str_repeat('x', 2 * 1024 * 1024));
    $original = pdf_xref_stream(true);
    $start = strpos($original, "stream\n") + 7;
    $end = strpos($original, "\nendstream", $start);
    $bombPdf = substr($original, 0, $start) . $bomb . substr($original, $end);
    $bombPdf = preg_replace('/\/Length \d+/', '/Length ' . strlen($bomb), $bombPdf);
    check(!admin_documento_pdf_estructura_valida($bombPdf), 'salida Flate excesiva rechazada con límite según XRef');
    $reason = null;
    check(!admin_documento_pdf_estructura_valida(str_replace('/Root 1 0 R', '/Root 99 0 R', pdf()), $reason)
        && $reason === 'pdf_structure_invalid', 'diagnóstico interno de fallo estructural');
    check(!admin_documento_pdf_estructura_valida(str_replace('/Size 3', '/Size 3 /XRefStm 99', pdf()), $reason)
        && $reason === 'pdf_structure_unsupported', 'diagnóstico interno de estructura no compatible');
    check(admin_documento_validar_subida($make('texto', 'a.pdf'))['code'] === 'pdf_mime_invalid', 'diagnóstico interno MIME');
    $unreadable = $make(pdf());
    $GLOBALS['fail_read_path'] = $unreadable['tmp_name'];
    check(admin_documento_validar_subida($unreadable)['code'] === 'pdf_read_failed', 'diagnóstico interno lectura');
    unset($GLOBALS['fail_read_path']);
    check(admin_documento_pdf_estructura_valida(pdf_incremental()), 'actualización incremental válida con Root heredado');
    check(!admin_documento_pdf_estructura_valida(str_replace('/Root 1 0 R', '/Root 99 0 R', pdf())), 'Root inexistente rechazado');
    check(!admin_documento_pdf_estructura_valida(str_replace('/Root 1 0 R', '/Root 99 0 R', pdf_xref_stream(true))), 'Root inexistente en XRef comprimido rechazado');
    $incomplete = str_replace("endstream\nendobj\n", '', pdf_xref_stream());
    check(!admin_documento_pdf_estructura_valida($incomplete), 'stream XRef sin cierres rechazado');
    check(!admin_documento_pdf_estructura_valida(str_replace("endstream\nendobj\n", "endstream\n", pdf_xref_stream())),
        'stream XRef sin cierre de objeto rechazado');
    $badLength = preg_replace_callback('/\/Length (\d+)/', static fn ($m) => '/Length ' . ((int) $m[1] + 1), pdf_xref_stream());
    check(!admin_documento_pdf_estructura_valida($badLength), 'longitud de stream incompatible rechazada');
    $fakeRoot = str_replace('/Root 1 0 R', '/Info (texto /Root 1 0 R) /Root 99 0 R', pdf());
    check(!admin_documento_pdf_estructura_valida($fakeRoot), 'Root dentro de cadena no se interpreta como referencia');
    $nestedRoot = str_replace('/Root 1 0 R', '/Info << /Root 1 0 R >> /Root 99 0 R', pdf());
    check(!admin_documento_pdf_estructura_valida($nestedRoot), 'Root anidado no suplanta al Root del trailer');
    $fakeCatalog = str_replace('/Type /Catalog', '/Note (/Type /Catalog) /Type /Pages', pdf());
    check(!admin_documento_pdf_estructura_valida($fakeCatalog), 'Type Catalog dentro de cadena no se acepta');
    $missingDirectory = $temporary . '/not-created';
    putenv('DOCUMENT_STORAGE_DIR=' . $missingDirectory);
    $recoveryDb = new MemoryDatabase();
    $recoveryDb->beginTransaction();
    check(admin_documentos_recuperar_operacion($recoveryDb, []) && !$recoveryDb->inTransaction()
        && !file_exists($missingDirectory), 'recuperación vacía exitosa sin crear directorio');
    $recoveryDb->beginTransaction();
    $recoveryDb->exec('ROLLBACK');
    // PDO sigue creyendo que está activa; SQLite ya la cerró: rollBack lanza PDOException real.
    check(!admin_documentos_recuperar_operacion($recoveryDb, []), 'excepción real de rollback detectada');
    putenv('DOCUMENT_STORAGE_DIR=' . $temporary . '/private');
    $maximum = str_replace('%%EOF', str_repeat(' ', 25 * 1024 * 1024 - strlen(pdf())) . '%%EOF', pdf());
    check(admin_documento_validar_subida($make($maximum))['error'] === null, 'límite exacto de 25 MiB');
    check(strlen($maximum) === 26214400, 'fixture exacto de 26.214.400 bytes');
    check(admin_documento_validar_subida($make(substr($maximum, 0, -1)))['error'] === null, 'PDF menor de 25 MiB');
    check(admin_documento_validar_subida($make($maximum . ' '))['error'] !== null, 'PDF de 26.214.401 bytes rechazado');
    unset($maximum);
    foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE] as $phpError) {
        $tooLarge = ['tmp_name' => '', 'name' => 'grande.pdf', 'error' => $phpError];
        $rejected = admin_documento_validar_subida($tooLarge);
        check($rejected['upload'] === null && str_contains($rejected['error'], 'Tamaño máximo: 26,21 MB.') && !str_contains($rejected['error'], 'MiB'), 'rechazo de tamaño por PHP ' . $phpError);
    }
    $uploadFailure = $make(pdf());
    $uploadFailure['error'] = UPLOAD_ERR_PARTIAL;
    check(admin_documento_validar_subida($uploadFailure)['error'] !== null, 'subida parcial rechazada');
    foreach ([['', 'vacio.pdf'], [str_repeat('x', 25 * 1024 * 1024 + 1), 'grande.pdf'],
        [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6WQAAAAASUVORK5CYII='), 'imagen.pdf'],
        [pdf(), 'archivo.docx'], ['contenido de texto', 'texto.pdf'],
        [substr(pdf(), 0, -15), 'truncado.pdf'], ["%PDF-1.4\nobj\nstartxref\n10\n%%EOF", 'malformado.pdf'],
        [str_replace('0000000009 00000 n', '9999999999 00000 n', pdf()), 'xref-malformado.pdf'],
        [pdf(), "nombre\r\n.pdf"]] as [$data, $name]) {
        check(admin_documento_validar_subida($make($data, $name))['error'] !== null, 'rechazo ' . str_replace(["\r", "\n"], '', $name));
    }
    $local = $make(pdf());
    unset($GLOBALS['test_uploads'][$local['tmp_name']]);
    check(admin_documento_validar_subida($local)['error'] !== null, 'archivo local no es subida HTTP');
    $name = admin_documento_validar_subida($make(pdf(), '../../<script>.pdf'))['upload']['original_name'];
    check(!str_contains($name, '/') && !str_contains($name, '<'), 'nombre malicioso neutralizado');
    $pdo = new MemoryDatabase();
    $paths = [];
    $GLOBALS['pdf_destination_opens'] = 0;
    $pdo->beginTransaction();
    $stored = admin_documento_almacenar($pdo, $valid, 1, $paths);
    $pdo->commit();
    check(count($paths) === 1 && is_file($paths[0]), 'almacenamiento privado');
    check($GLOBALS['pdf_destination_opens'] === 1 && is_file($valid['tmp_name'])
        && hash_file('sha256', $paths[0]) === hash_file('sha256', $valid['tmp_name']),
        'un único destino exclusivo: copia exacta sin mover ni sustituir el temporal');
    check(($GLOBALS['pdf_io_handles'] ?? []) === [], 'streams cerrados antes de registrar');
    check(documentos_archivo_ruta_segura(['ruta' => 'uploads/noticias/' . basename($paths[0]), 'nombre_almacenado' => basename($paths[0])]) === null,
        'rutas de imágenes no aceptadas por limpieza PDF');
    $pdo->beginTransaction();
    $again = admin_documento_almacenar($pdo, $make(pdf()), 1, $paths);
    $pdo->commit();
    check($again['reutilizado'] && $again['id'] === $stored['id'] && count($paths) === 1, 'deduplicación');
    $pdo->exec('INSERT INTO documentos VALUES (' . $stored['id'] . ')');
    $pdo->beginTransaction();
    check(admin_documento_preparar_limpieza($pdo, $stored['id'])['estado'] === 'en_uso', 'referencia documental conserva PDF');
    $pdo->rollBack();
    $pdo->exec('DELETE FROM documentos');
    foreach (['archivos_proyectos', 'archivos_programas', 'archivos_noticias'] as $table) {
        $pdo->exec('INSERT INTO ' . $table . ' VALUES (' . $stored['id'] . ')');
        $pdo->beginTransaction();
        check(admin_documento_preparar_limpieza($pdo, $stored['id'])['estado'] === 'en_uso'
            && is_file($paths[0]), 'referencia compartida conserva PDF: ' . $table);
        $pdo->rollBack();
        $pdo->exec('DELETE FROM ' . $table);
    }
    $pdo->beginTransaction();
    $cleanup = admin_documento_preparar_limpieza($pdo, $stored['id']);
    check(is_file($paths[0]) && !admin_documento_finalizar_limpieza($pdo, $cleanup), 'no borrar antes de commit');
    $pdo->rollBack();
    check(is_file($paths[0]), 'rollback conserva físico sin restauración');
    $pdo->beginTransaction();
    $cleanup = admin_documento_preparar_limpieza($pdo, $stored['id']);
    $pdo->commit();
    check(admin_documento_finalizar_limpieza($pdo, $cleanup) && !file_exists($paths[0]), 'limpieza tras commit');
    foreach (['partial', 'multichunk', 'maximum'] as $mode) {
        $pdo = new MemoryDatabase();
        $paths = [];
        $GLOBALS['pdf_io_failure'] = $mode === 'partial' ? 'partial' : null;
        $GLOBALS['pdf_writes'] = $GLOBALS['pdf_max_read'] = 0;
        $length = $mode === 'maximum' ? 26214400 : 131072;
        $data = str_replace('%%EOF', str_repeat(' ', $length - strlen(pdf())) . '%%EOF', pdf());
        $upload = $make($data);
        unset($data);
        $pdo->beginTransaction();
        $saved = admin_documento_almacenar($pdo, $upload, 1, $paths);
        check(!$saved['reutilizado'] && filesize($paths[0]) === $length
            && hash_file('sha256', $paths[0]) === hash_file('sha256', $upload['tmp_name']),
            'copia y hash completos: ' . $mode);
        check($GLOBALS['pdf_max_read'] <= 65536 && $GLOBALS['pdf_hash_read_limit'] === $length + 1,
            'lectura por bloques y verificación acotadas: ' . $mode);
        if ($mode === 'partial') check($GLOBALS['pdf_writes'] > 2, 'escrituras parciales reintentadas con progreso');
        check(admin_documentos_recuperar_operacion($pdo, $paths)
            && !file_exists($paths[0]) && is_file($upload['tmp_name']), 'rollback de copia sintética: ' . $mode);
        unset($GLOBALS['pdf_io_failure']);
    }
    foreach (['chmod', 'open_source', 'read', 'write', 'zero', 'partial_fail', 'grown', 'truncated', 'changed',
        'corrupt', 'flush', 'rewind', 'stat', 'size', 'hash_read', 'close_source', 'close_destination',
        'close_throw_source', 'close_throw_destination', 'insert'] as $failure) {
        $pdo = new MemoryDatabase();
        $pdo->failInsert = $failure === 'insert';
        $GLOBALS['pdf_io_failure'] = $failure === 'insert' ? null : $failure;
        $GLOBALS['pdf_writes'] = 0;
        $paths = [];
        $pdo->beginTransaction();
        try {
            admin_documento_almacenar($pdo, $make(pdf()), 1, $paths);
            throw new RuntimeException('Fallo no simulado');
        } catch (RuntimeException $e) {
            check(!$pdo->inTransaction() && count(glob($temporary . '/private/*.pdf')) === 0
                && (int) $pdo->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 0, 'recuperación ante fallo ' . $failure);
            check(($GLOBALS['pdf_io_handles'] ?? []) === [], 'sin streams abiertos tras fallo ' . $failure);
        }
        unset($GLOBALS['pdf_io_failure']);
    }
    $pdo = new MemoryDatabase(); $paths = []; $GLOBALS['pdf_io_failure'] = 'open_destination';
    $pdo->beginTransaction();
    try {
        admin_documento_almacenar($pdo, $make(pdf()), 1, $paths);
        throw new RuntimeException('Fallo no simulado');
    } catch (RuntimeException) {
        check($paths === [] && admin_documentos_recuperar_operacion($pdo, $paths)
            && count(glob($temporary . '/private/*.pdf')) === 0, 'fallo de reserva: recuperación del llamador sin archivos');
    }
    unset($GLOBALS['pdf_io_failure']);
    putenv('DOCUMENT_STORAGE_DIR=' . dirname(__DIR__) . '/uploads/documentos');
    try {
        documentos_directorio_privado(true);
        throw new RuntimeException('Ruta pública aceptada');
    } catch (RuntimeException $e) {
        check(!is_dir(dirname(__DIR__) . '/uploads/documentos'), 'rechazo almacenamiento público antes de crear');
    }
} finally {
    unset($GLOBALS['pdf_io_failure']);
    // Solo los archivos temporales creados por esta prueba; sin recorrer datos reales.
    foreach (glob($temporary . '/private/*') ?: [] as $path) {
        unlink($path);
    }
    if (is_dir($temporary . '/private')) {
        rmdir($temporary . '/private');
    }
    foreach (glob($temporary . '/*') ?: [] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($temporary);
    check(!file_exists($temporary), 'temporales de la suite eliminados');
    putenv($previousStorage === false ? 'DOCUMENT_STORAGE_DIR' : 'DOCUMENT_STORAGE_DIR=' . $previousStorage);
}
