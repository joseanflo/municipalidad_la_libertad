<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'proyectos';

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
    exit('No tienes permisos para gestionar proyectos.');
}

define('ADMIN_PROYECTOS_AUTHENTICATED', true);

function proyectos_redirigir_con_mensaje(string $mensaje): never
{
    admin_sesion_guardar('proyectos_mensaje', $mensaje);
    header('Location: index.php', true, 303);
    exit;
}

function proyectos_obtener_mensaje(): ?string
{
    $mensaje = admin_sesion_consumir('proyectos_mensaje');

    return is_string($mensaje) ? $mensaje : null;
}

function proyectos_longitud(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function proyectos_validar_fecha(string $value): bool
{
    if ($value === '') {
        return true;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
}

function proyectos_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';

    $values = [
        'titulo' => $read('titulo'),
        'resumen' => $read('resumen'),
        'descripcion' => $read('descripcion'),
        'ubicacion' => $read('ubicacion'),
        'fecha_inicio' => $read('fecha_inicio'),
        'fecha_finalizacion' => $read('fecha_finalizacion'),
        'orden' => $read('orden'),
    ];
    $errors = [];

    if ($values['titulo'] === '') {
        $errors['titulo'] = 'El título es obligatorio.';
    } elseif (proyectos_longitud($values['titulo']) > 200) {
        $errors['titulo'] = 'El título no puede superar 200 caracteres.';
    }

    if (proyectos_longitud($values['resumen']) > 500) {
        $errors['resumen'] = 'El resumen no puede superar 500 caracteres.';
    }

    if ($values['resumen'] === '' && $values['descripcion'] === '') {
        $errors['contenido_minimo'] = 'Completa al menos uno de estos campos: Resumen o Descripción.';
    }

    if (proyectos_longitud($values['ubicacion']) > 255) {
        $errors['ubicacion'] = 'La ubicación no puede superar 255 caracteres.';
    }

    foreach (['fecha_inicio', 'fecha_finalizacion'] as $field) {
        if (!proyectos_validar_fecha($values[$field])) {
            $errors[$field] = 'Indica una fecha válida.';
        }
    }

    if (
        !isset($errors['fecha_inicio'])
        && !isset($errors['fecha_finalizacion'])
        && $values['fecha_inicio'] !== ''
        && $values['fecha_finalizacion'] !== ''
        && $values['fecha_finalizacion'] < $values['fecha_inicio']
    ) {
        $errors['fecha_finalizacion'] = 'La fecha final no puede preceder a la fecha de inicio.';
    }

    $order = filter_var($values['orden'], FILTER_VALIDATE_INT);
    if ($order === false || $order < -2147483648 || $order > 2147483647) {
        $errors['orden'] = 'El orden debe ser un número entero válido.';
    } else {
        $values['orden'] = (string) $order;
    }

    return [$values, $errors];
}

function proyectos_generar_slug(PDO $pdo, string $titulo, ?int $excludeId = null): string
{
    $transliterated = function_exists('iconv')
        ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)
        : false;
    $source = strtolower(is_string($transliterated) ? $transliterated : $titulo);
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $source), '-');
    $base = substr($base !== '' ? $base : 'proyecto', 0, 220);
    $base = rtrim($base, '-') ?: 'proyecto';

    for ($suffix = 1; ; $suffix++) {
        $ending = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($base, 0, 220 - strlen($ending)) . $ending;
        $sql = 'SELECT id FROM proyectos WHERE slug = :slug';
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

function proyectos_valor_bd(string $value): ?string
{
    return $value === '' ? null : $value;
}

function proyectos_nombre_imagen_administrada(?string $ruta): ?string
{
    $details = admin_archivos_imagen_describir_ruta($ruta);

    return $details['nombre'] ?? null;
}

function proyectos_archivo_ruta_segura(array $archivo): ?string
{
    return admin_archivos_imagen_ruta_segura($archivo);
}

function proyectos_archivo_tiene_referencias(PDO $pdo, int $fileId): bool
{
    return admin_archivos_tiene_referencias($pdo, $fileId);
}

function proyectos_archivo_preparar_limpieza(PDO $pdo, int $fileId): array
{
    return admin_archivos_preparar_limpieza($pdo, $fileId);
}

function proyectos_archivo_finalizar_limpieza(array $cleanup, bool $restore = false): bool
{
    return admin_archivos_finalizar_limpieza($cleanup, $restore);
}

function proyectos_archivo_nuevo_ruta_segura(string $path): ?string
{
    return admin_archivos_nueva_ruta_segura($path);
}