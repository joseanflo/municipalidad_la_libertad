<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Método no permitido.');
}
$values = ['titulo' => '', 'descripcion' => '', 'categoria' => '', 'orden' => '0', 'visible' => '0'];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }
    [$values, $errors] = documentos_validar_datos($_POST);
    $file = $_FILES['pdf'] ?? null;
    $pdfValidation = admin_documento_validar_subida($file);
    if ($pdfValidation['error'] !== null) $errors['pdf'] = $pdfValidation['error'];
    if ($errors === []) {
        try {
            documentos_registrar($pdo, $values, $file, (int) $user['id']);
            admin_sesion_guardar('documentos_mensaje', 'El documento se registró como oculto. Revísalo antes de hacerlo visible desde Editar.');
            header('Location: index.php', true, 303);
            exit;
        } catch (RuntimeException $exception) {
            // El servicio expone mensajes seguros; no mostrar la excepción previa de PDO.
            $errors['form'] = $exception->getMessage();
        } catch (Throwable) {
            $errors['form'] = 'No se pudo completar el registro del documento. Intenta nuevamente más tarde.';
        }
    }
}
$pageTitle = 'Registrar documento';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="document-form-title">
    <div class="content-toolbar"><div><p class="eyebrow">Gestión del portal</p><h1 id="document-form-title">Registrar documento</h1></div></div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
