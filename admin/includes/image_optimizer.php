<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/image_paths.php';

class ImageOptimizerUnavailable extends RuntimeException {}
class ImageOptimizerResourceLimit extends RuntimeException {}
class ImageOptimizerFailure extends RuntimeException {}
class ImageOptimizerUnsupported extends RuntimeException {}

function admin_imagen_optimizador_comprobar(): void
{
    if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromjpeg')
        || !function_exists('imagecreatefrompng') || !function_exists('imagecreatefromwebp')
        || !function_exists('exif_read_data') || !defined('IMG_WEBP_LOSSLESS')) {
        throw new ImageOptimizerUnavailable('El optimizador requiere GD con JPEG, PNG y WebP, y EXIF.');
    }
    $info = gd_info();
    if (empty($info['JPEG Support']) || empty($info['PNG Support']) || empty($info['WebP Support'])) {
        throw new ImageOptimizerUnavailable('El soporte de formatos GD está incompleto.');
    }
}

/** Parse animation chunks, not arbitrary string matches inside compressed pixels. */
function admin_imagen_es_animada(string $path, string $mime): bool
{
    if ($mime === 'image/jpeg') return false;
    $stream = @fopen($path, 'rb');
    if (!$stream) throw new ImageOptimizerFailure('No se pudo inspeccionar la imagen.');
    try {
        $size = filesize($path);
        $offset = $mime === 'image/png' ? 8 : 12;
        while ($offset + 8 <= $size) {
            if (fseek($stream, $offset) !== 0) throw new ImageOptimizerFailure('Imagen truncada.');
            $chunk = fread($stream, 8);
            if (strlen($chunk) !== 8) throw new ImageOptimizerFailure('Imagen truncada.');
            if ($mime === 'image/png') {
                $length = unpack('N', substr($chunk, 0, 4))[1]; $kind = substr($chunk, 4, 4);
                if ($length > $size - $offset - 12) throw new ImageOptimizerFailure('PNG truncado.');
                if ($kind === 'acTL') return true;
                $offset += $length + 12;
            } else {
                $kind = substr($chunk, 0, 4); $length = unpack('V', substr($chunk, 4, 4))[1];
                if ($length > $size - $offset - 8) throw new ImageOptimizerFailure('WebP truncado.');
                if ($kind === 'ANIM' || $kind === 'ANMF') return true;
                if ($kind === 'VP8X' && $length >= 1 && (ord(fread($stream, 1)) & 2)) return true;
                $offset += 8 + $length + ($length % 2);
            }
        }
        return false;
    } finally { fclose($stream); }
}

function admin_imagen_presupuesto(int $width, int $height): void
{
    if ($width < 1 || $height < 1 || max($width, $height) > 32768 || $width * $height > 40000000) {
        throw new ImageOptimizerResourceLimit('La imagen supera las dimensiones de procesamiento.');
    }
    $value = trim((string) ini_get('memory_limit'));
    $limit = $value === '-1' ? PHP_INT_MAX : (int) $value * match (strtolower(substr($value, -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
    // Conservative allowance for decoded source, EXIF rotation, target and verification buffers.
    $needed = $width * $height * 24 + 16 * 1024 * 1024;
    if ($needed > $limit - memory_get_usage(true)) throw new ImageOptimizerResourceLimit('Memoria insuficiente para procesar esta imagen con seguridad.');
}

function admin_imagen_orientar(GdImage $image, int $orientation): GdImage
{
    $angle = match ($orientation) { 3 => 180, 5, 6 => -90, 7, 8 => 90, default => 0 };
    if ($angle !== 0) {
        $rotated = imagerotate($image, $angle, 0);
        if (!$rotated) throw new ImageOptimizerFailure('No se pudo corregir la orientación.');
        imagedestroy($image); $image = $rotated;
    }
    if (in_array($orientation, [2, 5, 7], true) && !imageflip($image, IMG_FLIP_HORIZONTAL)) throw new ImageOptimizerFailure('No se pudo reflejar la imagen.');
    if ($orientation === 4 && !imageflip($image, IMG_FLIP_VERTICAL)) throw new ImageOptimizerFailure('No se pudo reflejar la imagen.');
    return $image;
}

/** New upload only. Every created path is registered before writes, for rollback. */
function admin_imagen_generar_variantes(string $source, array &$storedPaths): array
{
    admin_imagen_optimizador_comprobar();
    $canonical = realpath($source);
    if ($canonical === false || is_link($source)) throw new ImageOptimizerFailure('Fuente fuera del almacenamiento administrado.');
    $sourceRecord = ['ruta' => 'uploads/' . basename(dirname($canonical)) . '/' . basename($canonical), 'nombre_almacenado' => basename($canonical)];
    if (archivos_imagen_ruta_fisica_segura($sourceRecord) !== $canonical) throw new ImageOptimizerFailure('Fuente fuera del almacenamiento administrado.');
    $source = $canonical;
    $info = @getimagesize($source);
    if (!$info) throw new ImageOptimizerFailure('Contenido de imagen no válido.');
    if (!in_array($info['mime'] ?? '', ['image/jpeg','image/png','image/webp'], true)) throw new ImageOptimizerUnsupported('Solo se procesan JPEG, PNG y WebP estáticos.');
    $sourceSize = @filesize($source);
    if (!is_int($sourceSize) || $sourceSize < 1 || $sourceSize > 5 * 1024 * 1024) throw new ImageOptimizerFailure('Tamaño de fuente no válido.');
    admin_imagen_presupuesto($info[0], $info[1]);
    if (admin_imagen_es_animada($source, $info['mime'])) {
        throw new ImageOptimizerUnsupported('La optimización no admite imágenes animadas. Utiliza una imagen estática; no se convertirá la animación en una sola fotografía.');
    }
    $hash = hash_file('sha256', $source);
    $image = match ($info['mime']) { 'image/jpeg' => @imagecreatefromjpeg($source), 'image/png' => @imagecreatefrompng($source), default => @imagecreatefromwebp($source) };
    if (!$image) throw new ImageOptimizerFailure('La imagen no se pudo decodificar.');
    $variants = []; $createdWidths = [];
    static $requestStart = null;
    $requestStart ??= microtime(true);
    $seconds = (int) ini_get('max_execution_time');
    // Bound this upload pipeline even in a CLI process without an execution timeout.
    $budget = $seconds > 0 ? max(1, $seconds / 2) : 30;
    try {
        $orientation = 1;
        if ($info['mime'] === 'image/jpeg') {
            $exif = @exif_read_data($source, 'IFD0', true, false);
            $orientation = (int) ($exif['IFD0']['Orientation'] ?? 1);
            if ($orientation < 1 || $orientation > 8) throw new ImageOptimizerFailure('Orientación EXIF no válida.');
            $image = admin_imagen_orientar($image, $orientation);
        }
        foreach ([480, 960, 1600] as $profile) {
            if (microtime(true) - $requestStart > $budget) throw new ImageOptimizerResourceLimit('Tiempo de procesamiento de esta petición excedido.');
            $width = min($profile, imagesx($image));
            if (isset($createdWidths[$width])) continue;
            $createdWidths[$width] = true;
            $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
            // WebP's format limit applies to both dimensions.
            if ($height > 16383) throw new ImageOptimizerResourceLimit('Dimensiones WebP no admitidas.');
            $target = imagecreatetruecolor($width, $height);
            if (!$target) throw new ImageOptimizerFailure('No se pudo crear la variante.');
            try {
                imagealphablending($target, false); imagesavealpha($target, true);
                if (!imagecopyresampled($target, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image))) throw new ImageOptimizerFailure('No se pudo reducir la imagen.');
                $name = bin2hex(random_bytes(16)) . '.webp'; $path = dirname($source) . DIRECTORY_SEPARATOR . $name;
                $stream = @fopen($path, 'x+b');
                if (!$stream) throw new ImageOptimizerFailure('No se pudo reservar la variante.');
                $storedPaths[] = $path;
                try {
                    // A JPEG can also contain text/graphics: do not infer photographic content.
                    // Lossless WebP preserves the resampled pixels; discard results without a size benefit.
                    if (!imagewebp($target, $stream, IMG_WEBP_LOSSLESS) || !fflush($stream)) throw new ImageOptimizerFailure('No se pudo escribir la variante.');
                } finally { if (!fclose($stream)) throw new ImageOptimizerFailure('No se pudo cerrar la variante.'); }
                clearstatcache(true, $path); $size = filesize($path);
                if ($size < 1 || $size > 10 * 1024 * 1024) throw new ImageOptimizerFailure('Resultado de tamaño no válido.');
                $verified = @imagecreatefromwebp($path);
                if (!$verified) throw new ImageOptimizerFailure('No se pudo verificar la variante.');
                try {
                    if (imagesx($verified) !== $width || imagesy($verified) !== $height) throw new ImageOptimizerFailure('Dimensiones de variante incorrectas.');
                } finally { imagedestroy($verified); }
                if ($size >= $sourceSize && $orientation === 1) {
                    if (!unlink($path)) throw new ImageOptimizerFailure('No se pudo retirar una variante sin mejora.');
                    array_pop($storedPaths);
                    continue;
                }
                $variants[] = ['nombre' => $name, 'ancho' => $width, 'alto' => $height, 'tamano' => $size, 'hash' => hash_file('sha256', $path), 'perfil' => $profile];
            } finally { imagedestroy($target); }
        }
        if (!hash_equals($hash, hash_file('sha256', $source))) throw new ImageOptimizerFailure('La fuente cambió durante el procesamiento.');
        return $variants;
    } finally { imagedestroy($image); }
}
