<?php

declare(strict_types=1);

namespace DocumentRepositoryTest;

use PDOStatement;
use RuntimeException;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/documents_admin_test.php';

class EditDatabase extends DocumentsDatabase
{
    public bool $failUpdate = false;
    public bool $failCommit = false;
    public bool $failCleanup = false;
    public bool $failRollback = false;
    public bool $failState = false;
    public bool $stateErrorAfterUpdateFailure = false;
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failUpdate && str_starts_with($query, 'UPDATE documentos ')) {
            $this->failState = $this->stateErrorAfterUpdateFailure;
            throw new RuntimeException('Fallo de actualización simulado');
        }
        if ($this->failCleanup && !$this->inTransaction() && str_starts_with($query, 'SELECT id FROM archivos WHERE ruta=')) throw new RuntimeException('Fallo de limpieza simulado');
        return parent::prepare($query, $options);
    }
    public function inTransaction(): bool
    {
        if ($this->failState) throw new RuntimeException('Detalle técnico del estado de transacción');
        return parent::inTransaction();
    }
    public function commit(): bool
    {
        if ($this->failCommit) throw new RuntimeException('Commit fallido simulado');
        return parent::commit();
    }
    public function rollBack(): bool
    {
        if ($this->failRollback) throw new RuntimeException('Rollback fallido simulado');
        return parent::rollBack();
    }
}

$temporary = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'muni-doc-edit-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$previousStorage = getenv('DOCUMENT_STORAGE_DIR');
putenv('DOCUMENT_STORAGE_DIR=' . $temporary . '/private');
$make = static function (string $data) use ($temporary): array {
    $path = $temporary . DIRECTORY_SEPARATOR . bin2hex(random_bytes(8));
    file_put_contents($path, $data);
    $GLOBALS['test_uploads'][$path] = true;
    return ['tmp_name' => $path, 'name' => 'documento.pdf', 'error' => UPLOAD_ERR_OK];
};
$values = ['titulo' => 'Documento', 'descripcion' => '', 'categoria' => 'General', 'visible' => '0', 'orden' => '0'];
$admin = ['id' => 1, 'rol' => 'Administrador'];
$editor = ['id' => 2, 'rol' => 'Editor'];
try {
    $compatibility = new EditDatabase();
    documentos_registrar($compatibility, $values, $make(pdf()), 1);
    check(documentos_actualizar($compatibility, 1, $values, $make(pdf_xref_stream(true, 12)), 1), 'reemplazo admite XRef con predictor PNG');
    documentos_registrar($compatibility, $values, $make(pdf_xref_stream(true, 12)), 1);
    check((int) $compatibility->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 1, 'registro admite predictor y deduplica tras reemplazo');
    documentos_eliminar($compatibility, 1, $admin);
    documentos_eliminar($compatibility, 2, $admin);
    $pdo = new EditDatabase();
    documentos_registrar($pdo, $values, $make(pdf()), 1);
    documentos_registrar($pdo, $values, $make(pdf()), 1);
    $first = documentos_obtener($pdo, 1);
    $oldId = (int) $first['archivo_id'];
    $oldPath = documentos_archivo_ruta_segura($pdo->query('SELECT * FROM archivos')->fetch());
    $pdo->failUpdate = true;
    check(documentos_actualizar($pdo, 1, $values, null, 1, $changed) && $changed === false, 'sin cambios no ejecuta UPDATE');
    check(documentos_actualizar($pdo, 1, $values, $make(pdf()), 1, $changed) && $changed === false, 'mismo PDF sin cambios no ejecuta UPDATE ni limpieza');
    $pdo->failUpdate = false;
    $changedValues = $values; $changedValues['visible'] = '0'; $changedValues['orden'] = '3';
    check(documentos_actualizar($pdo, 1, $changedValues, null, 1, $changed) && $changed === true, 'orden y visibilidad son cambios reales');
    check(documentos_actualizar($pdo, 1, $values, null, 1, $changed) && $changed === true, 'restauración de campos en fixture aislado');
    $titleOnly = $values;
    $titleOnly['titulo'] = 'Solo título';
    check(documentos_actualizar($pdo, 1, $titleOnly, null, 2)
        && documentos_obtener($pdo, 1)['descripcion'] === $first['descripcion']
        && (int) documentos_obtener($pdo, 1)['archivo_id'] === $oldId, 'solo título sin seleccionar PDF conserva campos y archivo');
    $edit = $values;
    $edit['titulo'] = 'Editado';
    $edit['descripcion'] = 'Descripción nueva';
    $edit['categoria'] = 'Requisitos';
    $edit['orden'] = '3';
    $edit['visible'] = '0';
    check(documentos_actualizar($pdo, 1, $edit, ['error' => UPLOAD_ERR_NO_FILE], 2), 'Editor: edición sin reemplazo');
    $changed = documentos_obtener($pdo, 1);
    check((int) $changed['archivo_id'] === $oldId && $changed['titulo'] === 'Editado'
        && $changed['descripcion'] === 'Descripción nueva' && $changed['categoria'] === 'Requisitos'
        && (int) $changed['orden'] === 3 && (int) $changed['visible'] === 0, 'campos y archivo actual conservados');
    check(documentos_actualizar($pdo, 1, $values, $make(pdf()), 1) && is_file($oldPath), 'mismo PDF reutilizado sin eliminación');
    check((int) documentos_obtener($pdo, 1)['archivo_id'] === $oldId, 'mismo PDF conserva archivo_id');
    check(documentos_actualizar($pdo, 1, $values, $make(pdf_incremental()), 1), 'reemplazo válido');
    $replaced = documentos_obtener($pdo, 1);
    $newId = (int) $replaced['archivo_id'];
    check((int) $replaced['id'] === 1 && $newId !== $oldId && is_file($oldPath)
        && (int) $pdo->query('SELECT COUNT(*) FROM documentos')->fetchColumn() === 2, 'ID estable y PDF anterior compartido conservado');
    check(documentos_actualizar($pdo, 2, $values, $make(pdf_incremental()), 2), 'reutilización de otro PDF existente');
    check(!file_exists($oldPath) && (int) documentos_obtener($pdo, 2)['archivo_id'] === $newId, 'PDF anterior exclusivo limpiado después del commit');
    foreach (['no PDF', str_repeat('x', 10485761)] as $invalid) {
        try { documentos_actualizar($pdo, 1, $values, $make($invalid), 1); check(false, 'archivo inválido aceptado'); }
        catch (RuntimeException) { check((int) documentos_obtener($pdo, 1)['archivo_id'] === $newId, 'reemplazo inválido conserva asociación'); }
    }
    $pdo->failUpdate = true;
    $count = count(glob($temporary . '/private/*.pdf'));
    try { documentos_actualizar($pdo, 1, $values, $make(pdf() . "\n"), 1); check(false, 'fallo actualización no simulado'); }
    catch (RuntimeException) { check(!$pdo->inTransaction() && (int) documentos_obtener($pdo, 1)['archivo_id'] === $newId
        && count(glob($temporary . '/private/*.pdf')) === $count, 'rollback limpia nuevo PDF y conserva anterior'); }
    $pdo->failUpdate = false;
    $pdo->failCommit = true;
    try { documentos_actualizar($pdo, 1, $edit, null, 1); check(false, 'commit debía fallar'); }
    catch (RuntimeException) { check(!$pdo->inTransaction() && documentos_obtener($pdo, 1)['titulo'] === $values['titulo'], 'commit fallido revierte metadatos'); }
    $pdo->failCommit = false;
    try { documentos_eliminar($pdo, 1, $editor); check(false, 'Editor eliminó'); }
    catch (RuntimeException) { check(documentos_obtener($pdo, 1) !== null && !$pdo->inTransaction(), 'Editor rechazado antes de transacción'); }
    check(documentos_eliminar($pdo, 1, $admin) && documentos_obtener($pdo, 2) !== null
        && (int) $pdo->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 1, 'eliminar documento compartido conserva PDF');
    check(documentos_eliminar($pdo, 2, $admin) && (int) $pdo->query('SELECT COUNT(*) FROM archivos')->fetchColumn() === 0,
        'eliminar documento exclusivo limpia archivo');
    try { documentos_eliminar($pdo, 999, $admin); check(false, 'inexistente eliminado'); }
    catch (RuntimeException) { check(!$pdo->inTransaction(), 'documento inexistente: rollback seguro'); }
    documentos_registrar($pdo, $values, $make(pdf()), 1);
    $id = (int) $pdo->query('SELECT id FROM documentos')->fetchColumn();
    $pdo->failCleanup = true;
    check(!documentos_eliminar($pdo, $id, $admin) && documentos_obtener($pdo, $id) === null,
        'limpieza fallida informa pendiente sin revertir eliminación confirmada');
    $pdo->failCleanup = false;
    documentos_registrar($pdo, $values, $make(pdf_incremental()), 1);
    $id = (int) $pdo->query('SELECT id FROM documentos')->fetchColumn();
    $pdo->failCleanup = true;
    check(!documentos_actualizar($pdo, $id, $edit, $make(pdf() . "\n\n"), 1)
        && documentos_obtener($pdo, $id)['titulo'] === $edit['titulo'], 'actualización confirmada con limpieza pendiente no se revierte');
    $pdo->failCleanup = false;
    $pdo->failUpdate = true;
    $pdo->failRollback = true;
    try { documentos_actualizar($pdo, $id, $edit, null, 1); check(false, 'rollback debía fallar'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'revisión administrativa'), 'recuperación incierta no afirma reversión'); }
    $pdo->failRollback = false;
    $pdo->rollBack();
    $pdo->stateErrorAfterUpdateFailure = true;
    $forced = $edit; $forced['orden'] = '17';
    try { documentos_actualizar($pdo, $id, $forced, null, 1); check(false, 'el estado debía fallar'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'revisión administrativa')
        && !str_contains($e->getMessage(), 'Detalle técnico'), 'Documentos controla fallo de estado durante recuperación'); }
    $pdo->failState = false;
    $pdo->stateErrorAfterUpdateFailure = false;
    if ($pdo->inTransaction()) $pdo->rollBack();

    // Integración de recepción, persistencia, publicación y descarga en SQLite/archivos aislados.
    require_once dirname(__DIR__) . '/includes/documents_public.php';
    foreach (['Administrador' => 1, 'Editor' => 2] as $role => $userId) {
        $policyDb = new EditDatabase();
        $requested = $values; $requested['visible'] = '1';
        documentos_registrar($policyDb, $requested, $make(pdf()), $userId);
        check((int) documentos_obtener($policyDb, 1)['visible'] === 0, $role . ': creación oculta aun con visible=1');
        check(\documentos_publicos_catalogo($policyDb, \documentos_publicos_filtros([]))['total'] === 0
            && \documentos_publicos_abrir($policyDb, 1) === null, $role . ': nuevo ausente del catálogo y descarga');
        documentos_actualizar($policyDb, 1, $requested, null, $userId);
        $download = \documentos_publicos_abrir($policyDb, 1);
        check($download !== null && stream_get_contents($download['stream']) === pdf(), $role . ': publicación explícita y descarga exacta');
        fclose($download['stream']);
        $before = documentos_obtener($policyDb, 1);
        try { documentos_actualizar($policyDb, 1, $requested, $make('no PDF'), $userId); check(false, 'reemplazo inválido'); }
        catch (RuntimeException) {
            check(documentos_obtener($policyDb, 1) === $before, $role . ': fallo de recepción conserva archivo y visibilidad');
        }
        $policyDb->failUpdate = true;
        try { documentos_actualizar($policyDb, 1, $requested, $make(pdf_incremental()), $userId); check(false, 'UPDATE debía fallar'); }
        catch (RuntimeException) {
            check(documentos_obtener($policyDb, 1) === $before && !$policyDb->inTransaction(), $role . ': fallo transaccional no oculta ni sustituye');
        }
        $policyDb->failUpdate = false;
        documentos_actualizar($policyDb, 1, $requested, $make(pdf()), $userId);
        check((int) documentos_obtener($policyDb, 1)['visible'] === 0
            && (int) documentos_obtener($policyDb, 1)['archivo_id'] === (int) $before['archivo_id'], $role . ': reemplazo idéntico también oculta y deduplica');
        documentos_actualizar($policyDb, 1, $requested, null, $userId);
        documentos_actualizar($policyDb, 1, $requested, $make(pdf_incremental()), $userId);
        check((int) documentos_obtener($policyDb, 1)['visible'] === 0
            && \documentos_publicos_abrir($policyDb, 1) === null, $role . ': reemplazo distinto vuelve a ocultar');
        documentos_actualizar($policyDb, 1, $requested, null, $userId);
        $download = \documentos_publicos_abrir($policyDb, 1);
        check($download !== null && hash('sha256', stream_get_contents($download['stream'])) === hash('sha256', pdf_incremental()), $role . ': republicación sirve el PDF nuevo íntegro');
        fclose($download['stream']);
    }

    // Renderizado del formulario real de edición, sin rutas ni required en el PDF opcional.
    $document = documentos_obtener($pdo, $id);
    $isEditing = true;
    $formAction = 'editar.php?id=' . $id;
    $errors = ['titulo' => 'Error'];
    $values['visible'] = '0';
    ob_start(); eval('namespace DocumentRepositoryTest; ?>' . file_get_contents(dirname(__DIR__) . '/admin/documentos/_formulario.php')); $html = ob_get_clean();
    check(str_contains($html, 'Reemplazar PDF (opcional)') && str_contains($html, 'se conservará el PDF actual')
        && !preg_match('/name="pdf"[^>]*required/', $html) && !str_contains($html, 'privados/documentos/')
        && !str_contains($html, 'value="1" checked'), 'formulario editar opcional, selección conservada y ruta oculta');
    $source = file_get_contents(dirname(__DIR__) . '/admin/documentos/index.php');
    $template = substr($source, strpos($source, '?>') + 2);
    $template = preg_replace('/<\?php require dirname\(__DIR__\).*$/m', '', $template);
    $documents = documentos_listar($pdo);
    $message = null;
    foreach (['Editor', 'Administrador'] as $role) {
        $user = ['rol' => $role];
        ob_start(); eval('namespace DocumentRepositoryTest; ?>' . $template); $html = ob_get_clean();
        check(str_contains($html, 'Editar') && str_contains($html, 'data-document-delete') === ($role === 'Administrador'), 'acciones reales del listado para ' . $role);
    }
} finally {
    foreach (glob($temporary . '/private/*') ?: [] as $path) unlink($path);
    if (is_dir($temporary . '/private')) rmdir($temporary . '/private');
    foreach (glob($temporary . '/*') ?: [] as $path) if (is_file($path)) unlink($path);
    rmdir($temporary);
    putenv($previousStorage === false ? 'DOCUMENT_STORAGE_DIR' : 'DOCUMENT_STORAGE_DIR=' . $previousStorage);
    check(!file_exists($temporary), 'temporales de edición eliminados');
}
