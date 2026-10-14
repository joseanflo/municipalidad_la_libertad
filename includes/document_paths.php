<?php

declare(strict_types=1);

/** PDF privados: nunca convertir estas rutas lógicas en enlaces públicos. */
function documentos_directorio_privado(bool $create = false): string
{
    $project = realpath(dirname(__DIR__));
    $public = realpath($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2));
    $configured = getenv('DOCUMENT_STORAGE_DIR');
    $directory = $configured !== false && $configured !== ''
        ? $configured
        : dirname(__DIR__, 3) . '/private/municipalidad_la_libertad/documentos';
    $directory = str_replace('\\', '/', $directory);
    if ($project === false || $public === false
        || preg_match('~\A(?:[A-Za-z]:/|/)[^\x00-\x1f]*\z~', $directory) !== 1
        || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $directory) === 1) {
        throw new RuntimeException('La ubicación privada de documentos no es válida.');
    }
    // Comprobar también los antecesores existentes antes de crear directorios.
    $probe = rtrim($directory, '/');
    while (!is_dir($probe)) {
        if (file_exists($probe) || is_link($probe)) {
            throw new RuntimeException('La ubicación privada de documentos no es válida.');
        }
        $parent = dirname($probe);
        if ($parent === $probe) {
            throw new RuntimeException('La ubicación privada de documentos no es válida.');
        }
        $probe = $parent;
    }
    $cursor = $probe;
    while (dirname($cursor) !== $cursor) {
        if (is_link($cursor)) {
            throw new RuntimeException('La ubicación privada de documentos no es válida.');
        }
        $cursor = dirname($cursor);
    }
    $realProbe = realpath($probe);
    $expected = rtrim(str_replace('\\', '/', (string) $realProbe), '/')
        . substr(rtrim($directory, '/'), strlen(rtrim(str_replace('\\', '/', $probe), '/')));
    foreach ([$project, $public] as $forbidden) {
        $base = strtolower(rtrim(str_replace('\\', '/', $forbidden), '/'));
        $candidate = strtolower($expected);
        if ($candidate === $base || str_starts_with($candidate, $base . '/')) {
            throw new RuntimeException('Los documentos deben almacenarse fuera del directorio público.');
        }
    }
    if ($create && !is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo preparar el almacenamiento privado.');
    }
    $real = realpath($directory);
    if ($real === false || is_link($directory)
        || strcasecmp(str_replace('\\', '/', $real), $expected) !== 0) {
        throw new RuntimeException('El almacenamiento privado no está disponible.');
    }
    return $real;
}

function documentos_archivo_ruta_segura(array $file): ?string
{
    $route = $file['ruta'] ?? null;
    if (!is_string($route)
        || preg_match('~\Aprivados/documentos/([a-f0-9]{32}\.pdf)\z~', $route, $match) !== 1
        || ($file['nombre_almacenado'] ?? null) !== $match[1]) {
        return null;
    }
    try {
        $directory = documentos_directorio_privado();
    } catch (Throwable) {
        return null;
    }
    $path = $directory . DIRECTORY_SEPARATOR . $match[1];
    if (is_link($path)) {
        return null;
    }
    $real = realpath($path);
    return $real !== false && is_file($real) && dirname($real) === $directory ? $real : null;
}
