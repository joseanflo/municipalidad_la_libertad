<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Método no permitido.');
}
try {
    $documents = documentos_listar($pdo);
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar el listado de documentos. Intenta nuevamente más tarde.');
}
$message = admin_sesion_consumir('documentos_mensaje');
$pageTitle = 'Documentos';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="documents-title">
    <div class="content-toolbar">
        <div><p class="eyebrow">Gestión del portal</p><h1 id="documents-title">Documentos</h1></div>
        <a class="admin-button admin-button-primary" href="crear.php">Registrar documento</a>
    </div>
    <?php if (is_string($message)): ?><p class="admin-alert" role="status"><?= admin_escapar($message) ?></p><?php endif; ?>
    <?php if ($documents === []): ?>
        <div class="empty-state"><h2>No hay documentos registrados.</h2><p>Registra un PDF y sus datos para incorporarlo al catálogo.</p></div>
    <?php else: ?>
        <div class="project-table-wrap">
            <table class="project-table">
                <thead><tr><th scope="col">ID</th><th scope="col">Título</th><th scope="col">Categoría</th><th scope="col">PDF</th><th scope="col">Tamaño</th><th scope="col">Visibilidad</th><th scope="col">Orden</th><th scope="col">Creación</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                    <?php foreach ($documents as $document): ?>
                        <tr>
                            <td><?= (int) $document['id'] ?></td>
                            <td><span class="project-title"><?= admin_escapar((string) $document['titulo']) ?></span></td>
                            <td><?= admin_escapar((string) $document['categoria']) ?></td>
                            <td><?= admin_escapar((string) $document['nombre_original']) ?></td>
                            <td><?= admin_escapar(number_format((int) $document['tamano_bytes'] / 1000000, 2, ',', '.')) ?> MB</td>
                            <td><span class="project-status<?= (int) $document['visible'] === 1 ? ' project-status-visible' : '' ?>"><?= (int) $document['visible'] === 1 ? 'Visible' : 'Oculto' ?></span></td>
                            <td><?= (int) $document['orden'] ?></td>
                            <td><?= admin_escapar((string) $document['created_at']) ?></td>
                            <td><div class="project-actions">
                                <a class="admin-button" href="editar.php?id=<?= (int) $document['id'] ?>">Editar</a>
                                <?php if (($user['rol'] ?? null) === 'Administrador'): ?>
                                    <form method="post" action="eliminar.php" data-document-delete>
                                        <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $document['id'] ?>">
                                        <button class="admin-button project-image-delete" type="submit">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php if (($user['rol'] ?? null) === 'Administrador'): ?>
    <dialog class="admin-unsaved-dialog" id="document-delete-dialog" aria-labelledby="document-delete-title" aria-describedby="document-delete-message">
        <h2 id="document-delete-title">Eliminar documento</h2>
        <p id="document-delete-message">¿Está seguro de que desea eliminar permanentemente este documento? Esta acción no se puede deshacer.</p>
        <div class="admin-unsaved-actions"><button class="admin-button admin-button-primary" type="button" data-delete-cancel>Cancelar</button><button class="admin-button project-image-delete" type="button" data-delete-confirm>Eliminar definitivamente</button></div>
    </dialog>
    <script src="../assets/js/document_delete.js" defer></script>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
