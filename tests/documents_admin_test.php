<?php

declare(strict_types=1);

namespace DocumentRepositoryTest;

use PDO;
use PDOStatement;
use RuntimeException;

function admin_token_csrf(): string { return 'isolated-test-token'; }

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Incluye primero las pruebas del repositorio y sus dobles HTTP/SQLite aislados.
require __DIR__ . '/document_repository_test.php';
require_once dirname(__DIR__) . '/admin/includes/edit_changes.php';
$source = file_get_contents(dirname(__DIR__) . '/admin/documentos/includes/functions.php');
$source = substr($source, strpos($source, 'function '));
eval('namespace DocumentRepositoryTest; use PDO; use RuntimeException; use Throwable; ' . $source);

class DocumentsDatabase extends MemoryDatabase
{
    public bool $failDocument = false;
    public function __construct()
    {
        parent::__construct();
        $this->exec('DROP TABLE documentos');
        $this->exec('CREATE TABLE documentos(id INTEGER PRIMARY KEY,archivo_id INTEGER,creador_id INTEGER,titulo TEXT,descripcion TEXT,categoria TEXT,visible INTEGER,orden INTEGER,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failDocument && str_starts_with($query, 'INSERT INTO documentos ')) {
            throw new RuntimeException('Fallo de asociación simulado');
        }
        return parent::prepare($query, $options);
    }
}

$temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'muni-doc-admin-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$previousStorage = getenv('DOCUMENT_STORAGE_DIR');
putenv('DOCUMENT_STORAGE_DIR=' . $temporary . '/private');
$make = static function () use ($temporary): array {
    $path = $temporary . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8));
    file_put_contents($path, pdf());
    $GLOBALS['test_uploads'][$path] = true;
    return ['tmp_name' => $path, 'name' => 'documento.pdf', 'error' => UPLOAD_ERR_OK];
};
$values = ['titulo' => 'Formulario <script>alert(1)</script>', 'descripcion' => '', 'categoria' => 'Trámites', 'visible' => '1', 'orden' => '0'];
try {
    check(documentos_validar_datos($values)[1] === [], 'campos válidos');
    foreach (['titulo' => str_repeat('a', 201), 'categoria' => str_repeat('b', 101),
        'descripcion' => str_repeat('x', 65536), 'orden' => '-1', 'visible' => '2'] as $key => $badValue) {
        $bad = $values;
        $bad[$key] = $badValue;
        check(isset(documentos_validar_datos($bad)[1][$key]), 'rechazo campo ' . $key);
    }
    foreach (['titulo', 'categoria', 'orden', 'visible'] as $key) {
        $bad = $values;
        unset($bad[$key]);
        check(isset(documentos_validar_datos($bad)[1][$key]), 'campo obligatorio ' . $key);
    }
    $boundary = $values;
    $boundary['titulo'] = str_repeat('á', 200);
    $boundary['categoria'] = str_repeat('é', 100);
    check(documentos_validar_datos($boundary)[1] === [], 'límites de caracteres UTF-8');
    $pdo = new DocumentsDatabase();
    check(documentos_listar($pdo) === [], 'listado vacío');
    documentos_registrar($pdo, $values, $make(), 1);
    $second = $values;
    $second['orden'] = '2';
    $second['visible'] = '0';
    documentos_registrar($pdo, $second, $make(), 1);
    $rows = documentos_listar($pdo);
    check(count($rows) === 2 && (int) $rows[0]['orden'] === 0 && (int) $rows[1]['orden'] === 2, 'orden ascendente y listado de visibles/ocultos');
    check((int) $rows[0]['visible'] === 0 && (int) $rows[1]['visible'] === 0, 'registro siempre oculto incluso si solicita visible=1');
    check((int) $pdo->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 1, 'dos documentos comparten un PDF');
    check(!isset($rows[0]['ruta']) && !isset($rows[0]['nombre_almacenado']), 'consulta no expone ruta privada');
    $pdo->failDocument = true;
    try {
        documentos_registrar($pdo, $values, $make(), 1);
        check(false, 'asociación fallida debía fallar');
    } catch (RuntimeException $exception) {
        check(!$pdo->inTransaction() && (int) $pdo->query('SELECT COUNT(*) FROM documentos')->fetchColumn() === 2
            && count(glob($temporary . '/private/*.pdf')) === 1, 'rollback conserva PDF compartido');
    }
    // Otro repositorio vacío: la asociación falla después de escribir un archivo nuevo.
    $empty = new DocumentsDatabase();
    $empty->failDocument = true;
    $different = $make();
    $content = pdf_incremental();
    file_put_contents($different['tmp_name'], $content);
    try {
        documentos_registrar($empty, $values, $different, 1);
        check(false, 'inserción fallida debía fallar');
    } catch (RuntimeException $exception) {
        check(!$empty->inTransaction() && (int) $empty->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 0
            && count(glob($temporary . '/private/*.pdf')) === 1, 'rollback limpia PDF nuevo sin tocar el compartido');
    }
    // Revisión de los controles en las rutas reales, sin simular usuarios sobre MariaDB.
    $common = file_get_contents(dirname(__DIR__) . '/admin/documentos/includes/common.php');
    $create = file_get_contents(dirname(__DIR__) . '/admin/documentos/crear.php');
    $form = file_get_contents(dirname(__DIR__) . '/admin/documentos/_formulario.php');
    check(str_contains($common, 'admin_exigir_usuario($pdo)') && str_contains($common, "['Administrador', 'Editor']")
        && str_contains($common, 'http_response_code(403)'), 'inspección de autenticación y autorización del servidor');
    check(strpos($create, 'admin_validar_csrf') < strpos($create, 'documentos_registrar(')
        && str_contains($form, 'multipart/form-data'), 'CSRF previo al registro y formulario multipart');
    $auth = file_get_contents(dirname(__DIR__) . '/admin/includes/auth.php');
    $escape = substr($auth, strpos($auth, 'function admin_escapar('));
    $escape = substr($escape, 0, strpos($escape, 'function admin_destruir_sesion('));
    eval('namespace DocumentRepositoryTest; ' . $escape);
    check(admin_escapar('<script>') === '&lt;script&gt;', 'escape HTML compartido sin iniciar sesiones reales');
    define('ADMIN_DOCUMENTOS_AUTHENTICATED', true);
    $errors = [];
    ob_start();
    eval('namespace DocumentRepositoryTest; ?>' . $form);
    $rendered = ob_get_clean();
    check(str_contains($rendered, '&lt;script&gt;') && !str_contains($rendered, '<script>')
        && str_contains($rendered, 'name="csrf_token"'), 'formulario real: escape y CSRF');
    check(!str_contains($rendered, 'facebook-publication-checkbox-option')
        && str_contains($rendered, 'name="visible" value="0"') && !str_contains($rendered, '<select'), 'creación sin control para publicar; aviso de revisión');
    $values['visible'] = '0';
    $errors = ['titulo' => 'Error de validación'];
    ob_start();
    eval('namespace DocumentRepositoryTest; ?>' . $form);
    $rendered = ob_get_clean();
    check(!str_contains($rendered, 'value="1" checked') && str_contains($rendered, 'Error de validación'), 'casilla desmarcada conservada tras error');
    check(str_contains($rendered, 'Tamaño máximo: 26,21 MB.') && !str_contains($rendered, 'MiB'), 'ayuda del formulario con unidades correctas');
    $index = file_get_contents(dirname(__DIR__) . '/admin/documentos/index.php');
    $template = substr($index, strpos($index, '?>') + 2);
    $template = preg_replace('/<\?php require dirname\(__DIR__\).*$/m', '', $template);
    $documents = $rows;
    $documents[0]['tamano_bytes'] = 10485760;
    $message = null;
    ob_start();
    eval('namespace DocumentRepositoryTest; ?>' . $template);
    $rendered = ob_get_clean();
    check(!str_contains($rendered, '<script>') && str_contains($rendered, '&lt;script&gt;')
        && !str_contains($rendered, 'privados/documentos'), 'listado real: escape y ausencia de rutas privadas');
    check(str_contains($rendered, '10,49 MB') && !str_contains($rendered, ' MiB'), 'tamaño decimal MB correcto');
    $documents = [];
    ob_start();
    eval('namespace DocumentRepositoryTest; ?>' . $template);
    $rendered = ob_get_clean();
    check(str_contains($rendered, 'No hay documentos registrados.'), 'estado vacío renderizado');
} finally {
    foreach (glob($temporary . '/private/*') ?: [] as $path) unlink($path);
    if (is_dir($temporary . '/private')) rmdir($temporary . '/private');
    foreach (glob($temporary . '/*') ?: [] as $path) if (is_file($path)) unlink($path);
    rmdir($temporary);
    putenv($previousStorage === false ? 'DOCUMENT_STORAGE_DIR' : 'DOCUMENT_STORAGE_DIR=' . $previousStorage);
    check(!file_exists($temporary), 'temporales administrativos eliminados');
}
