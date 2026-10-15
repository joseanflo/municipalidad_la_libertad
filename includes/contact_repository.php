<?php
declare(strict_types=1);
require_once __DIR__ . '/contact_validation.php';

/** Servicio interno: la conexión se inyecta desde obtener_conexion(). No expone rutas HTTP. */
function contacto_repositorio_estado(mixed $estado): string
{
    if (!is_string($estado) || !in_array($estado, ['nuevo', 'en_seguimiento', 'atendido'], true)) {
        throw new InvalidArgumentException('Estado de mensaje no válido.');
    }
    return $estado;
}

function contacto_repositorio_clave(): string
{
    return bin2hex(random_bytes(32));
}

/** Solo revertir la transacción propia. Una recuperación incierta impide más operaciones. */
function contacto_repositorio_revertir(PDO $pdo): bool
{
    try { return $pdo->inTransaction() && $pdo->rollBack() && !$pdo->inTransaction(); }
    catch (Throwable) { return false; }
}

function contacto_repositorio_por_hash(PDO $pdo, string $hash): ?array
{
    $s = $pdo->prepare('SELECT id,nombre_completo,correo,asunto,mensaje FROM mensajes_contacto WHERE envio_hash = :hash');
    if (!$s->execute(['hash' => $hash])) throw new RuntimeException('Consulta no confirmada.');
    $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function contacto_repositorio_coincide(array $row, array $data): bool
{
    foreach (['nombre_completo' => 'nombre', 'correo' => 'correo', 'asunto' => 'asunto', 'mensaje' => 'mensaje'] as $column => $field) {
        if ($row[$column] !== $data[$field]) return false;
    }
    return true;
}

/** El llamador debe conservar la misma clave al reintentar el mismo envío.
 * Solo retorna tras commit confirmado o lectura de un envío ya persistido.
 * No procesa CSRF/antispam: corresponden al controlador público antes de invocarlo.
 * @return array{id:int,creado:bool}
 */
function contacto_repositorio_insertar(PDO $pdo, array $input, string $clave): array
{
    $data = contacto_validar($input);
    if (!preg_match('/\A[a-f0-9]{64}\z/', $clave)) throw new InvalidArgumentException('Identificador de envío no válido.');
    foreach (['estado', 'atendido_por', 'atendido_at', 'envio_hash', 'id'] as $reserved) {
        if (array_key_exists($reserved, $input)) throw new InvalidArgumentException('Campos de gestión no permitidos.');
    }
    $hash = hash('sha256', $clave);
    $started = false;
    $phase = 'begin';
    try {
        if ($pdo->inTransaction()) throw new RuntimeException('Transacción ajena.');
        if (!$pdo->beginTransaction()) throw new RuntimeException('Inicio no confirmado.');
        $started = true;
        $row = contacto_repositorio_por_hash($pdo, $hash);
        if ($row !== null) {
            if (!contacto_repositorio_coincide($row, $data)) throw new DomainException('Identificador utilizado para otro envío.');
            $id = (int) $row['id'];
            $created = false;
        } else {
            $s = $pdo->prepare('INSERT INTO mensajes_contacto (envio_hash,nombre_completo,correo,asunto,mensaje,estado) VALUES (:hash,:nombre,:correo,:asunto,:mensaje,:estado)');
            $phase = 'insert';
            if (!$s->execute($data + ['hash' => $hash, 'estado' => contacto_repositorio_estado('nuevo')])) throw new RuntimeException('Inserción no confirmada.');
            $phase = 'result';
            $id = (int) $pdo->lastInsertId();
            if ($id < 1) throw new RuntimeException('Identificador no confirmado.');
            $created = true;
        }
        $phase = 'commit';
        if (!$pdo->commit()) throw new RuntimeException('Confirmación fallida.');
        return ['id' => $id, 'creado' => $created];
    } catch (Throwable $e) {
        $recovered = $started && contacto_repositorio_revertir($pdo);
        // Carrera concurrente sobre la única clave: releer solo después de rollback confirmado.
        if ($recovered && $phase === 'insert' && $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            try {
                $row = contacto_repositorio_por_hash($pdo, $hash);
                if ($row !== null && contacto_repositorio_coincide($row, $data)) return ['id' => (int) $row['id'], 'creado' => false];
            } catch (Throwable) { /* Rechazo seguro: nunca reintentar escritura. */ }
        }
        throw new RuntimeException('No se pudo confirmar el registro del mensaje. No se reintentará automáticamente.');
    }
}

/** Consulta interna para futuros controladores autenticados; no usar en una ruta pública. */
function contacto_repositorio_obtener(PDO $pdo, int $id): ?array
{
    if ($id < 1) throw new InvalidArgumentException('Identificador no válido.');
    try {
        $s = $pdo->prepare('SELECT id,nombre_completo,correo,asunto,mensaje,estado,atendido_por,atendido_at,fecha_recepcion,created_at,updated_at FROM mensajes_contacto WHERE id = :id');
        if (!$s->execute(['id' => $id])) throw new RuntimeException();
        $row = $s->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    } catch (Throwable) { throw new RuntimeException('No se pudo consultar el mensaje.'); }
}

/** Cuenta por estado sin recuperar contenido personal. No mantiene cachés ni notificaciones. */
function contacto_repositorio_contar(PDO $pdo, string $estado = 'nuevo'): int
{
    $estado = contacto_repositorio_estado($estado);
    try {
        $s = $pdo->prepare('SELECT COUNT(*) FROM mensajes_contacto WHERE estado = :estado');
        if (!$s->execute(['estado' => $estado])) throw new RuntimeException();
        return (int) $s->fetchColumn();
    } catch (Throwable) { throw new RuntimeException('No se pudo consultar el total de mensajes.'); }
}
