<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'noticias';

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
    exit('No tienes permisos para gestionar noticias.');
}

define('ADMIN_NOTICIAS_AUTHENTICATED', true);

function noticias_redirigir_con_mensaje(string $mensaje): never
{
    admin_sesion_guardar('noticias_mensaje', $mensaje);
    header('Location: index.php', true, 303);
    exit;
}

function noticias_obtener_mensaje(): ?string
{
    $mensaje = admin_sesion_consumir('noticias_mensaje');

    return is_string($mensaje) ? $mensaje : null;
}

function noticias_imagen_redirigir(int $newsId, string $message, bool $isError = false): never
{
    admin_sesion_guardar('noticias_imagen_mensaje', [
        'texto' => $message,
        'error' => $isError,
    ]);
    header('Location: editar.php?id=' . $newsId, true, 303);
    exit;
}

function noticias_imagenes_validar_subidas(mixed $files): array
{
    return admin_imagenes_normalizar_subidas($files);
}

function noticias_imagenes_agregar(PDO $pdo, int $newsId, int $userId, array $uploads, array &$storedPaths): int
{
    $statement = $pdo->prepare(
        'SELECT archivo_id, es_principal, orden FROM archivos_noticias '
        . 'WHERE noticia_id = :noticia_id ORDER BY es_principal DESC, orden, archivo_id FOR UPDATE'
    );
    $statement->execute(['noticia_id' => $newsId]);
    $associations = $statement->fetchAll();

    $associatedFileIds = [];
    $principalFileId = null;
    $nextOrder = 0;
    foreach ($associations as $association) {
        $fileId = (int) $association['archivo_id'];
        $associatedFileIds[$fileId] = true;
        $nextOrder = max($nextOrder, (int) $association['orden'] + 1);
        if ($principalFileId === null && (int) $association['es_principal'] === 1) {
            $principalFileId = $fileId;
        }
    }

    if ($associations !== []) {
        if ($principalFileId === null) {
            $principalFileId = (int) $associations[0]['archivo_id'];
        }
        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 0 WHERE noticia_id = :noticia_id'
        );
        $statement->execute(['noticia_id' => $newsId]);
        $statement = $pdo->prepare(
            'UPDATE archivos_noticias SET es_principal = 1 '
            . 'WHERE noticia_id = :noticia_id AND archivo_id = :archivo_id'
        );
        $statement->execute(['noticia_id' => $newsId, 'archivo_id' => $principalFileId]);
    }

    $addedCount = 0;
    foreach ($uploads as $upload) {
        $statement = $pdo->prepare(
            'SELECT id, ruta, nombre_almacenado, mime_type FROM archivos '
            . 'WHERE hash_archivo = :hash FOR UPDATE'
        );
        $statement->execute(['hash' => $upload['hash']]);
        $existingFile = $statement->fetch();

        if (is_array($existingFile)) {
            $managedPath = admin_archivos_imagen_ruta_segura($existingFile);
            if (
                $existingFile['mime_type'] !== $upload['mime']
                || $managedPath === null
                || !is_file($managedPath)
                || is_link($managedPath)
            ) {
                throw new RuntimeException('No se pudo reutilizar el archivo existente con seguridad.');
            }
            $fileId = (int) $existingFile['id'];
        } else {
            $stored = admin_archivos_almacenar_nuevo($pdo, $upload, $userId, 'noticias');
            $storedPaths[] = $stored['path'];
            $fileId = $stored['id'];
        }

        if (isset($associatedFileIds[$fileId])) {
            continue;
        }

        $isPrincipal = $principalFileId === null ? 1 : 0;
        $statement = $pdo->prepare(
            'INSERT INTO archivos_noticias (archivo_id, noticia_id, es_principal, orden) '
            . 'VALUES (:archivo_id, :noticia_id, :es_principal, :orden)'
        );
        $statement->execute([
            'archivo_id' => $fileId,
            'noticia_id' => $newsId,
            'es_principal' => $isPrincipal,
            'orden' => $nextOrder,
        ]);

        $associatedFileIds[$fileId] = true;
        $principalFileId ??= $fileId;
        $nextOrder++;
        $addedCount++;
    }

    return $addedCount;
}

function noticias_imagenes_limpiar_subidas_revertidas(array $storedPaths): bool
{
    $cleanupSucceeded = true;
    foreach ($storedPaths as $storedPath) {
        if (!is_string($storedPath)) {
            $cleanupSucceeded = false;
            continue;
        }

        $safePath = admin_archivos_nueva_ruta_segura($storedPath);
        if ($safePath === null || !@unlink($safePath)) {
            $cleanupSucceeded = false;
        }
    }

    return $cleanupSucceeded;
}

function noticias_longitud(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function noticias_validar_fecha_publicacion(string $value): bool
{
    if ($value === '') {
        return true;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);

    return $date instanceof DateTimeImmutable && $date->format('Y-m-d\TH:i') === $value;
}

function noticias_fecha_publicacion_bd(string $value): ?string
{
    if ($value === '') {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);

    return $date instanceof DateTimeImmutable ? $date->format('Y-m-d H:i:s') : null;
}

function noticias_fecha_publicacion_formulario(mixed $value): string
{
    if (!is_string($value) || $value === '') {
        return '';
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

    return $date instanceof DateTimeImmutable ? $date->format('Y-m-d\TH:i') : '';
}

function noticias_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';

    $values = [
        'titulo' => $read('titulo'),
        'resumen' => $read('resumen'),
        'contenido' => is_string($source['contenido'] ?? null) ? trim($source['contenido']) : '',
        'fecha_publicacion' => $read('fecha_publicacion'),
        'orden' => $read('orden'),
    ];
    $errors = [];

    if ($values['titulo'] === '') {
        $errors['titulo'] = 'El título es obligatorio.';
    } elseif (noticias_longitud($values['titulo']) > 200) {
        $errors['titulo'] = 'El título no puede superar 200 caracteres.';
    }

    if (noticias_longitud($values['resumen']) > 500) {
        $errors['resumen'] = 'El resumen no puede superar 500 caracteres.';
    }

    if ($values['contenido'] === '') {
        $errors['contenido'] = 'El contenido es obligatorio.';
    }

    if (!noticias_validar_fecha_publicacion($values['fecha_publicacion'])) {
        $errors['fecha_publicacion'] = 'Indica una fecha y hora de publicación válidas.';
    }

    $order = filter_var($values['orden'], FILTER_VALIDATE_INT);
    if ($order === false || $order < -2147483648 || $order > 2147483647) {
        $errors['orden'] = 'El orden debe ser un número entero válido.';
    } else {
        $values['orden'] = (string) $order;
    }

    return [$values, $errors];
}

function noticias_generar_slug(PDO $pdo, string $titulo, ?int $excludeId = null): string
{
    $transliterated = function_exists('iconv')
        ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)
        : false;
    $source = strtolower(is_string($transliterated) ? $transliterated : $titulo);
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $source), '-');
    $base = substr($base !== '' ? $base : 'noticia', 0, 220);
    $base = rtrim($base, '-') ?: 'noticia';

    for ($suffix = 1; ; $suffix++) {
        $ending = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($base, 0, 220 - strlen($ending)) . $ending;
        $sql = 'SELECT id FROM noticias WHERE slug = :slug';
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

function noticias_valor_bd(string $value): ?string
{
    return $value === '' ? null : $value;
}