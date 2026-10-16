<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once __DIR__ . '/auth_policy.php';

function admin_iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('MUNI_ADMIN_SESSID');

    $https = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!@session_start()) {
        http_response_code(503);
        exit('Servicio temporalmente no disponible.');
    }
}

function admin_token_csrf(): string
{
    if (!isset($_SESSION['admin_csrf_token'])) {
        $closeAfterWrite = session_status() !== PHP_SESSION_ACTIVE;
        if ($closeAfterWrite) {
            admin_iniciar_sesion();
        }

        if (!isset($_SESSION['admin_csrf_token'])) {
            $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
        }

        if ($closeAfterWrite) {
            session_write_close();
        }
    }

    return $_SESSION['admin_csrf_token'];
}

function admin_cerrar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

function admin_sesion_guardar(string $key, mixed $value): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        admin_iniciar_sesion();
    }

    $_SESSION[$key] = $value;
    admin_cerrar_sesion();
}

function admin_sesion_consumir(string $key): mixed
{
    if (!array_key_exists($key, $_SESSION ?? [])) {
        return null;
    }

    $closeAfterRead = session_status() !== PHP_SESSION_ACTIVE;
    if ($closeAfterRead) {
        admin_iniciar_sesion();
    }

    $value = $_SESSION[$key] ?? null;
    unset($_SESSION[$key]);

    if ($closeAfterRead) {
        admin_cerrar_sesion();
    }

    return $value;
}

function admin_validar_csrf(mixed $token): bool
{
    return is_string($token)
        && isset($_SESSION['admin_csrf_token'])
        && is_string($_SESSION['admin_csrf_token'])
        && hash_equals($_SESSION['admin_csrf_token'], $token);
}

function admin_escapar(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_destruir_sesion(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
    session_destroy();
}

function admin_exigir_usuario(PDO $pdo, bool $actividadHumana = true): array
{
    admin_iniciar_sesion();

    $userId = $_SESSION['admin_user_id'] ?? null;
    if (!is_int($userId) || $userId < 1) {
        header('Location: ' . (string) ($GLOBALS['adminBasePath'] ?? '') . 'login.php', true, 303);
        exit;
    }

    $now = time();
    if (!admin_auth_tiempo_valido($_SESSION, $now)) {
        admin_destruir_sesion();
        header('Location: ' . (string) ($GLOBALS['adminBasePath'] ?? '') . 'login.php', true, 303);
        exit;
    }

    try {
        $statement = $pdo->prepare(
            'SELECT u.id, u.nombre, u.correo, u.auth_version, r.nombre AS rol '
            . 'FROM usuarios u INNER JOIN roles r ON r.id = u.rol_id '
            . 'WHERE u.id = :id AND u.estado = :estado LIMIT 1'
        );
        $statement->execute(['id' => $userId, 'estado' => 'activo']);
        $user = $statement->fetch();
    } catch (Throwable) {
        http_response_code(503);
        exit('Servicio temporalmente no disponible.');
    }

    if (!is_array($user) || admin_auth_version($user['auth_version'] ?? null) === null
        || admin_auth_version($user['auth_version']) !== admin_auth_version($_SESSION['admin_auth_version'])) {
        admin_destruir_sesion();
        header('Location: ' . (string) ($GLOBALS['adminBasePath'] ?? '') . 'login.php', true, 303);
        exit;
    }

    if ($actividadHumana) $_SESSION['admin_last_human_at'] = $now;
    admin_token_csrf();
    admin_cerrar_sesion();

    return $user;
}

admin_iniciar_sesion();
