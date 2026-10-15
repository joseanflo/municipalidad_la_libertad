<?php
declare(strict_types=1);
require_once __DIR__.'/includes/common.php';
try { mensajes_exigir_administrador($user); }
catch (DomainException) { http_response_code(403); exit('No tienes permisos para eliminar mensajes.'); }
mensajes_metodo(['GET','POST']);
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && !admin_validar_csrf($_POST['csrf_token'] ?? null)) { http_response_code(400); exit('Solicitud no válida.'); }
try {
    $input = $post ? $_POST : $_GET;
    $id = mensajes_entero($input['id'] ?? null);
    $revision = mensajes_entero($input['revision'] ?? null, 0);
} catch (InvalidArgumentException) { http_response_code(400); exit('Solicitud no válida.'); }
$error = null;
if ($post) {
    if (($_POST['confirmacion'] ?? null) !== 'si') { http_response_code(400); exit('Debe confirmar la eliminación del mensaje.'); }
    try {
        mensajes_eliminar($pdo, $id, $revision, $user);
        admin_sesion_guardar('mensajes_aviso', 'El mensaje fue eliminado correctamente.');
        header('Location: index.php', true, 303); exit;
    } catch (DomainException | OutOfBoundsException $e) { http_response_code(409); $error = $e->getMessage(); }
    catch (Throwable) { http_response_code(503); exit('No se pudo confirmar la eliminación ni su recuperación. Solicite revisión antes de reintentar.'); }
} else {
    try {
        $record = mensajes_obtener($pdo, $id, $user);
        if ($record === null) { http_response_code(404); $error = 'El mensaje ya no está disponible.'; }
        elseif ((int)$record['revision'] !== $revision) { http_response_code(409); $error = 'Otro operador modificó el mensaje. Revise el detalle antes de confirmar su eliminación.'; }
    } catch (Throwable) { http_response_code(503); $error = 'No se pudo consultar el mensaje.'; }
}
$pageTitle = 'Eliminar mensaje'; require dirname(__DIR__).'/includes/header.php';
?>
<section class="mensajes-module" aria-labelledby="eliminar-mensaje-title">
    <div class="content-toolbar"><div><p class="eyebrow">Mensajes de contacto</p><h1 id="eliminar-mensaje-title">Eliminar mensaje</h1></div></div>
    <?php if ($error !== null): ?>
        <p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($error) ?></p>
        <a class="admin-button" href="index.php">Volver a mensajes</a>
    <?php else: ?>
        <form class="project-form" method="post" action="eliminar.php">
            <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="revision" value="<?= $revision ?>">
            <p>¿Está seguro de que desea eliminar este mensaje? Esta acción es permanente y no podrá deshacerse</p>
            <div class="project-form-actions">
                <a class="admin-button" href="ver.php?id=<?= $id ?>">Cancelar</a>
                <button class="admin-button project-image-delete" type="submit" name="confirmacion" value="si">Sí, eliminar mensaje</button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__).'/includes/footer.php'; ?>
