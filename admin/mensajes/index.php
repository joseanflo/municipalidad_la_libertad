<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';mensajes_metodo(['GET']);
$error=null;$catalog=['items'=>[],'total'=>0,'page'=>1,'pages'=>1];$filters=['q'=>'','estado'=>'','desde'=>'','hasta'=>'','pagina'=>1];
try{$filters=mensajes_filtros($_GET);$catalog=mensajes_listar($pdo,$filters,$user);}
catch(InvalidArgumentException $e){http_response_code(400);$error=$e->getMessage();}
catch(Throwable){http_response_code(503);$error='No fue posible cargar los mensajes. Intente nuevamente más tarde.';}
// El total de la lista sin otros filtros ya es el conteo global de nuevos.
if($error===null && $filters['estado']==='nuevo' && $filters['q']==='' && $filters['desde']==='' && $filters['hasta']==='')$adminMessageKnownCount=$catalog['total'];
$notice=admin_sesion_consumir('mensajes_aviso');
$pageTitle='Mensajes de contacto';require dirname(__DIR__).'/includes/header.php';
?>
<section class="mensajes-module" aria-labelledby="mensajes-title">
    <div class="content-toolbar"><div><p class="eyebrow">Atención ciudadana</p><h1 id="mensajes-title">Mensajes de contacto</h1></div></div>
    <?php if(is_string($notice)):?><p class="admin-alert" role="status"><?= admin_escapar($notice) ?></p><?php endif;?>
    <form class="project-form" method="get" action="index.php">
        <div class="project-form-grid">
            <div class="project-field"><label for="q">Buscar por nombre, correo o asunto</label><input id="q" name="q" type="search" maxlength="200" value="<?= admin_escapar($filters['q']) ?>"></div>
            <div class="project-field"><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Todos los estados</option><?php foreach(['nuevo','en_seguimiento','atendido']as$state):?><option value="<?= $state ?>"<?= $filters['estado']===$state?' selected':'' ?>><?= mensajes_etiqueta($state) ?></option><?php endforeach;?></select></div>
            <div class="project-field"><label for="desde">Desde</label><input id="desde" name="desde" type="date" min="1000-01-01" max="9998-12-31" value="<?= admin_escapar($filters['desde']) ?>"></div>
            <div class="project-field"><label for="hasta">Hasta</label><input id="hasta" name="hasta" type="date" min="1000-01-01" max="9998-12-31" value="<?= admin_escapar($filters['hasta']) ?>"></div>
        </div><div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Buscar</button><a class="admin-button" href="index.php">Limpiar filtros</a></div>
    </form>
    <?php if($error!==null):?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p>
    <?php elseif($catalog['items']===[]):?><div class="empty-state"><h2>No hay mensajes para mostrar.</h2><p>Los mensajes recibidos aparecerán aquí. Puede revisar los filtros aplicados.</p></div>
    <?php else:?>
    <div class="project-table-wrap"><table class="project-table mensajes-table"><thead><tr><th scope="col">Remitente</th><th scope="col">Correo</th><th scope="col">Asunto</th><th scope="col">Recepción</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead><tbody>
        <?php foreach($catalog['items']as$row):?><tr>
            <td data-label="Remitente"><?= admin_escapar($row['nombre_completo']) ?></td><td data-label="Correo"><?= admin_escapar($row['correo']) ?></td><td data-label="Asunto"><?= admin_escapar($row['asunto']) ?></td><td data-label="Recepción"><?= admin_escapar($row['fecha_recepcion']) ?></td><td data-label="Estado"><span class="project-status"><?= admin_escapar(mensajes_etiqueta($row['estado'])) ?></span></td><td data-label="Acciones"><a class="admin-button" href="<?= admin_escapar(mensajes_detalle_url((int)$row['id'], $filters)) ?>">Ver mensaje</a></td>
        </tr><?php endforeach;?></tbody></table></div>
    <?php endif;?>
    <?php if($error===null && $catalog['pages']>1):?><nav class="project-form-actions" aria-label="Paginación de mensajes">
        <?php if($catalog['page']>1):?><a class="admin-button" rel="prev" href="<?= admin_escapar(mensajes_url($filters,$catalog['page']-1)) ?>">Anterior</a><?php endif;?>
        <span>Página <?= $catalog['page'] ?> de <?= $catalog['pages'] ?></span>
        <?php if($catalog['page']<$catalog['pages']):?><a class="admin-button" rel="next" href="<?= admin_escapar(mensajes_url($filters,$catalog['page']+1)) ?>">Siguiente</a><?php endif;?></nav><?php endif;?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php';?>
