<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Método no permitido.');
}
$documentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($documentId === false) {
    http_response_code(404);
    exit('No se encontró el documento solicitado.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !admin_validar_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud no válida.');
}
try {
    $document = documentos_obtener($pdo, $documentId);
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el documento. Intenta nuevamente más tarde.');
}
if ($document === null) {
    http_response_code(404);
    exit('No se encontró el documento solicitado.');
}
$values = ['titulo' => (string) $document['titulo'], 'descripcion' => (string) ($document['descripcion'] ?? ''),
    'categoria' => (string) $document['categoria'], 'orden' => (string) $document['orden'],
    'visible' => (int) $document['visible'] === 1 ? '1' : '0'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$values, $errors] = documentos_validar_datos($_POST);
    $file = $_FILES['pdf'] ?? null;
    if (documentos_pdf_reemplazo($file)) {
        $validation = admin_documento_validar_subida($file);
        if ($validation['error'] !== null) $errors['pdf'] = $validation['error'];
    }
    if ($errors === []) {
        try {
            $clean = documentos_actualizar($pdo, $documentId, $values, $file, (int) $user['id'], $changed);
            admin_sesion_guardar('documentos_mensaje', !$changed ? 'No se detectaron cambios.' : ($clean ? (documentos_pdf_reemplazo($file) ? 'El PDF se reemplazó y el documento quedó oculto. Revísalo antes de hacerlo visible desde Editar.' : 'El documento se actualizó correctamente.')
                : 'El documento se actualizó en la base de datos, pero quedó una limpieza física pendiente de revisión.'));
            header('Location: index.php', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            $errors['form'] = $exception->getMessage();
        } catch (Throwable) {
            $errors['form'] = 'No se pudo confirmar la actualización. Intenta nuevamente más tarde.';
        }
    }
}
$isEditing = true;
$formAction = 'editar.php?id=' . $documentId;
$pageTitle = 'Editar documento';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="document-edit-title">
    <div class="content-toolbar"><div><p class="eyebrow">Gestión del portal</p><h1 id="document-edit-title">Editar documento</h1></div></div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
