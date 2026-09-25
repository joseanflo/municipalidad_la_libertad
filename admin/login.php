<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['correo'] ?? null) ? trim($_POST['correo']) : '';
    $password = is_string($_POST['contrasena'] ?? null) ? $_POST['contrasena'] : '';
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!admin_validar_csrf($csrfToken)) {
        $error = true;
    } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '') {
        $error = true;
    } else {
        try {
            $pdo = obtener_conexion();
            $statement = $pdo->prepare(
                'SELECT u.id, u.nombre, u.correo, u.password_hash, u.estado, r.nombre AS rol '
                . 'FROM usuarios u INNER JOIN roles r ON r.id = u.rol_id '
                . 'WHERE u.correo = :correo LIMIT 1'
            );
            $statement->execute(['correo' => $email]);
            $user = $statement->fetch();

            if (
                is_array($user)
                && $user['estado'] === 'activo'
                && password_verify($password, $user['password_hash'])
            ) {
                session_regenerate_id(true);
                $_SESSION = [
                    'admin_user_id' => (int) $user['id'],
                    'admin_csrf_token' => bin2hex(random_bytes(32)),
                ];
                header('Location: index.php', true, 303);
                exit;
            }
        } catch (Throwable) {
            // Mantiene los errores de autenticacion y de infraestructura indistinguibles.
        }

        $error = true;
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso administrativo | Municipalidad de La Libertad</title>
</head>
<body>
    <main>
        <h1>Acceso administrativo</h1>
        <?php if ($error): ?>
            <p role="alert">No se pudo iniciar sesión. Verifica los datos e intenta nuevamente.</p>
        <?php endif; ?>
        <form method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
            <p>
                <label for="correo">Correo electrónico</label><br>
                <input type="email" id="correo" name="correo" autocomplete="username" maxlength="190" required>
            </p>
            <p>
                <label for="contrasena">Contraseña</label><br>
                <input type="password" id="contrasena" name="contrasena" autocomplete="current-password" required>
            </p>
            <button type="submit">Iniciar sesión</button>
        </form>
    </main>
</body>
</html>