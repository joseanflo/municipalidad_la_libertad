<?php
declare(strict_types=1);

/** Explicit opt-in, shared by upload, presentation and lifecycle. Default: off. */
function archivos_variantes_activas(): bool
{
    return getenv('MUNICIPAL_IMAGE_VARIANTS') === '1';
}

/** Request-local metadata; no filesystem conversion or persistent cache. */
function archivos_variantes_presentacion(array $file, string $prefix): ?array
{
    if (!archivos_variantes_activas()) return null;
    static $cache = [];
    $key = $prefix . '|' . ($file['ruta'] ?? '') . '|' . ($file['nombre_almacenado'] ?? '');
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $pdo = obtener_conexion();
        $statement = $pdo->prepare(
            'SELECT v.ruta, v.nombre_almacenado, v.ancho, v.alto, v.mime_type, v.tamano_bytes '
            . 'FROM archivo_variantes v INNER JOIN archivos a ON a.id = v.archivo_id '
            . 'WHERE a.ruta = :ruta AND a.nombre_almacenado = :nombre AND v.version = 1 ORDER BY v.ancho'
        );
        $statement->execute(['ruta' => $file['ruta'], 'nombre' => $file['nombre_almacenado']]);
        $candidates = [];
        foreach ($statement->fetchAll() as $variant) {
            $path = archivos_imagen_ruta_fisica_segura($variant);
            $info = $path !== null && is_file($path) ? @getimagesize($path) : false;
            $details = archivos_imagen_describir_ruta($variant['ruta']);
            $sourceDetails = archivos_imagen_describir_ruta($file['ruta']);
            if (!$info || $details['modulo'] !== $sourceDetails['modulo'] || (int) $variant['ancho'] < 1 || (int) $variant['ancho'] > 1600
                || (int) $variant['ancho'] !== $info[0] || (int) $variant['alto'] !== $info[1]
                || $variant['mime_type'] !== 'image/webp' || $variant['mime_type'] !== ($info['mime'] ?? null) || @filesize($path) !== (int) $variant['tamano_bytes']) {
                throw new RuntimeException('Invalid derivative');
            }
            $variant['url'] = $prefix . 'uploads/' . $details['modulo'] . '/' . rawurlencode($details['nombre']);
            $candidates[] = $variant;
        }
        if ($candidates === []) return $cache[$key] = null; // Old files / sources without useful derivatives.
        $chosen = $candidates[array_key_last($candidates)];
        foreach ($candidates as $candidate) if ((int) $candidate['ancho'] >= 960) { $chosen = $candidate; break; }
        $chosen['srcset'] = implode(', ', array_map(static fn (array $v): string => $v['url'] . ' ' . (int) $v['ancho'] . 'w', $candidates));
        $GLOBALS['municipal_image_presentations'][$chosen['url']] = $chosen;
        return $cache[$key] = $chosen;
    } catch (Throwable) {
        // Keep the already validated original available, but never hide an active failure.
        error_log('[image-variants] Public resolver failed; validated original fallback. Check activation, schema and derivative integrity.');
        return $cache[$key] = null;
    }
}

function archivos_imagen_atributos_publicos(string $url, string $sizes): string
{
    $data = $GLOBALS['municipal_image_presentations'][$url] ?? null;
    if (!is_array($data)) return '';
    $escape = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return ' width="' . (int) $data['ancho'] . '" height="' . (int) $data['alto']
        . '" srcset="' . $escape($data['srcset']) . '" sizes="' . $escape($sizes) . '"';
}
