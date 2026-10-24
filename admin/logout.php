<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !admin_validar_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud no válida.');
}

try {
    $pdo = obtener_conexion();
    $user = admin_exigir_usuario($pdo, false);
} catch (Throwable) {
    http_response_code(503);
    exit('Servicio temporalmente no disponible.');
}

if (isset($_POST['confirmacion']) && $_POST['confirmacion'] !== 'si') {
    http_response_code(400);
    exit('Solicitud no válida.');
}

if (($_POST['confirmacion'] ?? null) === 'si') {
    admin_iniciar_sesion();
    admin_destruir_sesion();
    if (session_status() === PHP_SESSION_ACTIVE) {
        http_response_code(503);
        exit('No se pudo confirmar el cierre de sesión.');
    }
    // Sesión nueva, sin identidad ni token anterior; aviso no controlado desde GET.
    session_id('');
    admin_iniciar_sesion();
    $_SESSION['admin_logout_aviso'] = true;
    if (!session_write_close()) {
        http_response_code(503);
        exit('Servicio temporalmente no disponible.');
    }
    header('Location: login.php', true, 303);
    exit;
}

$pageTitle = 'Cerrar sesión';
require __DIR__ . '/includes/header.php';
?>
<section class="welcome-panel" aria-labelledby="logout-confirm-title">
    <h1 id="logout-confirm-title">Cerrar sesión</h1>
    <p>¿Deseas cerrar tu sesión?</p>
    <form method="post" action="logout.php" class="project-form-actions">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
        <input type="hidden" name="confirmacion" value="si">
        <a class="admin-button" href="index.php" autofocus>Cancelar</a>
        <button class="admin-button admin-button-primary" type="submit">Cerrar sesión</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
