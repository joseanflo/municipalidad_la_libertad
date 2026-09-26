<?php

declare(strict_types=1);

$adminBasePath = '../';
$GLOBALS['adminBasePath'] = $adminBasePath;
$activePage = 'proyectos';

require_once dirname(__DIR__, 2) . '/includes/auth.php';

try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

if (!in_array($user['rol'] ?? null, ['Administrador', 'Editor'], true)) {
    http_response_code(403);
    exit('No tienes permisos para gestionar proyectos.');
}

define('ADMIN_PROYECTOS_AUTHENTICATED', true);

function proyectos_redirigir_con_mensaje(string $mensaje): never
{
    $_SESSION['proyectos_mensaje'] = $mensaje;
    header('Location: index.php', true, 303);
    exit;
}

function proyectos_obtener_mensaje(): ?string
{
    $mensaje = $_SESSION['proyectos_mensaje'] ?? null;
    unset($_SESSION['proyectos_mensaje']);

    return is_string($mensaje) ? $mensaje : null;
}

function proyectos_longitud(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function proyectos_validar_fecha(string $value): bool
{
    if ($value === '') {
        return true;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value;
}

function proyectos_validar_datos(array $source): array
{
    $read = static fn (string $key): string => is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';

    $values = [
        'titulo' => $read('titulo'),
        'resumen' => $read('resumen'),
        'descripcion' => $read('descripcion'),
        'ubicacion' => $read('ubicacion'),
        'fecha_inicio' => $read('fecha_inicio'),
        'fecha_finalizacion' => $read('fecha_finalizacion'),
        'orden' => $read('orden'),
    ];
    $errors = [];

    if ($values['titulo'] === '') {
        $errors['titulo'] = 'El título es obligatorio.';
    } elseif (proyectos_longitud($values['titulo']) > 200) {
        $errors['titulo'] = 'El título no puede superar 200 caracteres.';
    }

    if (proyectos_longitud($values['resumen']) > 500) {
        $errors['resumen'] = 'El resumen no puede superar 500 caracteres.';
    }

    if (proyectos_longitud($values['ubicacion']) > 255) {
        $errors['ubicacion'] = 'La ubicación no puede superar 255 caracteres.';
    }

    foreach (['fecha_inicio', 'fecha_finalizacion'] as $field) {
        if (!proyectos_validar_fecha($values[$field])) {
            $errors[$field] = 'Indica una fecha válida.';
        }
    }

    if (
        !isset($errors['fecha_inicio'])
        && !isset($errors['fecha_finalizacion'])
        && $values['fecha_inicio'] !== ''
        && $values['fecha_finalizacion'] !== ''
        && $values['fecha_finalizacion'] < $values['fecha_inicio']
    ) {
        $errors['fecha_finalizacion'] = 'La fecha final no puede preceder a la fecha de inicio.';
    }

    $order = filter_var($values['orden'], FILTER_VALIDATE_INT);
    if ($order === false || $order < -2147483648 || $order > 2147483647) {
        $errors['orden'] = 'El orden debe ser un número entero válido.';
    } else {
        $values['orden'] = (string) $order;
    }

    return [$values, $errors];
}

function proyectos_generar_slug(PDO $pdo, string $titulo, ?int $excludeId = null): string
{
    $transliterated = function_exists('iconv')
        ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $titulo)
        : false;
    $source = strtolower(is_string($transliterated) ? $transliterated : $titulo);
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $source), '-');
    $base = substr($base !== '' ? $base : 'proyecto', 0, 220);
    $base = rtrim($base, '-') ?: 'proyecto';

    for ($suffix = 1; ; $suffix++) {
        $ending = $suffix === 1 ? '' : '-' . $suffix;
        $candidate = substr($base, 0, 220 - strlen($ending)) . $ending;
        $sql = 'SELECT id FROM proyectos WHERE slug = :slug';
        $parameters = ['slug' => $candidate];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :id';
            $parameters['id'] = $excludeId;
        }

        $statement = $pdo->prepare($sql . ' LIMIT 1');
        $statement->execute($parameters);
        if ($statement->fetch() === false) {
            return $candidate;
        }
    }
}

function proyectos_valor_bd(string $value): ?string
{
    return $value === '' ? null : $value;
}

function proyectos_nombre_imagen_administrada(?string $ruta): ?string
{
    if (
        $ruta !== null
        && preg_match('#\Auploads/proyectos/([a-f0-9]{32}\.(?:jpg|png|webp))\z#', $ruta, $matches) === 1
    ) {
        return $matches[1];
    }

    return null;
}

function proyectos_archivo_ruta_segura(array $archivo): ?string
{
    $nameFromPath = proyectos_nombre_imagen_administrada(
        is_string($archivo['ruta'] ?? null) ? $archivo['ruta'] : null
    );
    if (
        $nameFromPath === null
        || !is_string($archivo['nombre_almacenado'] ?? null)
        || $archivo['nombre_almacenado'] !== $nameFromPath
    ) {
        return null;
    }

    $projectRoot = dirname(__DIR__, 3);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos';
    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    $realManagedDirectory = realpath($managedDirectory);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || $realManagedDirectory === false
        || is_link($uploadsDirectory)
        || is_link($managedDirectory)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
        || strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos') !== 0
    ) {
        return null;
    }

    $path = $realManagedDirectory . DIRECTORY_SEPARATOR . $nameFromPath;
    if (is_link($path)) {
        return null;
    }

    $realPath = realpath($path);
    if ($realPath === false) {
        return file_exists($path) ? null : $path;
    }

    return is_file($realPath)
        && strcasecmp(dirname($realPath), $realManagedDirectory) === 0
        ? $realPath
        : null;
}

function proyectos_archivo_tiene_referencias(PDO $pdo, int $fileId): bool
{
    foreach (['archivos_proyectos', 'archivos_programas', 'archivos_noticias', 'documentos'] as $table) {
        $statement = $pdo->prepare("SELECT archivo_id FROM {$table} WHERE archivo_id = :archivo_id LIMIT 1 FOR UPDATE");
        $statement->execute(['archivo_id' => $fileId]);
        if ($statement->fetch() !== false) {
            return true;
        }
    }

    return false;
}

function proyectos_archivo_preparar_limpieza(PDO $pdo, int $fileId): array
{
    $statement = $pdo->prepare(
        'SELECT id, ruta, nombre_almacenado FROM archivos WHERE id = :id FOR UPDATE'
    );
    $statement->execute(['id' => $fileId]);
    $file = $statement->fetch();
    if (!is_array($file)) {
        return ['estado' => 'inexistente', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    if (proyectos_archivo_tiene_referencias($pdo, $fileId)) {
        return ['estado' => 'en_uso', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    $path = proyectos_archivo_ruta_segura($file);
    if ($path === null) {
        return ['estado' => 'ubicacion_no_segura', 'ruta_temporal' => null, 'ruta_original' => null];
    }

    $stagedPath = null;
    if (is_file($path)) {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = dirname($path) . DIRECTORY_SEPARATOR . '.cleanup-' . bin2hex(random_bytes(16));
            if (!file_exists($candidate) && @rename($path, $candidate)) {
                $stagedPath = $candidate;
                break;
            }
        }

        if ($stagedPath === null) {
            return ['estado' => 'ubicacion_no_segura', 'ruta_temporal' => null, 'ruta_original' => null];
        }
    }

    try {
        $statement = $pdo->prepare('DELETE FROM archivos WHERE id = :id');
        $statement->execute(['id' => $fileId]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('No se pudo retirar el registro del archivo.');
        }
    } catch (Throwable $exception) {
        if ($stagedPath !== null && !@rename($stagedPath, $path)) {
            throw new RuntimeException('No se pudo restaurar el archivo después de un error.', 0, $exception);
        }
        throw $exception;
    }

    return [
        'estado' => 'eliminado',
        'ruta_temporal' => $stagedPath,
        'ruta_original' => $stagedPath === null ? null : $path,
    ];
}

function proyectos_archivo_finalizar_limpieza(array $cleanup, bool $restore = false): bool
{
    $temporaryPath = $cleanup['ruta_temporal'] ?? null;
    $originalPath = $cleanup['ruta_original'] ?? null;
    if ($temporaryPath === null && $originalPath === null) {
        return true;
    }
    if (!is_string($temporaryPath) || !is_string($originalPath)) {
        return false;
    }

    $projectRoot = dirname(__DIR__, 3);
    $managedDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'proyectos';
    $realProjectRoot = realpath($projectRoot);
    $realManagedDirectory = realpath($managedDirectory);
    $expectedName = basename($originalPath);
    $temporaryName = basename($temporaryPath);
    if (
        $realProjectRoot === false
        || $realManagedDirectory === false
        || is_link($managedDirectory)
        || strcasecmp($realManagedDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'proyectos') !== 0
        || dirname($temporaryPath) !== $realManagedDirectory
        || dirname($originalPath) !== $realManagedDirectory
        || preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $expectedName) !== 1
        || preg_match('/\A\.cleanup-[a-f0-9]{32}\z/', $temporaryName) !== 1
    ) {
        return false;
    }

    if ($restore) {
        return !file_exists($originalPath)
            && is_file($temporaryPath)
            && !is_link($temporaryPath)
            && @rename($temporaryPath, $originalPath);
    }

    if (!file_exists($temporaryPath)) {
        return true;
    }

    $realTemporaryPath = realpath($temporaryPath);

    return is_file($temporaryPath)
        && !is_link($temporaryPath)
        && $realTemporaryPath !== false
        && strcasecmp(dirname($realTemporaryPath), $realManagedDirectory) === 0
        && @unlink($realTemporaryPath);
}

function proyectos_archivo_nuevo_ruta_segura(string $path): ?string
{
    $projectRoot = dirname(__DIR__, 3);
    $uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
    $managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos';
    $realProjectRoot = realpath($projectRoot);
    $realUploadsDirectory = realpath($uploadsDirectory);
    $realManagedDirectory = realpath($managedDirectory);
    if (
        $realProjectRoot === false
        || $realUploadsDirectory === false
        || $realManagedDirectory === false
        || is_link($uploadsDirectory)
        || is_link($managedDirectory)
        || strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
        || strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos') !== 0
        || dirname($path) !== $realManagedDirectory
        || preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', basename($path)) !== 1
        || is_link($path)
    ) {
        return null;
    }

    $realPath = realpath($path);

    return $realPath !== false
        && is_file($realPath)
        && strcasecmp(dirname($realPath), $realManagedDirectory) === 0
        ? $realPath
        : null;
}