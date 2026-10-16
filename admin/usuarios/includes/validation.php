<?php
declare(strict_types=1);

function usuarios_rol(mixed $value): string
{
    if (!is_string($value) || !in_array($value, ['Administrador', 'Editor'], true)) throw new InvalidArgumentException('Rol no válido.');
    return $value;
}

function usuarios_estado(mixed $value): string
{
    if (!is_string($value) || !in_array($value, ['activo', 'inactivo'], true)) throw new InvalidArgumentException('Estado no válido.');
    return $value;
}

function usuarios_nombre(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 600 || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Nombre no válido.');
    $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value);
    $length = preg_match_all('/./us', $value);
    if ($length < 2 || $length > 150) throw new InvalidArgumentException('El nombre debe tener entre 2 y 150 caracteres.');
    return $value;
}

function usuarios_correo(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 200 || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Correo no válido.');
    $value = strtolower(trim($value));
    if (strlen($value) > 190 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) throw new InvalidArgumentException('Correo no válido.');
    return $value;
}

/** Política exclusiva de contraseñas NUEVAS; no aplicarla al verificar una contraseña antigua. */
function usuarios_password_nueva(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 72 || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $value)
        || preg_match_all('/./us', $value) < 12 || preg_match('/\A[\s\p{Z}]*\z/u', $value)) {
        throw new InvalidArgumentException('La contraseña nueva debe tener al menos 12 caracteres y un máximo de 72 bytes, sin caracteres de control.');
    }
    return $value; // No recortar ni cambiar espacios de una contraseña.
}

function usuarios_password_hash(mixed $value): string
{
    $value = usuarios_password_nueva($value);
    try { return password_hash($value, PASSWORD_DEFAULT); }
    catch (Throwable) { throw new RuntimeException('No se pudo proteger la contraseña nueva.'); }
}

function usuarios_password_verificar(string $value, string $hash): bool
{
    return password_verify($value, $hash);
}
