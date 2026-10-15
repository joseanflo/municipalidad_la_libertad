<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/contact_repository.php';
require_once __DIR__ . '/contact_rate_limit.php';

/** $issued solo guarda metadatos; nunca contenido, correo ni nombre del ciudadano. */
function contacto_procesar(array $post, array &$issued, string $directory, string $ip, string $session, int $now, ?callable $persist = null): array
{
    try {
        $token = $post['csrf'] ?? null;
        if (!is_string($token) || !is_string($issued['token'] ?? null) || !hash_equals($issued['token'], $token)
            || !is_int($issued['time'] ?? null) || $now - $issued['time'] > 3600 || $now < $issued['time']
            || !is_string($issued['key'] ?? null) || preg_match('/\A[a-f0-9]{64}\z/', $issued['key']) !== 1) {
            return ['error', 'El formulario venció o no es válido. Recargue la página e inténtelo nuevamente.'];
        }
        if (!isset($post['sitio_web']) || !is_string($post['sitio_web']) || $post['sitio_web'] !== '' || $now - $issued['time'] < 3) {
            return ['error', 'No se pudo validar el envío. Espere unos segundos e inténtelo nuevamente.'];
        }
        try { $data = contacto_validar($post); }
        catch (InvalidArgumentException $e) { return ['error', $e->getMessage()]; }
        $fingerprint = hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), $issued['key']);
        $accepted = ['success', 'Su mensaje fue recibido correctamente por la Municipalidad.'];
        // Solo reutilizar una confirmación obtenida tras persistencia satisfactoria en esta sesión.
        if (($issued['done'] ?? false) === true) {
            return is_string($issued['fingerprint'] ?? null) && hash_equals($issued['fingerprint'], $fingerprint)
                ? $accepted : ['error', 'Este formulario ya fue utilizado. Recargue la página para una nueva consulta.'];
        }
        // Cada intento de persistencia consume cuota, incluidos los reintentos tras un error.
        // La reserva antispam no equivale a recepción ni sustituye la clave única en MariaDB.
        $reservation = contacto_reservar($directory, $ip, $session, bin2hex(random_bytes(32)), $now);
        if ($reservation !== 'reserved') return ['error', 'Se alcanzó el límite temporal de envíos. Inténtelo más tarde.'];
        $result = $persist !== null ? $persist($data, $issued['key'])
            : contacto_repositorio_insertar(obtener_conexion(), $data, $issued['key']);
        if (!is_array($result) || !is_int($result['id'] ?? null) || $result['id'] < 1 || !is_bool($result['creado'] ?? null)) {
            throw new RuntimeException('Persistencia no confirmada.');
        }
        $issued['done'] = true;
        $issued['fingerprint'] = $fingerprint;
        return $accepted;
    } catch (Throwable) {
        return ['error', 'No se pudo confirmar la recepción de su mensaje. Inténtelo nuevamente con los mismos datos. No se reintentará automáticamente.'];
    }
}

function contacto_iniciar(): array
{
    if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('Sesión pública no disponible.');
    session_name('municipal_contacto');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
    if (!@session_start()) throw new RuntimeException('Sesión no disponible.');
    header('Cache-Control: no-store');
    header('Referrer-Policy: same-origin');
    $notice = $_SESSION['contact_notice'] ?? null;
    unset($_SESSION['contact_notice']);
    $now = time();
    $_SESSION['contact_recent'] ??= [];
    foreach ($_SESSION['contact_recent'] as $token => $meta) {
        if ($now - ($meta['time'] ?? 0) > 3600) unset($_SESSION['contact_recent'][$token]);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        try {
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768 || !empty($_FILES)) {
                $notice = ['error', 'El formulario supera el tamaño permitido o contiene archivos no admitidos.'];
            } else {
                $token = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
                $slot = 'contact_issued';
                if (isset($_SESSION['contact_recent'][$token])) {
                    $issued =& $_SESSION['contact_recent'][$token];
                } else {
                    $_SESSION[$slot] ??= [];
                    $issued =& $_SESSION[$slot];
                }
                $notice = contacto_procesar($_POST, $issued, contacto_directorio_privado(), (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), session_id(), $now);
                unset($issued);
            }
        } catch (Throwable) { $notice = ['error', 'El servicio no está disponible. Inténtelo más tarde.']; }
        $_SESSION['contact_notice'] = $notice;
        // Conservar la clave tras error: una respuesta perdida nunca obliga a inventar otro envío.
        session_write_close();
        header('Location: contacto.php#contact-form-title', true, 303);
        exit;
    }
    if ($method !== 'GET') { header('Allow: GET, POST'); http_response_code(405); session_write_close(); exit; }
    $current = $_SESSION['contact_issued'] ?? [];
    if (!isset($current['token'], $current['time'], $current['key']) || $now - $current['time'] > 3600 || $now < $current['time'] || ($current['done'] ?? false)) {
        if (($current['done'] ?? false) && $now - $current['time'] <= 3600) $_SESSION['contact_recent'][$current['token']] = $current;
        while (count($_SESSION['contact_recent']) > 5) array_shift($_SESSION['contact_recent']);
        $_SESSION['contact_issued'] = ['token' => bin2hex(random_bytes(32)), 'time' => $now, 'key' => contacto_repositorio_clave()];
    }
    $issued = $_SESSION['contact_issued'];
    session_write_close();
    return [$issued, $notice];
}
