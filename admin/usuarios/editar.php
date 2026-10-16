<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit('Método no permitido.');}
try{$id=usuarios_id($_GET['id']??null);$current=usuarios_obtener_edicion($pdo,$id,$user);}
catch(InvalidArgumentException){http_response_code(400);exit('Identificador no válido.');}
catch(OutOfBoundsException){http_response_code(404);exit('La cuenta ya no está disponible.');}
catch(Throwable){http_response_code(503);exit('No se pudieron cargar los datos.');}
$values=$current;$error=null;$blocked=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    admin_iniciar_sesion();
    if(!admin_validar_csrf($_POST['csrf_token']??null)){admin_cerrar_sesion();http_response_code(403);exit('La solicitud no es válida. Recargue el formulario.');}
    $attempt=$_POST['intento']??null;$saved=is_string($attempt)?($_SESSION['usuarios_editar_intentos'][$attempt]??null):null;
    if(!is_array($saved)||$saved['id']!==$id||$saved['expires']<time()){admin_cerrar_sesion();http_response_code(409);exit('Este formulario ya fue enviado o venció. Recargue los datos.');}
    unset($_SESSION['usuarios_editar_intentos'][$attempt]);
    if(!session_write_close()){http_response_code(503);exit('No se pudo confirmar la solicitud.');}
    foreach(['nombre','correo','rol']as$key)$values[$key]=is_string($_POST[$key]??null)?$_POST[$key]:'';
    try{
        $result=usuarios_editar($pdo,$id,$_POST,$saved['revision'],$user);
        // Cambio propio autorizado: conservar solo esta sesión, sin revivir sesiones antiguas.
        if($id===$user['id']&&$result['changed'])admin_sesion_guardar('admin_auth_version',$result['version']);
        admin_sesion_guardar('usuarios_aviso',$result['changed']?'Los datos del usuario se actualizaron correctamente.':'No se detectaron cambios.');
        header('Location: index.php',true,303);exit;
    }catch(UsuariosConflictoEdicion $e){http_response_code(409);$error=$e->getMessage();$blocked=true;}
    catch(InvalidArgumentException $e){http_response_code(422);$error=$e->getMessage();}
    catch(DomainException $e){http_response_code(403);$error=$e->getMessage();$blocked=true;}
    catch(OutOfBoundsException $e){http_response_code(404);$error=$e->getMessage();$blocked=true;}
    catch(Throwable){http_response_code(503);$error='No se pudo confirmar la edición. Revise el listado antes de intentar nuevamente.';$blocked=true;}
}
if(!$blocked){
    admin_iniciar_sesion();
    $attempts=$_SESSION['usuarios_editar_intentos']??[];
    foreach($attempts as$key=>$item)if($item['expires']<time())unset($attempts[$key]);
    while(count($attempts)>=20)array_shift($attempts);
    $attempt=bin2hex(random_bytes(32));
    // Tras validación fallida se conserva la revisión original: nunca rebasa un conflicto.
    $attempts[$attempt]=['id'=>$id,'revision'=>$saved['revision']??(string)$current['auth_version'],'expires'=>time()+1800];
    $_SESSION['usuarios_editar_intentos']=$attempts;admin_cerrar_sesion();
}
$pageTitle='Editar usuario';require dirname(__DIR__).'/includes/header.php';
?>
<section class="usuarios-module" aria-labelledby="usuario-editar-title">
    <div class="content-toolbar"><div><p class="eyebrow">Administración del portal</p><h1 id="usuario-editar-title">Editar usuario</h1></div></div>
    <?php if($error!==null): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p><?php endif; ?>
    <?php if($blocked): ?><div class="project-form-actions"><a class="admin-button" href="editar.php?id=<?= $id ?>">Recargar datos</a><a class="admin-button" href="index.php">Volver al listado</a></div>
    <?php else: ?>
    <form class="project-form" method="post" action="editar.php?id=<?= $id ?>">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="intento" value="<?= admin_escapar($attempt) ?>">
        <div class="project-form-grid">
            <div class="project-field"><label for="nombre">Nombre completo *</label><input id="nombre" name="nombre" type="text" maxlength="150" required value="<?= admin_escapar($values['nombre']) ?>"></div>
            <div class="project-field"><label for="correo">Correo electrónico *</label><input id="correo" name="correo" type="email" maxlength="190" required value="<?= admin_escapar($values['correo']) ?>"></div>
            <div class="project-field"><label for="rol">Rol *</label><select id="rol" name="rol" required><?php foreach(['Editor','Administrador']as$role): ?><option value="<?= $role ?>"<?= $values['rol']===$role?' selected':'' ?>><?= $role ?></option><?php endforeach; ?></select></div>
        </div>
        <p class="project-form-note">Solo se modifica nombre, correo y rol. Los cambios reales revocan las sesiones anteriores de esta cuenta.</p>
        <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Guardar cambios</button><a class="admin-button" href="index.php">Cancelar</a></div>
    </form>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
