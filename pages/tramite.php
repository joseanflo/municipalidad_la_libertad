<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/tramites_public.php';
$id = tramites_publicos_id($_GET['id'] ?? null);
$tramite = null; $unavailable = false;
if ($id === null) http_response_code(404);
else {
    try { $tramite = tramites_publicos_obtener(obtener_conexion(), $id); if ($tramite === null) http_response_code(404); }
    catch (Throwable) { $unavailable = true; http_response_code(503); }
}
$detailPageTitle = !$unavailable && is_array($tramite) ? (string) $tramite['titulo'] : null;
require_once __DIR__ . '/../includes/header.php';
?>
<main id="contenido-principal" class="tramite-detail-page">
    <section class="internal-hero" aria-labelledby="tramite-title">
        <div class="internal-hero-pattern" aria-hidden="true"></div>
        <div class="container position-relative"><div class="row"><div class="col-lg-8 col-xl-7">
            <p class="eyebrow"><span></span> Trámites municipales</p>
            <h1 id="tramite-title" class="internal-hero-title"><?= tramites_publicos_escapar($unavailable ? 'Servicio temporalmente no disponible' : ($tramite['titulo'] ?? 'Trámite no encontrado')) ?></h1>
        </div></div></div>
    </section>
    <section class="procedure-section" aria-label="Información del trámite"><div class="container">
        <?php if ($unavailable): ?><p role="status">No fue posible cargar la información. Intente nuevamente más tarde.</p>
        <?php elseif ($tramite === null): ?><p>No se encontró el trámite solicitado.</p>
        <?php else: ?>
        <div class="row g-4">
            <?php foreach (['descripcion' => 'Descripción', 'requisitos' => 'Requisitos', 'procedimiento' => 'Procedimiento', 'oficina_responsable' => 'Oficina responsable', 'horario_atencion' => 'Horario de atención', 'costo' => 'Costo', 'plazo' => 'Plazo'] as $field => $label): $value = trim((string) ($tramite[$field] ?? '')); if ($value === '') continue; ?>
            <div class="<?= $field === 'descripcion' ? 'col-12' : 'col-lg-6' ?>"><section class="procedure-card" aria-labelledby="tramite-<?= $field ?>"><h2 id="tramite-<?= $field ?>"><?= $label ?></h2><p class="tramite-detail-text"><?= nl2br(tramites_publicos_escapar($value), false) ?></p></section></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <a class="procedure-link mt-4" href="servicios.php#tramites"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a Trámites municipales</a>
    </div></section>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
