<?php
declare(strict_types=1);
$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'tramites';
require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once __DIR__ . '/functions.php';
try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) { http_response_code(503); exit('Servicio temporalmente no disponible.'); }
try { tramites_exigir_rol($user); }
catch (DomainException) { http_response_code(403); exit('No tienes permisos para gestionar trámites.'); }
define('ADMIN_TRAMITES_AUTHENTICATED', true);

function tramites_metodo(array $allowed): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed)); http_response_code(405); exit('Método no permitido.');
    }
}
function tramites_csrf(): void
{
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) { http_response_code(400); exit('Solicitud no válida.'); }
}
function tramites_id(mixed $value, int $status = 400): int
{
    $id = (is_string($value) || is_int($value)) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
    if ($id === false) { http_response_code($status); exit('No se encontró el trámite solicitado.'); }
    return $id;
}
function tramites_redirigir(string $message): never
{
    admin_sesion_guardar('tramites_mensaje', $message);
    header('Location: index.php', true, 303); exit;
}
