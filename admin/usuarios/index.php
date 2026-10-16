<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit('Método no permitido.');}
$error=null;$catalog=['items'=>[],'total'=>0,'page'=>1,'pages'=>1,'q'=>''];
try{$catalog=usuarios_listar($pdo,$_GET,$user);}
catch(InvalidArgumentException $e){http_response_code(400);$error=$e->getMessage();}
catch(Throwable){http_response_code(503);$error='No se pudo cargar el listado de usuarios.';}
$notice=admin_sesion_consumir('usuarios_aviso');
$pageTitle='Usuarios';require dirname(__DIR__).'/includes/header.php';
?>
<section class="usuarios-module" aria-labelledby="usuarios-title">
    <div class="content-toolbar"><div><p class="eyebrow">Administración del portal</p><h1 id="usuarios-title">Usuarios</h1></div><a class="admin-button admin-button-primary" href="crear.php">Crear usuario</a></div>
    <?php if(is_string($notice)): ?><p class="admin-alert" role="status"><?= admin_escapar($notice) ?></p><?php endif; ?>
    <form class="project-form" method="get" action="index.php">
        <div class="project-field"><label for="q">Buscar por nombre o correo</label><input type="search" id="q" name="q" maxlength="200" value="<?= admin_escapar($catalog['q']) ?>"></div>
        <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit">Buscar</button><a class="admin-button" href="index.php">Limpiar búsqueda</a></div>
    </form>
    <?php if($error!==null): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p>
    <?php elseif($catalog['items']===[]): ?><div class="empty-state"><h2>No hay usuarios para mostrar.</h2><p><?= $catalog['q']!==''?'No se encontraron cuentas que coincidan con la búsqueda.':'No hay cuentas registradas para mostrar.' ?></p></div>
    <?php else: ?>
        <div class="project-table-wrap"><table class="project-table usuarios-table"><thead><tr><th scope="col">Nombre</th><th scope="col">Correo</th><th scope="col">Rol</th><th scope="col">Estado</th><th scope="col">Creación</th><th scope="col">Último acceso</th><th scope="col">Acciones</th></tr></thead><tbody>
        <?php foreach($catalog['items']as$row): ?><tr>
            <td data-label="Nombre"><?= admin_escapar($row['nombre']) ?></td>
            <td data-label="Correo"><?= admin_escapar($row['correo']) ?></td>
            <td data-label="Rol"><?= admin_escapar($row['rol']) ?></td>
            <td data-label="Estado"><span class="project-status<?= $row['estado']==='activo'?' project-status-visible':'' ?>"><?= admin_escapar(['activo'=>'Activo','inactivo'=>'Inactivo'][$row['estado']]??'Estado no reconocido') ?></span></td>
            <td data-label="Creación"><?= admin_escapar(usuarios_ultimo_acceso_texto($row['created_at'])) ?></td>
            <td data-label="Último acceso"><?= admin_escapar(usuarios_ultimo_acceso_texto($row['ultimo_acceso'])) ?></td>
            <td data-label="Acciones"><a class="admin-button" href="editar.php?id=<?= (int)$row['id'] ?>" aria-label="Editar <?= admin_escapar($row['nombre']) ?>">Editar</a> <a class="admin-button" href="contrasena.php?id=<?= (int)$row['id'] ?>" aria-label="Cambiar contraseña de <?= admin_escapar($row['nombre']) ?>">Cambiar contraseña</a> <a class="admin-button" href="estado.php?id=<?= (int)$row['id'] ?>" aria-label="<?= $row['estado']==='activo'?'Desactivar':'Activar' ?> <?= admin_escapar($row['nombre']) ?>"><?= $row['estado']==='activo'?'Desactivar':'Activar' ?></a></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <?php if($error===null&&$catalog['pages']>1): ?><nav class="project-form-actions" aria-label="Paginación de usuarios">
        <?php if($catalog['page']>1): ?><a class="admin-button" rel="prev" href="<?= admin_escapar(usuarios_listado_url($catalog['q'],$catalog['page']-1)) ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $catalog['page'] ?> de <?= $catalog['pages'] ?></span>
        <?php if($catalog['page']<$catalog['pages']): ?><a class="admin-button" rel="next" href="<?= admin_escapar(usuarios_listado_url($catalog['q'],$catalog['page']+1)) ?>">Siguiente</a><?php endif; ?>
    </nav><?php endif; ?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
