<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$auth = file_get_contents($root . '/admin/includes/auth.php');
$csrf = substr($auth, strpos($auth, 'function admin_validar_csrf('));
$csrf = substr($csrf, 0, strpos($csrf, 'function admin_escapar('));
$cases = [
    ['eliminar.php', 'POST', 'Editor', 'valid-token', '1', 403],
    ['eliminar.php', 'GET', 'Administrador', 'valid-token', '1', 405],
    ['eliminar.php', 'POST', 'Administrador', 'invalid-token', '1', 400],
    ['eliminar.php', 'POST', 'Administrador', 'valid-token', 'invalid', 400],
    ['editar.php', 'POST', 'Editor', 'invalid-token', '1', 400],
    ['editar.php', 'GET', 'Administrador', 'valid-token', 'invalid', 404],
];
foreach ($cases as [$route, $method, $role, $token, $id, $expected]) {
    $source = file_get_contents($root . '/admin/documentos/' . $route);
    $source = str_replace("require_once __DIR__ . '/includes/common.php';", '', $source);
    $source = substr($source, strpos($source, 'if ('));
    $code = '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
        . '$user=["id"=>1,"rol"=>' . var_export($role, true) . '];'
        . '$_SESSION=["admin_csrf_token"=>"valid-token"];'
        . '$_POST=["csrf_token"=>' . var_export($token, true) . ',"id"=>' . var_export($id, true) . '];'
        . '$_GET=["id"=>' . var_export($id, true) . '];'
        . 'register_shutdown_function(function(){echo " STATUS=".http_response_code();});'
        . $csrf . $source;
    // Ejecutar el controlador real hasta el rechazo, sin bootstrap de PDO/sesiones.
    $process = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('No se pudo ejecutar la prueba de permisos.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || $errors !== '' || !str_contains($output, 'STATUS=' . $expected)) {
        throw new RuntimeException('Fallo de rechazo: ' . $route . ' ' . $role . ' ' . $output . $errors);
    }
    echo 'OK: controlador ' . $route . ' ' . $method . ' ' . $role . ' => ' . $expected . PHP_EOL;
}
