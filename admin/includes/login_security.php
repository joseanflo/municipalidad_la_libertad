<?php
declare(strict_types=1);

/** Patrón de directorio privado de Contacto, con configuración/estado independientes. */
function admin_login_directorio(): string
{
    $path = str_replace('\\', '/', getenv('AUTH_STATE_DIR') ?: dirname(__DIR__,4).'/private/municipalidad_la_libertad/auth');
    if (!preg_match('~^(?:[A-Za-z]:/|/)[^\x00-\x1f]*$~', $path) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) throw new RuntimeException('Directorio privado inválido.');
    $probe = rtrim($path, '/');
    while (!file_exists($probe)) {
        if (is_link($probe) || dirname($probe) === $probe) throw new RuntimeException('Directorio inválido.');
        $probe = dirname($probe);
    }
    for ($cursor=$probe; dirname($cursor)!==$cursor; $cursor=dirname($cursor)) if (is_link($cursor)) throw new RuntimeException('Enlace no permitido.');
    $base = realpath($probe);
    if ($base === false || !is_dir($base)) throw new RuntimeException('Directorio inválido.');
    $candidate = str_replace('\\','/',$base).substr(rtrim($path,'/'),strlen($probe));
    foreach ([dirname(__DIR__,2), dirname(__DIR__,3), ($_SERVER['DOCUMENT_ROOT'] ?? '') ?: dirname(__DIR__,3)] as $public) {
        $root = realpath($public);
        if ($root === false) throw new RuntimeException('Raíz pública inválida.');
        $root = strtolower(rtrim(str_replace('\\','/',$root),'/')); $lower = strtolower($candidate);
        if ($lower === $root || str_starts_with($lower,$root.'/')) throw new RuntimeException('Se requiere almacenamiento privado.');
    }
    if (!is_dir($path) && !@mkdir($path,0700,true) && !is_dir($path)) throw new RuntimeException('Almacenamiento no disponible.');
    $real = realpath($path);
    if ($real === false || is_link($path) || strcasecmp(str_replace('\\','/',$real),$candidate)!==0) throw new RuntimeException('Directorio inseguro.');
    return $real;
}

/** Una reserva se cuenta antes de verificar credenciales; éxito devuelve solo su propio cupo. */
function admin_login_estado(string $directory, string $ip, string $email, int $now, ?string $release = null): ?string
{
    $path = $directory.'/attempts.json';
    if (is_link($path)) throw new RuntimeException('Estado inseguro.');
    $h = @fopen($path,'x+b'); $created = $h !== false;
    if (!$created) $h = @fopen($path,'r+b');
    if ($h === false) throw new RuntimeException('Estado no disponible.');
    try {
        if (!@flock($h,LOCK_EX)) throw new RuntimeException('Estado no disponible.');
        $stat = @fstat($h);
        if (!is_array($stat) || $stat['size']>4000000) throw new RuntimeException('Estado no disponible.');
        $raw = @stream_get_contents($h);
        if ($raw === false || ($raw === '' && !$created)) throw new RuntimeException('Estado no confiable.');
        $state = $raw === '' ? ['key'=>bin2hex(random_bytes(32)), 'attempts'=>[]] : json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($state) || !is_string($state['key']??null) || !preg_match('/\A[a-f0-9]{64}\z/',$state['key']) || !is_array($state['attempts']??null) || count($state['attempts'])>10000) throw new RuntimeException('Estado inválido.');
        $ipKey = hash_hmac('sha256','ip:'.$ip,$state['key']);
        $pairKey = hash_hmac('sha256',json_encode([$ip,strtolower(trim($email))],JSON_THROW_ON_ERROR),$state['key']);
        $ips=0; $pairs=0;
        foreach ($state['attempts'] as $key=>$item) {
            if (!preg_match('/\A[a-f0-9]{64}\z/',(string)$key) || !is_array($item) || !is_int($item['until']??null)
                || !is_string($item['ip']??null) || !preg_match('/\A[a-f0-9]{64}\z/',$item['ip'])
                || !is_string($item['pair']??null) || !preg_match('/\A[a-f0-9]{64}\z/',$item['pair'])) throw new RuntimeException('Estado inválido.');
            if ($item['until'] <= $now) { unset($state['attempts'][$key]); continue; }
            if ($item['ip']===$ipKey) $ips++;
            if ($item['pair']===$pairKey) $pairs++;
        }
        if ($release !== null) {
            if (!isset($state['attempts'][$release]) || $state['attempts'][$release]['ip']!==$ipKey
                || $state['attempts'][$release]['pair']!==$pairKey) throw new RuntimeException('Reserva no disponible.');
            unset($state['attempts'][$release]); $result=$release;
        } elseif ($ips>=40 || $pairs>=8) { $result=null; }
        else {
            if (count($state['attempts'])>=10000) throw new RuntimeException('Capacidad temporal excedida.');
            $result=bin2hex(random_bytes(32));
            $state['attempts'][$result]=['ip'=>$ipKey,'pair'=>$pairKey,'until'=>$now+900];
        }
        $encoded=json_encode($state,JSON_THROW_ON_ERROR);
        if (!@rewind($h) || !@ftruncate($h,0) || @fwrite($h,$encoded)!==strlen($encoded) || !@fflush($h)) throw new RuntimeException('Estado no confirmado.');
        return $result;
    } finally { @flock($h,LOCK_UN); fclose($h); }
}
