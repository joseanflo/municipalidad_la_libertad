<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

try {
    $user = admin_exigir_usuario(obtener_conexion());
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administración | Municipalidad de La Libertad</title>
</head>
<body>
    <main>
        <h1>Administración</h1>
        <p>Usuario: <?= admin_escapar((string) $user['nombre']) ?></p>
        <p>Rol: <?= admin_escapar((string) $user['rol']) ?></p>
        <form method="post" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
            <button type="submit">Cerrar sesión</button>
        </form>
    </main>
</body>
</html>