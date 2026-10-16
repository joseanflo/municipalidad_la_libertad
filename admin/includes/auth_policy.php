<?php
declare(strict_types=1);

/** DATETIME local de Honduras; no altera la zona horaria global ni updated_at. */
function admin_auth_registrar_acceso(PDO $pdo, array $user, int $now): void
{
    $fecha = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('America/Tegucigalpa'))->format('Y-m-d H:i:s');
    $where = "id=:id AND estado='activo' AND auth_version=:version AND password_hash=:hash";
    $params = ['id'=>$user['id'], 'version'=>$user['auth_version'], 'hash'=>$user['password_hash'], 'fecha'=>$fecha];
    $s = $pdo->prepare('UPDATE usuarios SET ultimo_acceso=:fecha, updated_at=updated_at WHERE '.$where);
    $s->execute($params);
    // MySQL informa cero cambios si dos logins válidos ocurren en el mismo segundo.
    if ($s->rowCount() === 0) {
        $s = $pdo->prepare('SELECT id FROM usuarios WHERE '.$where.' AND ultimo_acceso=:fecha');
        $s->execute($params);
        if ($s->fetchColumn() === false) throw new RuntimeException('Autenticación no confirmada.');
    }
}

function admin_auth_version(mixed $version): ?string
{
    if (is_int($version)) $version = (string)$version;
    return is_string($version) && preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/', $version) === 1
        && (strlen($version)<20 || strcmp($version,'18446744073709551615')<=0) ? $version : null;
}

function admin_auth_tiempo_valido(array $session, int $now): bool
{
    $start = $session['admin_started_at'] ?? null;
    $last = $session['admin_last_human_at'] ?? null;
    return is_int($start) && is_int($last) && $start <= $last && $last <= $now
        && $now - $last < 1800 && $now - $start < 43200
        && admin_auth_version($session['admin_auth_version'] ?? null) !== null;
}

function admin_auth_sesion_nueva(int $id, mixed $version, int $now): array
{
    $version = admin_auth_version($version);
    if ($id < 1 || $version === null) throw new RuntimeException('Autenticación no confirmada.');
    return ['admin_user_id'=>$id, 'admin_auth_version'=>$version, 'admin_started_at'=>$now,
        'admin_last_human_at'=>$now, 'admin_csrf_token'=>bin2hex(random_bytes(32))];
}
