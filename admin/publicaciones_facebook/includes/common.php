<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'facebook';

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 3) . '/includes/facebook_urls.php';

try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

if (!in_array($user['rol'] ?? null, ['Administrador', 'Editor'], true)) {
    http_response_code(403);
    exit('No tienes permisos para gestionar publicaciones de Facebook.');
}

define('ADMIN_FACEBOOK_AUTHENTICATED', true);

function publicaciones_facebook_secciones_disponibles(): array
{
    return [
        'inicio' => 'Inicio',
        'noticias' => 'Noticias',
        'omm' => 'OMM',
    ];
}

function publicaciones_facebook_redirigir_con_mensaje(string $mensaje): never
{
    admin_sesion_guardar('publicaciones_facebook_mensaje', $mensaje);
    header('Location: index.php', true, 303);
    exit;
}

function publicaciones_facebook_obtener_mensaje(): ?string
{
    $mensaje = admin_sesion_consumir('publicaciones_facebook_mensaje');

    return is_string($mensaje) ? $mensaje : null;
}

function publicaciones_facebook_query_tiene_valor(array $query, string $key): bool
{
    return is_string($query[$key] ?? null) && trim($query[$key]) !== '';
}

function publicaciones_facebook_es_conflicto_url(Throwable $exception): bool
{
    return $exception instanceof PDOException
        && (int) ($exception->errorInfo[1] ?? 0) === 1062
        && str_contains((string) ($exception->errorInfo[2] ?? ''), 'uk_publicaciones_facebook_url');
}

function publicaciones_facebook_es_url_publicacion_valida(string $url): bool
{
    return facebook_url_normalizar($url) !== null;
}

function publicaciones_facebook_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';

    $values = [
        'url_publicacion' => $read('url_publicacion'),
        'titulo_descripcion' => $read('titulo_descripcion'),
        'orden' => $read('orden'),
        'visible' => '0',
        'secciones' => [],
    ];
    $errors = [];

    if ($values['url_publicacion'] === '') {
        $errors['url_publicacion'] = 'La URL de la publicación es obligatoria.';
    } elseif (!publicaciones_facebook_es_url_publicacion_valida($values['url_publicacion'])) {
        $errors['url_publicacion'] = 'Ingresa una URL HTTPS válida de una publicación pública de Facebook.';
    }

    if (function_exists('mb_strlen')
        ? mb_strlen($values['titulo_descripcion'], 'UTF-8') > 500
        : strlen($values['titulo_descripcion']) > 500
    ) {
        $errors['titulo_descripcion'] = 'El título o descripción no puede superar 500 caracteres.';
    }

    $order = filter_var($values['orden'], FILTER_VALIDATE_INT);
    if ($order === false || $order < -2147483648 || $order > 2147483647) {
        $errors['orden'] = 'El orden debe ser un número entero válido.';
    } else {
        $values['orden'] = (string) $order;
    }

    $visible = $source['visible'] ?? '0';
    if (!is_string($visible) || !in_array($visible, ['0', '1'], true)) {
        $errors['visible'] = 'La visibilidad seleccionada no es válida.';
    } else {
        $values['visible'] = $visible;
    }

    $availableSections = publicaciones_facebook_secciones_disponibles();
    $submittedSections = $source['secciones'] ?? [];
    if (!is_array($submittedSections)) {
        $errors['secciones'] = 'Selecciona ubicaciones válidas.';
    } else {
        foreach ($submittedSections as $section) {
            if (!is_string($section) || !array_key_exists($section, $availableSections)) {
                $errors['secciones'] = 'Una de las ubicaciones seleccionadas no es válida.';
                break;
            }
            if (!in_array($section, $values['secciones'], true)) {
                $values['secciones'][] = $section;
            }
        }

        if ($values['secciones'] === [] && !isset($errors['secciones'])) {
            $errors['secciones'] = 'Selecciona al menos una ubicación.';
        }
    }

    return [$values, $errors];
}