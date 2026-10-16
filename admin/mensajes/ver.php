<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';mensajes_metodo(['GET','POST']);
try{$id=mensajes_entero($_GET['id']??null);}catch(InvalidArgumentException){http_response_code(404);exit('Mensaje no encontrado.');}
try{$filters=mensajes_filtros($_GET);}catch(InvalidArgumentException){http_response_code(400);exit('Filtros no válidos.');}
$detailUrl=mensajes_detalle_url($id,$filters);
$backUrl=mensajes_url($filters,$filters['pagina']);
$error=null;$notice=null;
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
    if(!admin_validar_csrf($_POST['csrf_token']??null)){http_response_code(400);exit('Solicitud no válida.');}
    if(($_POST['accion']??null)!=='estado'){http_response_code(400);exit('Operación no permitida.');}
    try{
        $revision=mensajes_entero($_POST['revision']??null,0);$state=contacto_repositorio_estado($_POST['estado']??null);
        $changed=mensajes_cambiar_estado($pdo,$id,$state,$revision,$user);
        admin_sesion_guardar('mensajes_aviso',$changed?'El estado del mensaje se actualizó correctamente.':'No se detectaron cambios.');
        header('Location: '.$detailUrl,true,303);exit;
    }catch(InvalidArgumentException $e){http_response_code(400);$error=$e->getMessage();}
    catch(DomainException $e){http_response_code(409);$error=$e->getMessage();}
    catch(OutOfBoundsException){http_response_code(404);exit('Mensaje no encontrado.');}
    catch(Throwable){http_response_code(503);exit('No se pudo confirmar el cambio ni su recuperación. Solicite revisión antes de reintentar.');}
}
try{$record=mensajes_obtener($pdo,$id,$user);}catch(Throwable){http_response_code(503);exit('No se pudo cargar el mensaje.');}
if($record===null){http_response_code(404);exit('Mensaje no encontrado.');}
$notice=admin_sesion_consumir('mensajes_aviso');$pageTitle='Detalle del mensaje';require dirname(__DIR__).'/includes/header.php';
?>
<section class="mensajes-module" aria-labelledby="mensaje-title">
    <div class="content-toolbar"><div><p class="eyebrow">Mensajes de contacto</p><h1 id="mensaje-title">Detalle del mensaje</h1></div><a class="admin-button" href="<?= admin_escapar($backUrl) ?>">Volver a mensajes</a></div>
    <?php if(is_string($notice)):?><p class="admin-alert" role="status"><?= admin_escapar($notice) ?></p><?php endif;?>
    <?php if($error!==null):?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p><?php endif;?>
    <div class="project-form"><dl class="mensajes-details">
        <?php foreach(['nombre_completo'=>'Nombre','correo'=>'Correo electrónico','asunto'=>'Asunto','fecha_recepcion'=>'Fecha de recepción']as$key=>$label):?><div><dt><?= $label ?></dt><dd><?= admin_escapar($record[$key]) ?></dd></div><?php endforeach;?>
        <div><dt>Estado</dt><dd><?= admin_escapar(mensajes_etiqueta($record['estado'])) ?></dd></div>
        <?php if($record['estado']==='atendido'):?><div><dt>Atendido por</dt><dd><?= admin_escapar($record['atendido_nombre']??'Usuario no disponible') ?></dd></div><div><dt>Fecha de atención</dt><dd><?= admin_escapar($record['atendido_at']??'No registrada') ?></dd></div><?php endif;?>
        <div class="project-field-wide"><dt>Mensaje</dt><dd class="mensajes-body"><?= nl2br(admin_escapar($record['mensaje']),false) ?></dd></div>
    </dl></div>
    <form class="project-form" method="post" action="<?= admin_escapar($detailUrl) ?>">
        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="revision" value="<?= (int)$record['revision'] ?>">
        <div class="project-field"><label for="estado">Gestionar estado</label><select id="estado" name="estado"><?php foreach(['nuevo','en_seguimiento','atendido']as$state):?><option value="<?= $state ?>"<?= $record['estado']===$state?' selected':'' ?>><?= mensajes_etiqueta($state) ?></option><?php endforeach;?></select></div>
        <p class="project-form-note">Al salir de Atendido se limpian el responsable y la fecha de atención actuales. Abrir este detalle no cambia el estado.</p>
        <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Guardar estado</button></div>
    </form>
    <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
        <div class="project-form-actions"><a class="admin-button project-image-delete" href="eliminar.php?id=<?= $id ?>&amp;revision=<?= (int)$record['revision'] ?>">Eliminar mensaje</a></div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php';?>
