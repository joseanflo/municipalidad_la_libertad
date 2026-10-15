<?php
declare(strict_types=1);

function contacto_directorio_privado(): string
{
    $path = str_replace('\\', '/', getenv('CONTACT_STATE_DIR') ?: dirname(__DIR__, 3) . '/private/municipalidad_la_libertad/contacto');
    if (!preg_match('~^(?:[A-Za-z]:/|/)[^\x00-\x1f]*$~', $path)
        || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) throw new RuntimeException('Directorio privado inválido.');
    $probe = rtrim($path, '/');
    while (!file_exists($probe)) {
        if (is_link($probe) || dirname($probe) === $probe) throw new RuntimeException('Directorio inválido.');
        $probe = dirname($probe);
    }
    for ($cursor = $probe; dirname($cursor) !== $cursor; $cursor = dirname($cursor)) {
        if (is_link($cursor)) throw new RuntimeException('Enlace no permitido.');
    }
    $base = realpath($probe);
    if ($base === false || !is_dir($base)) throw new RuntimeException('Directorio inválido.');
    $candidate = str_replace('\\', '/', $base) . substr(rtrim($path, '/'), strlen($probe));
    foreach ([dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2)] as $public) {
        $root = realpath($public);
        if ($root === false) throw new RuntimeException('Raíz pública inválida.');
        $root = strtolower(rtrim(str_replace('\\', '/', $root), '/'));
        $lower = strtolower($candidate);
        if ($lower === $root || str_starts_with($lower, $root . '/')) throw new RuntimeException('Se requiere almacenamiento privado.');
    }
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('Almacenamiento no disponible.');
    $real = realpath($path);
    if ($real === false || is_link($path) || strcasecmp(str_replace('\\', '/', $real), $candidate) !== 0) throw new RuntimeException('Directorio inseguro.');
    return $real;
}

/** Un archivo acotado y bloqueo exclusivo: no se guardan datos del formulario. */
function contacto_reservar(string $directory, string $ip, string $session, string $token, int $now): string
{
    $path = $directory . '/limits.json';
    if (is_link($path)) throw new RuntimeException('Estado inseguro.');
    $handle = @fopen($path, 'x+b');
    $created = $handle !== false;
    if (!$created) $handle = @fopen($path, 'r+b');
    if ($handle === false) throw new RuntimeException('Estado no disponible.');
    try {
        if (!@flock($handle, LOCK_EX)) throw new RuntimeException('Bloqueo no disponible.');
        if (fstat($handle)['size'] > 4000000) throw new RuntimeException('Estado excedido.');
        $raw = @stream_get_contents($handle);
        if ($raw === false) throw new RuntimeException('Lectura fallida.');
        if ($raw === '' && !$created) throw new RuntimeException('Estado vacío no confiable.');
        $state = $raw === '' ? ['key' => bin2hex(random_bytes(32)), 'buckets' => [], 'tokens' => []] : json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($state) || !is_string($state['key'] ?? null) || !is_array($state['buckets'] ?? null) || !is_array($state['tokens'] ?? null)) throw new RuntimeException('Estado inválido.');
        foreach ($state['tokens'] as $key => $expires) if ($expires < $now) unset($state['tokens'][$key]);
        foreach ($state['buckets'] as $key => $bucket) if ($bucket['until'] <= $now) unset($state['buckets'][$key]);
        $id = hash_hmac('sha256', $token, $state['key']);
        if (isset($state['tokens'][$id])) return 'duplicate';
        $limits = [['ip:' . $ip, 5, 3600], ['session:' . $session, 3, 900], ['global', 50, 3600]];
        foreach ($limits as [$identity, $max, $seconds]) {
            $key = hash_hmac('sha256', $identity, $state['key']);
            if (($state['buckets'][$key]['count'] ?? 0) >= $max) return 'limited';
        }
        if (count($state['tokens']) >= 10000 || count($state['buckets']) >= 10000) throw new RuntimeException('Capacidad temporal excedida.');
        foreach ($limits as [$identity, $max, $seconds]) {
            $key = hash_hmac('sha256', $identity, $state['key']);
            $bucket = $state['buckets'][$key] ?? ['count' => 0, 'until' => $now + $seconds];
            $bucket['count']++;
            $state['buckets'][$key] = $bucket;
        }
        $state['tokens'][$id] = $now + 7200;
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!@ftruncate($handle, 0) || @fwrite($handle, $encoded) !== strlen($encoded) || !@fflush($handle)) throw new RuntimeException('Persistencia fallida.');
        return 'reserved';
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
