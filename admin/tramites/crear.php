<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/common.php';
tramites_metodo(['GET', 'POST']);
$values = tramites_valores_iniciales();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    tramites_csrf();
    [$values, $errors] = tramites_validar($_POST);
    if ($errors === []) {
        try { tramites_crear($pdo, $values, $user); tramites_redirigir('El trámite se registró correctamente.'); }
        catch (Throwable $e) { http_response_code(503); $errors['form'] = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'No se pudo completar el registro del trámite.'; }
    }
}
$pageTitle = 'Registrar trámite';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="tramite-form-title">
    <div class="content-toolbar"><div><p class="eyebrow">Gestión del portal</p><h1 id="tramite-form-title">Registrar trámite</h1></div></div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
