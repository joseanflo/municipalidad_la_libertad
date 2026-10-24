<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/login_security.php';

$error = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_string($_POST['correo'] ?? null) ? trim($_POST['correo']) : '';
    $password = is_string($_POST['contrasena'] ?? null) ? $_POST['contrasena'] : '';
    $csrfToken = $_POST['csrf_token'] ?? null;

    if (!admin_validar_csrf($csrfToken)) {
        $error = true;
    } elseif (strlen($email)>190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || $password === '' || strlen($password)>4096) {
        $error = true;
    } else {
        try {
            $directory = admin_login_directorio();
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $reservation = admin_login_estado($directory,$ip,$email,time());
            if ($reservation === null) throw new RuntimeException('Intentos temporalmente limitados.');
            $pdo = obtener_conexion();
            $statement = $pdo->prepare(
                'SELECT u.id, u.nombre, u.correo, u.password_hash, u.estado, u.auth_version, r.nombre AS rol '
                . 'FROM usuarios u INNER JOIN roles r ON r.id = u.rol_id '
                . 'WHERE u.correo = :correo LIMIT 1'
            );
            $statement->execute(['correo' => $email]);
            $user = $statement->fetch();
            // Hash público ficticio: reduce diferencias de trabajo para correos inexistentes/inactivos.
            $dummy = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $verified = password_verify($password, is_array($user) ? $user['password_hash'] : $dummy);

            if (
                is_array($user)
                && $user['estado'] === 'activo'
                && $verified
            ) {
                admin_login_estado($directory,$ip,$email,time(),$reservation);
                $authenticated = admin_auth_sesion_nueva((int)$user['id'],$user['auth_version'],time());
                if (!@session_regenerate_id(true)) throw new RuntimeException('Sesión no confirmada.');
                admin_auth_registrar_acceso($pdo, $user, $authenticated['admin_started_at']);
                $_SESSION = $authenticated;
                header('Location: index.php', true, 303);
                exit;
            }
        } catch (Throwable) {
            // Mantiene los errores de autenticacion y de infraestructura indistinguibles.
        }

        $error = true;
    }
}
$passwordNotice=admin_sesion_consumir('usuarios_password_aviso');
$logoutNotice=admin_sesion_consumir('admin_logout_aviso') === true;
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
            <p class="login-intro">Ingresa tu correo electrónico y contraseña para continuar.</p>
            <?php if ($logoutNotice): ?><p class="admin-alert" role="status">Has cerrado sesión correctamente</p><?php endif; ?>
            <?php if(is_string($passwordNotice)): ?><p class="admin-alert" role="status"><?= admin_escapar($passwordNotice) ?></p><?php endif; ?>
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
