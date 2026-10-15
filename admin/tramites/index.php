<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/common.php';
tramites_metodo(['GET', 'POST']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    tramites_csrf();
    if (($_POST['accion'] ?? null) !== 'visibilidad' || !is_string($_POST['visible'] ?? null) || !in_array($_POST['visible'], ['0', '1'], true)) { http_response_code(400); exit('Solicitud no válida.'); }
    $id = tramites_id($_POST['id'] ?? null);
    try { $changed = tramites_visibilidad($pdo, $id, (int) $_POST['visible'], $user); }
    catch (Throwable) { http_response_code(503); exit('No se pudo confirmar la operación ni su recuperación. Solicita revisión administrativa antes de reintentar.'); }
    tramites_redirigir($changed ? 'La visibilidad del trámite se actualizó correctamente.' : 'No se detectaron cambios.');
}
$page = is_string($_GET['pagina'] ?? null) ? filter_var($_GET['pagina'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 1;
try { $catalog = tramites_listar($pdo, $page === false ? 1 : $page); }
catch (Throwable) { http_response_code(503); exit('No se pudo cargar el listado de trámites.'); }
$message = admin_sesion_consumir('tramites_mensaje');
$pageTitle = 'Trámites municipales';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="tramites-title">
    <div class="content-toolbar"><div><p class="eyebrow">Gestión del portal</p><h1 id="tramites-title">Trámites municipales</h1></div><a class="admin-button admin-button-primary" href="crear.php">Registrar trámite</a></div>
    <?php if (is_string($message)): ?><p class="admin-alert" role="status"><?= admin_escapar($message) ?></p><?php endif; ?>
    <?php if ($catalog['items'] === []): ?><div class="empty-state"><h2>No hay trámites registrados.</h2><p>Registra información oficial y marca los trámites como visibles para publicarlos en el catálogo de Servicios.</p></div>
    <?php else: ?>
    <div class="project-table-wrap"><table class="project-table">
        <thead><tr><th scope="col">ID</th><th scope="col">Título</th><th scope="col">Oficina responsable</th><th scope="col">Visibilidad</th><th scope="col">Orden</th><th scope="col">Actualización</th><th scope="col">Acciones</th></tr></thead>
        <tbody><?php foreach ($catalog['items'] as $record): ?><tr>
            <td><?= (int) $record['id'] ?></td><td><span class="project-title"><?= admin_escapar($record['titulo']) ?></span></td><td><?= admin_escapar($record['oficina_responsable'] ?? '') ?></td>
            <td><span class="project-status<?= (int) $record['visible'] === 1 ? ' project-status-visible' : '' ?>"><?= (int) $record['visible'] === 1 ? 'Visible' : 'Oculto' ?></span></td>
            <td><?= (int) $record['orden'] ?></td><td><?= admin_escapar($record['updated_at']) ?></td>
            <td><div class="project-actions"><a class="admin-button" href="editar.php?id=<?= (int) $record['id'] ?>">Editar</a>
                <form method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="accion" value="visibilidad"><input type="hidden" name="id" value="<?= (int) $record['id'] ?>"><input type="hidden" name="visible" value="<?= (int) $record['visible'] === 1 ? '0' : '1' ?>"><button class="admin-button" type="submit"><?= (int) $record['visible'] === 1 ? 'Ocultar' : 'Hacer visible' ?></button></form>
                <?php if (($user['rol'] ?? null) === 'Administrador'): ?><form method="post" action="eliminar.php" onsubmit="return window.confirm('¿Eliminar este trámite definitivamente? Esta acción no se puede deshacer.');"><input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>"><input type="hidden" name="id" value="<?= (int) $record['id'] ?>"><button class="admin-button project-image-delete" type="submit">Eliminar</button></form><?php endif; ?>
            </div></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($catalog['pages'] > 1): ?><nav class="project-actions" aria-label="Paginación de trámites">
        <?php if ($catalog['page'] > 1): ?><a class="admin-button" href="index.php?pagina=<?= $catalog['page'] - 1 ?>">Anterior</a><?php endif; ?>
        <span>Página <?= $catalog['page'] ?> de <?= $catalog['pages'] ?></span>
        <?php if ($catalog['page'] < $catalog['pages']): ?><a class="admin-button" href="index.php?pagina=<?= $catalog['page'] + 1 ?>">Siguiente</a><?php endif; ?>
    </nav><?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
