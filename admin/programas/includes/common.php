<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'programas';

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/image_repository.php';

try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

if (!in_array($user['rol'] ?? null, ['Administrador', 'Editor'], true)) {
    http_response_code(403);
    exit('No tienes permisos para gestionar programas.');
}

define('ADMIN_PROGRAMAS_AUTHENTICATED', true);

function programas_redirigir_con_mensaje(string $mensaje): never
{
    admin_sesion_guardar('programas_mensaje', $mensaje);
    header('Location: index.php', true, 303);
    exit;
}

function programas_obtener_mensaje(): ?string
{
    $mensaje = admin_sesion_consumir('programas_mensaje');

    return is_string($mensaje) ? $mensaje : null;
}

function programas_longitud(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function programas_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';

    $values = [
        'titulo' => $read('titulo'),
        'resumen' => $read('resumen'),
        'descripcion' => $read('descripcion'),
        'orden' => $read('orden'),
    ];
    $errors = [];

    if ($values['titulo'] === '') {
        $errors['titulo'] = 'El título es obligatorio.';
    } elseif (programas_longitud($values['titulo']) > 200) {
        $errors['titulo'] = 'El título no puede superar 200 caracteres.';
    }

    if (programas_longitud($values['resumen']) > 500) {
        $errors['resumen'] = 'El resumen no puede superar 500 caracteres.';
    }

    if ($values['resumen'] === '' && $values['descripcion'] === '') {
        $errors['contenido_minimo'] = 'Completa al menos uno de estos campos: Resumen o Descripción.';
    }

    $order = filter_var($values['orden'], FILTER_VALIDATE_INT);
    if ($order === false || $order < -2147483648 || $order > 2147483647) {
        $errors['orden'] = 'El orden debe ser un número entero válido.';
    } else {
        $values['orden'] = (string) $order;
    }

    return [$values, $errors];
}

function programas_generar_slug(PDO $pdo, string $titulo, ?int $excludeId = null): string
{
    $transliterated = function_exists('iconv')
        ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)
        : false;
    $source = strtolower(is_string($transliterated) ? $transliterated : $titulo);
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $source), '-');
    $base = substr($base !== '' ? $base : 'programa', 0, 220);
    $base = rtrim($base, '-') ?: 'programa';

    for ($suffix = 1; ; $suffix++) {
        $ending = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($base, 0, 220 - strlen($ending)) . $ending;
        $sql = 'SELECT id FROM programas WHERE slug = :slug';
        $parameters = ['slug' => $candidate];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $excludeId;
        }

        $statement = $pdo->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);
        if ($statement->fetch() === false) {
            return $candidate;
        }
    }
}

function programas_valor_bd(string $value): ?string
{
    return $value === '' ? null : $value;
}