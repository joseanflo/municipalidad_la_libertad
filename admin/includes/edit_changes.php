<?php

declare(strict_types=1);

/** Comparar únicamente campos administrados y ya validados; nunca usar rowCount. */
function admin_edicion_sin_cambios(array $current, array $desired): bool
{
    foreach ($desired as $field => $value) {
        if (!array_key_exists($field, $current)) return false;
        $normalize = static function (mixed $item) use ($field): mixed {
            if (is_array($item)) {
                $set = array_unique(array_map('strval', $item));
                sort($set, SORT_STRING); return $set;
            }
            if (in_array($field, ['orden', 'visible', 'archivo_id'], true)) return (int) $item;
            return trim(str_replace(["\r\n", "\r"], "\n", (string) ($item ?? '')));
        };
        if ($normalize($current[$field]) !== $normalize($value)) return false;
    }
    return true;
}

/** No lanzar una segunda excepción ni dar por revertida una transacción incierta. */
function admin_edicion_revertir(PDO $pdo): bool
{
    try {
        return $pdo->inTransaction() && $pdo->rollBack() && !$pdo->inTransaction();
    } catch (Throwable) {
        return false;
    }
}
