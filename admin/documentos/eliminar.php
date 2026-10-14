<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}
if (($user['rol'] ?? null) !== 'Administrador') {
    http_response_code(403);
    exit('No tienes permisos para eliminar documentos.');
}
if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud no válida.');
}
$documentId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($documentId === false) {
    http_response_code(400);
    exit('Solicitud no válida.');
}
try {
    $clean = documentos_eliminar($pdo, $documentId, $user);
    $message = $clean ? 'El documento fue eliminado correctamente.'
        : 'El documento fue eliminado de la base de datos, pero quedó una limpieza física pendiente de revisión.';
} catch (RuntimeException $exception) {
    $message = $exception->getMessage();
} catch (Throwable) {
    $message = 'No se pudo confirmar la eliminación del documento. Intenta nuevamente más tarde.';
}
admin_sesion_guardar('documentos_mensaje', $message);
header('Location: index.php', true, 303);
exit;
