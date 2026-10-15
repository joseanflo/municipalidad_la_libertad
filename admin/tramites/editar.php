<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/common.php';
tramites_metodo(['GET', 'POST']);
$id = tramites_id($_GET['id'] ?? null, 404);
if ($_SERVER['REQUEST_METHOD'] === 'POST') tramites_csrf();
try { $record = tramites_obtener($pdo, $id); }
catch (Throwable) { http_response_code(503); exit('No se pudo cargar el trámite.'); }
if ($record === null) { http_response_code(404); exit('No se encontró el trámite solicitado.'); }
$values = tramites_valores_iniciales();
foreach ($values as $field => $value) $values[$field] = (string) ($record[$field] ?? '');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$values, $errors] = tramites_validar($_POST);
    if ($errors === []) {
        try {
            $changed = tramites_actualizar($pdo, $id, $values, $user);
            tramites_redirigir($changed ? 'El trámite se actualizó correctamente.' : 'No se detectaron cambios.');
        } catch (Throwable $e) { http_response_code(503); $errors['form'] = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'No se pudo completar la actualización del trámite.'; }
    }
}
$isEditing = true;
$formAction = 'editar.php?id=' . $id;
$pageTitle = 'Editar trámite';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="tramite-form-title">
    <div class="content-toolbar"><div><p class="eyebrow">Gestión del portal</p><h1 id="tramite-form-title">Editar trámite</h1></div></div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
