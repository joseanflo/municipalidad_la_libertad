<?php
declare(strict_types=1);

function contacto_validar(array $post): array
{
    $data = [];
    foreach (['nombre' => [2,150], 'correo' => [3,190], 'asunto' => [3,200], 'mensaje' => [10,5000]] as $key => [$min,$max]) {
        $value = $post[$key] ?? null;
        if (!is_string($value) || strlen($value) > $max * 4 || preg_match('//u', $value) !== 1) throw new InvalidArgumentException('Revise los campos y sus longitudes.');
        // Validar antes de trim para no ocultar intentos de inyección de cabeceras.
        $pattern = $key === 'mensaje' ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/';
        if (preg_match($pattern, $value)) throw new InvalidArgumentException('Los campos contienen caracteres no permitidos.');
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        $length = preg_match_all('/./us', $value);
        if ($length < $min || $length > $max) throw new InvalidArgumentException('Revise los campos y sus longitudes.');
        $data[$key] = $value;
    }
    if (strlen($data['correo']) > 190 || !filter_var($data['correo'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Ingrese un correo electrónico válido.');
    return $data;
}
