<?php

declare(strict_types=1);

function facebook_url_hosts(): array
{
    return ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'mobile.facebook.com',
        'mbasic.facebook.com', 'web.facebook.com', 'touch.facebook.com', 'fb.watch'];
}

function facebook_url_partes(string $url): ?array
{
    if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x20\x7f<>"\\\\]/', $url) === 1
        || str_contains($url, "'")) {
        return null;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || !in_array(strtolower((string) ($parts['host'] ?? '')), facebook_url_hosts(), true)
        || isset($parts['user']) || isset($parts['pass'])
        || (isset($parts['port']) && $parts['port'] !== 443)) {
        return null;
    }
    return $parts;
}

function facebook_url_normalizar(string $url): ?string
{
    $parts = facebook_url_partes($url);
    if ($parts === null) {
        return null;
    }
    $host = strtolower($parts['host']);
    $path = $parts['path'] ?? '';
    if ($host === 'fb.watch') {
        return preg_match('~^/[A-Za-z0-9_-]+/?$~', $path) === 1
            ? 'https://fb.watch/' . trim($path, '/') . '/' : null;
    }
    if (preg_match('~^/share/(p|v|r)/([A-Za-z0-9_-]+)/?$~', $path, $match) === 1) {
        return 'https://www.facebook.com/share/' . $match[1] . '/' . $match[2] . '/';
    }

    $query = [];
    parse_str((string) ($parts['query'] ?? ''), $query);
    $identifier = static fn (string $key): bool => is_string($query[$key] ?? null)
        && preg_match('/\A[A-Za-z0-9_-]+\z/', $query[$key]) === 1;
    if (in_array(strtolower($path), ['/permalink.php', '/story.php'], true)) {
        if (!$identifier('story_fbid') || !$identifier('id')) {
            return null;
        }
        return 'https://www.facebook.com/permalink.php?' . http_build_query([
            'story_fbid' => $query['story_fbid'], 'id' => $query['id'],
        ], '', '&', PHP_QUERY_RFC3986);
    }
    if (strtolower($path) === '/photo.php' || preg_match('~^/photo/?$~i', $path) === 1) {
        $key = $identifier('fbid') ? 'fbid' : ($identifier('photo_id') ? 'photo_id' : null);
        return $key === null ? null : 'https://www.facebook.com/photo.php?' . $key . '=' . rawurlencode($query[$key]);
    }
    if (preg_match('~^/watch/?$~i', $path) === 1) {
        $key = $identifier('v') ? 'v' : ($identifier('video_id') ? 'video_id' : null);
        return $key === null ? null : 'https://www.facebook.com/watch/?v=' . rawurlencode($query[$key]);
    }
    if (preg_match('~^/(?:[A-Za-z0-9_.-]+/)*(?:posts|videos|photos|reel|reels)/[A-Za-z0-9_.:-]+(?:/[A-Za-z0-9_.:-]+)*/?$~i', $path) === 1) {
        // Mantener los identificadores observados; retirar únicamente query y fragmento.
        return 'https://www.facebook.com' . rtrim($path, '/');
    }
    return null;
}

function facebook_url_es_compartida(string $url): bool
{
    $parts = facebook_url_partes($url);
    return $parts !== null && (strtolower($parts['host']) === 'fb.watch'
        || preg_match('~^/share/(?:p|v|r)/~', $parts['path'] ?? '') === 1);
}

function facebook_url_ipv4_publica(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }
    $number = unpack('N', inet_pton($ip))[1];
    foreach (['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3'] as $range) {
        [$network, $prefix] = explode('/', $range);
        $shift = 32 - (int) $prefix;
        if (($number >> $shift) === (unpack('N', inet_pton($network))[1] >> $shift)) {
            return false;
        }
    }
    return true;
}

function facebook_url_resolver_dns(string $host, int $timeoutMs): array|false
{
    // Aislar la consulta DNS: gethostbynamel() no ofrece timeout en PHP para Windows.
    // Sin PHP CLI/proc_open disponibles, fallar de forma cerrada, sin DNS ilimitado.
    if (!in_array($host, facebook_url_hosts(), true) || $timeoutMs < 1 || !function_exists('proc_open')) {
        return false;
    }
    $binary = PHP_BINARY;
    if (PHP_SAPI !== 'cli') {
        $ini = php_ini_loaded_file();
        $binary = PHP_OS_FAMILY === 'Windows' && is_string($ini)
            ? dirname($ini) . DIRECTORY_SEPARATOR . 'php.exe' : PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
    }
    if (!is_file($binary)) {
        return false;
    }
    $pipes = [];
    $process = @proc_open([
        $binary, '-r', 'echo json_encode(gethostbynamel($argv[1]) ?: []);', $host,
    ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        return false;
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $deadline = microtime(true) + min(2000, $timeoutMs) / 1000;
    $output = '';
    $completed = false;
    try {
        while (microtime(true) < $deadline) {
            $output .= stream_get_contents($pipes[1], 2049 - strlen($output));
            if (strlen($output) > 2048) {
                break;
            }
            if (!proc_get_status($process)['running']) {
                $output .= stream_get_contents($pipes[1], 2049 - strlen($output));
                $completed = true;
                break;
            }
            usleep(10000);
        }
    } finally {
        if (!$completed) {
            proc_terminate($process, 9);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
    $addresses = $completed && strlen($output) <= 2048 ? json_decode($output, true) : null;
    if (!is_array($addresses) || $addresses === []) {
        return false;
    }
    foreach ($addresses as $address) {
        if (!is_string($address) || !facebook_url_ipv4_publica($address)) {
            return false;
        }
    }
    return $addresses;
}

function facebook_url_resolver(string $url): string
{
    $current = facebook_url_normalizar($url);
    if ($current === null) {
        throw new RuntimeException('Ingresa un enlace HTTPS válido de una publicación de Facebook.');
    }
    if (!facebook_url_es_compartida($current)) {
        return $current;
    }
    if (!extension_loaded('curl')) {
        throw new RuntimeException('No se pudo resolver el enlace compartido. Usa el enlace directo de la publicación, disponible en su fecha u opción Insertar.');
    }

    $deadline = microtime(true) + 10;
    $visited = [];
    // Solo HTTP Location; nunca interpretar HTML, JavaScript, login ni metadatos.
    for ($hop = 0; $hop < 4; $hop++) {
        if (isset($visited[$current]) || microtime(true) >= $deadline) {
            break;
        }
        $visited[$current] = true;
        $parts = facebook_url_partes($current);
        if ($parts === null || facebook_url_normalizar($current) === null) {
            break;
        }
        $host = strtolower($parts['host']);
        $addresses = facebook_url_resolver_dns($host, (int) (($deadline - microtime(true)) * 1000));
        if (!is_array($addresses) || $addresses === []) {
            break;
        }
        // Rechazar respuestas DNS mixtas; conectar solo a la IPv4 verificada y fijada.
        foreach ($addresses as $address) {
            if (!facebook_url_ipv4_publica($address)) {
                throw new RuntimeException('No se pudo verificar el destino del enlace. Usa un enlace directo compatible.');
            }
        }
        $remaining = min(5000, (int) (($deadline - microtime(true)) * 1000));
        if ($remaining < 1) {
            break;
        }
        $location = null;
        $headerBytes = 0;
        $bodyBytes = 0;
        $curl = curl_init($current);
        if ($curl === false) {
            break;
        }
        $configured = curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => [$host . ':443:' . $addresses[0]],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT_MS => min(2000, $remaining),
            CURLOPT_TIMEOUT_MS => $remaining,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NETRC => CURL_NETRC_IGNORED,
            CURLOPT_USERAGENT => 'MunicipalidadLaLibertad-LinkCheck/1.0',
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location, &$headerBytes): int {
                $headerBytes += strlen($line);
                if ($headerBytes > 8192) {
                    return 0;
                }
                if (str_starts_with($line, 'HTTP/')) {
                    $location = null;
                } elseif (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bodyBytes): int {
                $bodyBytes += strlen($chunk);
                return $bodyBytes > 8192 ? 0 : strlen($chunk);
            },
        ]);
        if (!$configured) {
            curl_close($curl);
            break;
        }
        try {
            $success = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } finally {
            curl_close($curl);
        }
        if ($success === false || !in_array($status, [301, 302, 303, 307, 308], true) || !is_string($location)) {
            break;
        }
        if (str_starts_with($location, '/') && !str_starts_with($location, '//')) {
            $location = 'https://' . $host . $location;
        }
        $next = facebook_url_normalizar($location);
        if ($next === null) {
            break;
        }
        if (!facebook_url_es_compartida($next)) {
            // Es un destino permanente observado, no una garantía de inserción.
            return $next;
        }
        $current = $next;
    }
    throw new RuntimeException('Facebook no devolvió un enlace permanente verificable. No se guardó la publicación. Copia el enlace de su fecha u opción Insertar y vuelve a intentarlo.');
}

function facebook_url_ya_registrada(PDO $pdo, string $url, string $original, ?int $excludeId = null): bool
{
    $statement = $pdo->prepare('SELECT id, url_publicacion FROM publicaciones_facebook WHERE id <> :exclude_id');
    $statement->execute(['exclude_id' => $excludeId ?? 0]);
    $originalNormalized = facebook_url_normalizar($original);
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $existing = facebook_url_normalizar((string) $row['url_publicacion']);
        if ($existing !== null && ($existing === $url || $existing === $originalNormalized)) {
            return true;
        }
    }
    return false;
}
