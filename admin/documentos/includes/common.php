<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'documentos';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once __DIR__ . '/functions.php';
try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}
if (!in_array($user['rol'] ?? null, ['Administrador', 'Editor'], true)) {
    http_response_code(403);
    exit('No tienes permisos para gestionar documentos.');
}
define('ADMIN_DOCUMENTOS_AUTHENTICATED', true);
