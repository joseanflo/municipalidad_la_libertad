<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit('Método no permitido.');}
try{$id=usuarios_id($_GET['id']??null);$current=usuarios_obtener_edicion($pdo,$id,$user);usuarios_estado($current['estado']);}
catch(InvalidArgumentException){http_response_code(400);exit('Datos no válidos.');}
catch(OutOfBoundsException){http_response_code(404);exit('La cuenta ya no está disponible.');}
catch(Throwable){http_response_code(503);exit('No se pudieron cargar los datos.');}
$error=null;$blocked=false;$desired=$current['estado']==='activo'?'inactivo':'activo';
if($_SERVER['REQUEST_METHOD']==='POST'){
    admin_iniciar_sesion();
    if(!admin_validar_csrf($_POST['csrf_token']??null)){admin_cerrar_sesion();http_response_code(403);exit('La solicitud no es válida. Recargue los datos.');}
    $attempt=$_POST['intento']??null;$saved=is_string($attempt)?($_SESSION['usuarios_estado_intentos'][$attempt]??null):null;
    if(!is_array($saved)||$saved['id']!==$id||$saved['expires']<time()){admin_cerrar_sesion();http_response_code(409);exit('Esta solicitud ya fue enviada o venció. Recargue los datos.');}
    unset($_SESSION['usuarios_estado_intentos'][$attempt]);
    if(!session_write_close()){http_response_code(503);exit('No se pudo confirmar la solicitud.');}
    try{
        $posted=usuarios_estado($_POST['estado']??null);
        if($posted!==$saved['estado']||($_POST['confirmar']??null)!=='1')throw new InvalidArgumentException('Debe confirmar la operación indicada.');
        $changed=usuarios_cambiar_estado($pdo,$id,$posted,$saved['revision'],$user);
        admin_sesion_guardar('usuarios_aviso',$changed?($posted==='activo'?'El usuario se activó correctamente. Debe iniciar sesión nuevamente.':'El usuario se desactivó correctamente. Sus sesiones anteriores fueron revocadas.'):'No se detectaron cambios.');
        header('Location: index.php',true,303);exit;
    }catch(UsuariosConflictoEdicion $e){http_response_code(409);$error=$e->getMessage();}
    catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
    catch(DomainException $e){http_response_code(403);$error=$e->getMessage();}
    catch(OutOfBoundsException $e){http_response_code(404);$error=$e->getMessage();}
    catch(Throwable){http_response_code(503);$error='No se pudo confirmar el cambio. Revise el listado antes de intentar nuevamente.';}
    $blocked=true;
}
if(!$blocked){
    admin_iniciar_sesion();$attempts=$_SESSION['usuarios_estado_intentos']??[];
    foreach($attempts as$key=>$item)if($item['expires']<time())unset($attempts[$key]);
    while(count($attempts)>=20)array_shift($attempts);
    $attempt=bin2hex(random_bytes(32));
    $attempts[$attempt]=['id'=>$id,'revision'=>(string)$current['auth_version'],'estado'=>$desired,'expires'=>time()+1800];
    $_SESSION['usuarios_estado_intentos']=$attempts;admin_cerrar_sesion();
}
$action=$desired==='activo'?'Activar':'Desactivar';$pageTitle=$action.' usuario';require dirname(__DIR__).'/includes/header.php';
?>
<section class="usuarios-module" aria-labelledby="usuario-estado-title">
    <div class="content-toolbar"><div><p class="eyebrow">Administración del portal</p><h1 id="usuario-estado-title"><?= $action ?> usuario</h1></div></div>
    <div class="project-form">
        <p class="usuarios-account-summary">Cuenta: <?= admin_escapar($current['nombre']) ?> (<?= admin_escapar($current['correo']) ?>)</p>
        <p>Estado actual: <strong><?= $current['estado']==='activo'?'Activo':'Inactivo' ?></strong></p>
        <?php if($error!==null): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p><?php endif; ?>
        <?php if($blocked): ?><div class="project-form-actions"><a class="admin-button" href="estado.php?id=<?= $id ?>">Recargar datos</a><a class="admin-button" href="index.php">Volver al listado</a></div>
        <?php else: ?>
        <p><?= $desired==='activo'?'¿Está seguro de que desea activar esta cuenta? El usuario recuperará el acceso al panel con sus credenciales vigentes y deberá iniciar sesión nuevamente.':'¿Está seguro de que desea desactivar esta cuenta? El usuario perderá el acceso al panel y sus sesiones anteriores serán revocadas.' ?></p>
        <form method="post" action="estado.php?id=<?= $id ?>">
            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="intento" value="<?= admin_escapar($attempt) ?>"><input type="hidden" name="estado" value="<?= $desired ?>">
            <div class="project-form-actions"><a class="admin-button" href="index.php">Cancelar</a><button class="admin-button admin-button-primary" type="submit" name="confirmar" value="1">Sí, <?= $desired==='activo'?'activar':'desactivar' ?> usuario</button></div>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
