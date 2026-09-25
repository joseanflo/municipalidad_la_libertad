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
    <meta name="theme-color" content="#173d32">
    <title>Acceso administrativo | Municipalidad de La Libertad</title>
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="login-page">
    <main class="login-shell">
        <div class="login-brand">
            <span class="login-logo-frame">
                <img class="login-logo" src="../assets/img/logo_municipalidad.jpeg" alt="Logotipo de la Municipalidad de La Libertad">
            </span>
            <span class="login-brand-copy">
                <span class="login-brand-overline">Alcaldía Municipal</span>
                <span class="login-brand-name">La Libertad</span>
                <span class="login-brand-place">Comayagua, Honduras</span>
            </span>
        </div>
        <section class="login-panel" aria-labelledby="login-title">
            <h1 id="login-title">Acceso administrativo</h1>
            <p class="login-intro">Ingresa con tu cuenta institucional para continuar.</p>
        <?php if ($error): ?>
            <p class="login-error" role="alert">No se pudo iniciar sesión. Verifica los datos e intenta nuevamente.</p>
        <?php endif; ?>
        <form class="login-form" method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
            <p>
                <label for="correo">Correo electrónico</label>
                <input type="email" id="correo" name="correo" autocomplete="username" maxlength="190" required>
            </p>
            <p>
                <label for="contrasena">Contraseña</label>
                <input type="password" id="contrasena" name="contrasena" autocomplete="current-password" required>
            </p>
            <button class="login-submit" type="submit">Iniciar sesión</button>
        </form>
        </section>
        <p class="login-footer">Alcaldía Municipal de La Libertad · Comayagua</p>
    </main>
</body>
</html>