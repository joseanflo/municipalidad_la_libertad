<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/edit_changes.php';

function tramites_campos(): array
{
    return ['titulo' => ['Título', 200, true], 'resumen' => ['Resumen', 500, false],
        'descripcion' => ['Descripción', 10000, true], 'requisitos' => ['Requisitos', 10000, false],
        'procedimiento' => ['Procedimiento', 10000, false], 'oficina_responsable' => ['Oficina responsable', 255, false],
        'horario_atencion' => ['Horario de atención', 255, false], 'costo' => ['Costo', 255, false], 'plazo' => ['Plazo', 255, false]];
}

function tramites_valores_iniciales(): array
{
    return array_fill_keys(array_keys(tramites_campos()), '') + ['visible' => '0', 'orden' => '0'];
}

function tramites_validar(array $input): array
{
    $values = tramites_valores_iniciales();
    $errors = [];
    foreach (tramites_campos() as $field => [$label, $max, $required]) {
        $raw = $input[$field] ?? '';
        if (!is_string($raw) || strlen($raw) > $max * 4 || preg_match('//u', $raw) !== 1
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $raw)) {
            $errors[$field] = 'Ingrese texto válido dentro del límite permitido.';
            continue;
        }
        $values[$field] = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        $length = preg_match_all('/./us', $values[$field]);
        if (($required && $length === 0) || $length > $max) $errors[$field] = $label . ': campo obligatorio o longitud no válida (máximo ' . $max . ').';
    }
    foreach (['visible', 'orden'] as $field) {
        $raw = array_key_exists($field, $input) ? $input[$field] : ($field === 'visible' ? '0' : null);
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/\A[0-9]{1,10}\z/', (string) $raw)
            || (int) $raw > ($field === 'visible' ? 1 : 2147483647)) {
            $errors[$field] = $field === 'visible' ? 'Visibilidad no válida.' : 'Ingrese un orden entre 0 y 2147483647.';
        } else $values[$field] = (string) (int) $raw;
    }
    return [$values, $errors];
}

function tramites_datos(array $input): array
{
    [$values, $errors] = tramites_validar($input);
    if ($errors !== []) throw new InvalidArgumentException('Datos del trámite no válidos.');
    $data = [];
    foreach (tramites_campos() as $field => [$label, $max, $required]) $data[$field] = !$required && $values[$field] === '' ? null : $values[$field];
    $data['visible'] = (int) $values['visible'];
    $data['orden'] = (int) $values['orden'];
    return $data;
}

function tramites_exigir_rol(array $user, bool $delete = false): void
{
    if (!in_array($user['rol'] ?? null, $delete ? ['Administrador'] : ['Administrador', 'Editor'], true)
        || !is_int($user['id'] ?? null) || $user['id'] < 1) throw new DomainException('No tienes permisos para esta operación.');
}

/** Esta unidad posee su transacción. Ante incertidumbre no reintentar ni escribir. */
function tramites_transaccion(PDO $pdo, callable $operation): mixed
{
    $started = false;
    try {
        if ($pdo->inTransaction()) throw new RuntimeException('Transacción ajena.');
        if (!$pdo->beginTransaction()) throw new RuntimeException('Inicio fallido.');
        $started = true;
        $result = $operation();
        if (!$pdo->commit()) throw new RuntimeException('Confirmación fallida.');
        return $result;
    } catch (Throwable $original) {
        $recovered = $started && admin_edicion_revertir($pdo);
        throw new RuntimeException($recovered
            ? 'No se pudo completar la operación. Los cambios fueron revertidos.'
            : 'No se pudo confirmar la operación ni su recuperación. Solicita revisión administrativa antes de reintentar.');
    }
}

function tramites_obtener(PDO $pdo, int $id, bool $lock = false): ?array
{
    $statement = $pdo->prepare('SELECT * FROM tramites WHERE id = :id' . ($lock ? ' FOR UPDATE' : ''));
    $statement->execute(['id' => $id]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function tramites_crear(PDO $pdo, array $input, array $user): int
{
    tramites_exigir_rol($user);
    $data = tramites_datos($input);
    return tramites_transaccion($pdo, static function () use ($pdo, $data, $user): int {
        $fields = array_keys($data);
        $statement = $pdo->prepare('INSERT INTO tramites (' . implode(', ', $fields) . ', creador_id) VALUES (:' . implode(', :', $fields) . ', :creador_id)');
        $statement->execute($data + ['creador_id' => $user['id']]);
        return (int) $pdo->lastInsertId();
    });
}

function tramites_actualizar(PDO $pdo, int $id, array $input, array $user): bool
{
    tramites_exigir_rol($user);
    $data = tramites_datos($input);
    return tramites_cambiar($pdo, $id, $data, $user);
}

function tramites_visibilidad(PDO $pdo, int $id, int $visible, array $user): bool
{
    tramites_exigir_rol($user);
    if (!in_array($visible, [0, 1], true)) throw new InvalidArgumentException('Visibilidad no válida.');
    return tramites_cambiar($pdo, $id, ['visible' => $visible], $user);
}

/** Solo invocar desde las operaciones autorizadas; columnas de lista cerrada. */
function tramites_cambiar(PDO $pdo, int $id, array $data, array $user): bool
{
    tramites_exigir_rol($user);
    $allowed = array_merge(array_keys(tramites_campos()), ['visible', 'orden']);
    if ($data === [] || array_diff(array_keys($data), $allowed)) throw new InvalidArgumentException('Campos no válidos.');
    return tramites_transaccion($pdo, static function () use ($pdo, $id, $data): bool {
        $current = tramites_obtener($pdo, $id, true);
        if ($current === null) throw new RuntimeException('Registro inexistente.');
        if (admin_edicion_sin_cambios($current, $data)) return false;
        $assignments = array_map(static fn (string $field): string => $field . ' = :' . $field, array_keys($data));
        $statement = $pdo->prepare('UPDATE tramites SET ' . implode(', ', $assignments) . ' WHERE id = :id');
        $statement->execute($data + ['id' => $id]);
        return true;
    });
}

function tramites_eliminar(PDO $pdo, int $id, array $user): void
{
    tramites_exigir_rol($user, true);
    tramites_transaccion($pdo, static function () use ($pdo, $id): void {
        if (tramites_obtener($pdo, $id, true) === null) throw new RuntimeException('Registro inexistente.');
        $statement = $pdo->prepare('DELETE FROM tramites WHERE id = :id');
        $statement->execute(['id' => $id]);
    });
}

function tramites_listar(PDO $pdo, int $page): array
{
    $total = (int) $pdo->query('SELECT COUNT(*) FROM tramites')->fetchColumn();
    $pages = max(1, (int) ceil($total / 20));
    $page = max(1, min($pages, $page));
    $statement = $pdo->prepare('SELECT id, titulo, oficina_responsable, visible, orden, created_at, updated_at FROM tramites ORDER BY orden ASC, id DESC LIMIT :limit OFFSET :offset');
    $statement->bindValue(':limit', 20, PDO::PARAM_INT);
    $statement->bindValue(':offset', ($page - 1) * 20, PDO::PARAM_INT);
    $statement->execute();
    return ['items' => $statement->fetchAll(PDO::FETCH_ASSOC), 'page' => $page, 'pages' => $pages];
}
