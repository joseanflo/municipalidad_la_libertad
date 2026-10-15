<?php
declare(strict_types=1);
require_once __DIR__ . '/contact_mailer.php';
require_once __DIR__ . '/contact_rate_limit.php';

function contacto_validar(array $post): array
{
    $data = [];
    foreach (['nombre' => [2,150], 'correo' => [3,190], 'asunto' => [3,200], 'mensaje' => [10,5000]] as $key => [$min,$max]) {
        $value = $post[$key] ?? null;
        if (!is_string($value) || strlen($value) > $max * 4 || preg_match('//u', $value) !== 1) throw new InvalidArgumentException('Revise los campos y sus longitudes.');
        // Validar antes de trim para no ocultar intentos de inyección de cabeceras.
        $pattern = $key === 'mensaje' ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/';
        if (preg_match($pattern, $value)) throw new InvalidArgumentException('Los campos contienen caracteres no permitidos.');
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        $length = preg_match_all('/./us', $value);
        if ($length < $min || $length > $max) throw new InvalidArgumentException('Revise los campos y sus longitudes.');
        $data[$key] = $value;
    }
    if (strlen($data['correo']) > 190 || !filter_var($data['correo'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Ingrese un correo electrónico válido.');
    return $data;
}

function contacto_procesar(array $post, array $issued, string $directory, string $ip, string $session, int $now, ?callable $transport = null): array
{
    try {
        contacto_mail_config();
        $token = $post['csrf'] ?? null;
        if (!is_string($token) || !is_string($issued['token'] ?? null) || !hash_equals($issued['token'], $token)
            || !is_int($issued['time'] ?? null) || $now - $issued['time'] > 3600 || $now < $issued['time']) {
            return ['error', 'El formulario venció o no es válido. Recargue la página e inténtelo nuevamente.'];
        }
        if (!isset($post['sitio_web']) || !is_string($post['sitio_web']) || $post['sitio_web'] !== '' || $now - $issued['time'] < 3) {
            return ['error', 'No se pudo validar el envío. Espere unos segundos e inténtelo nuevamente.'];
        }
        try { $data = contacto_validar($post); }
        catch (InvalidArgumentException $e) { return ['error', $e->getMessage()]; }
        $reservation = contacto_reservar($directory, $ip, $session, $token, $now);
        if ($reservation === 'duplicate') return ['error', 'Este envío ya fue procesado. No se volvió a enviar.'];
        if ($reservation === 'limited') return ['error', 'Se alcanzó el límite temporal de envíos. Inténtelo más tarde.'];
        $result = ($transport ?? 'contacto_transporte_simulado')(contacto_sobre($data));
        if ($result !== 'accepted') return ['error', 'No se pudo confirmar la aceptación del mensaje. No se reintentará automáticamente.'];
        return ['success', 'Prueba aceptada: no se envió ningún correo real a la Municipalidad.'];
    } catch (Throwable) {
        return ['error', 'El servicio no está disponible o no pudo confirmar el envío. No se reintentará automáticamente.'];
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
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'POST') {
        try {
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 32768 || !empty($_FILES)) {
                $notice = ['error', 'El formulario supera el tamaño permitido o contiene archivos no admitidos.'];
            } else {
                $notice = contacto_procesar($_POST, $_SESSION['contact_issued'] ?? [], contacto_directorio_privado(), (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), session_id(), time());
            }
        } catch (Throwable) { $notice = ['error', 'El servicio no está disponible. Inténtelo más tarde.']; }
        $_SESSION['contact_notice'] = $notice;
        unset($_SESSION['contact_issued']);
        session_write_close();
        header('Location: contacto.php#contact-form-title', true, 303);
        exit;
    }
    if ($method !== 'GET') { header('Allow: GET, POST'); http_response_code(405); session_write_close(); exit; }
    $_SESSION['contact_issued'] = ['token' => bin2hex(random_bytes(32)), 'time' => time()];
    $issued = $_SESSION['contact_issued'];
    session_write_close();
    return [$issued, $notice];
}
