<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
if (!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)) {header('Allow: GET, POST');http_response_code(405);exit('Método no permitido.');}
$values=['nombre'=>'','correo'=>'','rol'=>'Editor'];$error=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    // Reabrir la sesión antes de consumir el intento: el bloqueo serializa el doble envío.
    admin_iniciar_sesion();
    if (!admin_validar_csrf($_POST['csrf_token']??null)) {admin_cerrar_sesion();http_response_code(403);exit('La solicitud no es válida. Recargue el formulario.');}
    $attempt=$_POST['intento']??null;
    if (!is_string($attempt) || !is_string($_SESSION['usuarios_crear_intento']??null) || !hash_equals($_SESSION['usuarios_crear_intento'],$attempt)) {
        admin_cerrar_sesion();http_response_code(409);exit('Este formulario ya fue enviado o venció. Revise el listado antes de continuar.');
    }
    unset($_SESSION['usuarios_crear_intento']);
    if (!session_write_close()) {http_response_code(503);exit('No se pudo confirmar la solicitud.');}
    foreach ($values as $key=>$default) $values[$key]=is_string($_POST[$key]??null)?$_POST[$key]:$default;
    try {
        usuarios_crear($pdo,$_POST,$user);
        admin_sesion_guardar('usuarios_aviso','El usuario se creó correctamente.');
        header('Location: index.php',true,303);exit;
    } catch (InvalidArgumentException $e) {http_response_code(422);$error=$e->getMessage();}
    catch (DomainException $e) {http_response_code(403);$error=$e->getMessage();}
    catch (Throwable) {http_response_code(503);$error='No se pudo confirmar el registro. Revise el listado antes de intentar nuevamente.';}
}
admin_iniciar_sesion();
if (!is_string($_SESSION['usuarios_crear_intento']??null)) $_SESSION['usuarios_crear_intento']=bin2hex(random_bytes(32));
$attempt=$_SESSION['usuarios_crear_intento'];admin_cerrar_sesion();
$pageTitle='Crear usuario';require dirname(__DIR__).'/includes/header.php';
?>
<section class="usuarios-module" aria-labelledby="usuario-crear-title">
    <div class="content-toolbar"><div><p class="eyebrow">Administración del portal</p><h1 id="usuario-crear-title">Crear usuario</h1></div></div>
    <?php if($error!==null): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p><?php endif; ?>
    <form class="project-form" method="post" action="crear.php">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
        <input type="hidden" name="intento" value="<?= admin_escapar($attempt) ?>">
        <div class="project-form-grid">
            <div class="project-field"><label for="nombre">Nombre completo *</label><input id="nombre" name="nombre" type="text" autocomplete="name" maxlength="150" required value="<?= admin_escapar($values['nombre']) ?>"></div>
            <div class="project-field"><label for="correo">Correo electrónico *</label><input id="correo" name="correo" type="email" autocomplete="off" maxlength="190" required value="<?= admin_escapar($values['correo']) ?>"></div>
            <div class="project-field"><label for="rol">Rol *</label><select id="rol" name="rol" required><?php foreach(['Editor','Administrador']as$role): ?><option value="<?= $role ?>"<?= $values['rol']===$role?' selected':'' ?>><?= $role ?></option><?php endforeach; ?></select></div>
            <div class="project-field"><label for="contrasena">Contraseña *</label><input id="contrasena" name="contrasena" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="password-policy"><span class="project-form-note" id="password-policy">Al menos 12 caracteres y máximo 72 bytes. Las cuentas nuevas se crean activas.</span></div>
            <div class="project-field"><label for="confirmacion">Confirmar contraseña *</label><input id="confirmacion" name="confirmacion" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
        </div>
        <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Crear usuario</button><a class="admin-button" href="index.php">Cancelar</a></div>
    </form>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
