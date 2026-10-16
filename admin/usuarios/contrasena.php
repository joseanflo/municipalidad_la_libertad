<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit('Método no permitido.');}
try{$id=usuarios_id($_GET['id']??null);$current=usuarios_obtener_edicion($pdo,$id,$user);}
catch(InvalidArgumentException){http_response_code(400);exit('Identificador no válido.');}
catch(OutOfBoundsException){http_response_code(404);exit('La cuenta ya no está disponible.');}
catch(Throwable){http_response_code(503);exit('No se pudieron cargar los datos.');}
$own=$id===$user['id'];$error=null;$blocked=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    admin_iniciar_sesion();
    if(!admin_validar_csrf($_POST['csrf_token']??null)){admin_cerrar_sesion();http_response_code(403);exit('La solicitud no es válida. Recargue el formulario.');}
    $attempt=$_POST['intento']??null;$saved=is_string($attempt)?($_SESSION['usuarios_password_intentos'][$attempt]??null):null;
    if(!is_array($saved)||$saved['id']!==$id||$saved['expires']<time()){admin_cerrar_sesion();http_response_code(409);exit('Este formulario ya fue enviado o venció. Recargue los datos.');}
    unset($_SESSION['usuarios_password_intentos'][$attempt]);
    if(!session_write_close()){http_response_code(503);exit('No se pudo confirmar la solicitud.');}
    try{
        usuarios_cambiar_contrasena($pdo,$id,$_POST,$saved['revision'],$user);
        if($own){
            admin_iniciar_sesion();admin_destruir_sesion();session_id('');
            admin_sesion_guardar('usuarios_password_aviso','Su contraseña se actualizó correctamente. Inicie sesión con la contraseña nueva.');
            header('Location: ../login.php',true,303);exit;
        }
        admin_sesion_guardar('usuarios_aviso','La contraseña del usuario se actualizó correctamente. Sus sesiones anteriores fueron revocadas.');
        header('Location: index.php',true,303);exit;
    }catch(UsuariosConflictoEdicion $e){http_response_code(409);$error=$e->getMessage();$blocked=true;}
    catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
    catch(DomainException $e){http_response_code(403);$error=$e->getMessage();$blocked=true;}
    catch(OutOfBoundsException $e){http_response_code(404);$error=$e->getMessage();$blocked=true;}
    catch(Throwable){http_response_code(503);$error='No se pudo confirmar el cambio. No repita el envío; vuelva a iniciar sesión o consulte al Administrador.';$blocked=true;}
}
if(!$blocked){
    admin_iniciar_sesion();$attempts=$_SESSION['usuarios_password_intentos']??[];
    foreach($attempts as$key=>$item)if($item['expires']<time())unset($attempts[$key]);
    while(count($attempts)>=20)array_shift($attempts);
    $attempt=bin2hex(random_bytes(32));
    $attempts[$attempt]=['id'=>$id,'revision'=>$saved['revision']??(string)$current['auth_version'],'expires'=>time()+1800];
    $_SESSION['usuarios_password_intentos']=$attempts;admin_cerrar_sesion();
}
$pageTitle='Cambiar contraseña';require dirname(__DIR__).'/includes/header.php';
?>
<section class="usuarios-module" aria-labelledby="usuario-password-title">
    <div class="content-toolbar"><div><p class="eyebrow">Administración del portal</p><h1 id="usuario-password-title">Cambiar contraseña</h1></div></div>
    <p class="usuarios-account-summary">Cuenta: <?= admin_escapar($current['nombre']) ?> (<?= admin_escapar($current['correo']) ?>)</p>
    <?php if($error!==null): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p><?php endif; ?>
    <?php if($blocked): ?><div class="project-form-actions"><a class="admin-button" href="contrasena.php?id=<?= $id ?>">Recargar datos</a><a class="admin-button" href="index.php">Volver al listado</a></div>
    <?php else: ?>
    <form class="project-form" method="post" action="contrasena.php?id=<?= $id ?>">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="intento" value="<?= admin_escapar($attempt) ?>">
        <div class="project-form-grid">
            <?php if($own): ?><div class="project-field"><label for="actual">Contraseña actual *</label><input id="actual" name="actual" type="password" autocomplete="current-password" required></div><?php endif; ?>
            <div class="project-field"><label for="contrasena">Contraseña nueva *</label><input id="contrasena" name="contrasena" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="password-policy"></div>
            <div class="project-field"><label for="confirmacion">Confirmar contraseña nueva *</label><input id="confirmacion" name="confirmacion" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
        </div>
        <p class="project-form-note" id="password-policy">Al menos 12 caracteres y máximo 72 bytes, sin caracteres de control. <?= $own?'Al guardar, se cerrarán sus sesiones y deberá iniciar sesión con la contraseña nueva.':'Se cerrarán las sesiones anteriores de la cuenta seleccionada. Su sesión continuará.' ?></p>
        <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Cambiar contraseña</button><a class="admin-button" href="index.php">Cancelar</a></div>
    </form>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
