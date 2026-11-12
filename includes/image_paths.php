<?php

declare(strict_types=1);

require_once __DIR__ . '/image_variants.php';

function archivos_imagen_describir_ruta(mixed $ruta): ?array
{
    if (
        !is_string($ruta)
        || preg_match('#\Auploads/(proyectos|programas|noticias)/([a-f0-9]{32}\.(?:jpg|png|webp))\z#', $ruta, $matches) !== 1
    ) {
        return null;
    }

    return ['modulo' => $matches[1], 'nombre' => $matches[2]];
}

function archivos_imagen_ruta_fisica_segura(array $archivo): ?string
{
    $details = archivos_imagen_describir_ruta($archivo['ruta'] ?? null);
    if (
        $details === null
        || !is_string($archivo['nombre_almacenado'] ?? null)
        || $archivo['nombre_almacenado'] !== $details['nombre']
    ) {
        return null;
    }

    $projectRoot = dirname(__DIR__);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . $details['modulo'];
    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    $realManagedDirectory = realpath($managedDirectory);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || $realManagedDirectory === false
        || is_link($uploadsDirectory)
        || is_link($managedDirectory)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
        || strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . $details['modulo']) !== 0
    ) {
        return null;
    }

    $path = $realManagedDirectory . DIRECTORY_SEPARATOR . $details['nombre'];
    if (is_link($path)) {
        return null;
    }

    $realPath = realpath($path);
    if ($realPath === false) {
        return file_exists($path) ? null : $path;
    }

    return is_file($realPath)
        && strcasecmp(dirname($realPath), $realManagedDirectory) === 0
        ? $realPath
        : null;
}

function archivos_imagen_url_segura(array $archivo, string $relativePrefix): ?string
{
    $path = archivos_imagen_ruta_fisica_segura($archivo);
    $details = archivos_imagen_describir_ruta($archivo['ruta'] ?? null);
    if ($path === null || $details === null || !is_file($path) || is_link($path)) {
        return null;
    }

    $variant = archivos_variantes_presentacion($archivo, $relativePrefix);
    return $variant['url'] ?? ($relativePrefix . 'uploads/' . $details['modulo'] . '/' . rawurlencode($details['nombre']));
}
