<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/project_content.php';
require_once __DIR__ . '/../includes/project_images.php';

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$identifier = $_GET['id'] ?? null;
$validId = is_string($identifier) && preg_match('/\A[1-9][0-9]*\z/', $identifier) === 1
    && filter_var($identifier, FILTER_VALIDATE_INT) !== false;
$project = null;
$gallery = [];
$unavailable = false;
$backUrl = proyectos_publicos_regreso($_GET);
if ($validId) {
    try {
        $pdo = obtener_conexion();
        $statement = $pdo->prepare(
            'SELECT p.id, p.titulo, p.resumen, p.descripcion, p.ubicacion, p.fecha_inicio, p.fecha_finalizacion, '
            . 'a.id AS imagen_principal_id, a.ruta AS imagen_principal_ruta, '
            . 'a.nombre_almacenado AS imagen_principal_nombre, a.texto_alternativo AS imagen_principal_alt '
            . 'FROM proyectos p LEFT JOIN archivos a ON a.id = ('
            . 'SELECT ap.archivo_id FROM archivos_proyectos ap WHERE ap.proyecto_id = p.id AND ap.es_principal = 1 '
            . 'ORDER BY ap.orden, ap.archivo_id LIMIT 1) WHERE p.id = :id AND p.visible = 1 LIMIT 1'
        );
        $statement->execute(['id' => (int) $identifier]);
        $project = $statement->fetch() ?: null;
        if (is_array($project)) $gallery = proyectos_publicos_fotografias($pdo, [$project])[(int) $project['id']] ?? [];
    } catch (Throwable) {
        $unavailable = true;
        $project = null;
    }
}
http_response_code($unavailable ? 503 : (is_array($project) ? 200 : 404));
$detailPageTitle = is_array($project) ? (string) $project['titulo'] : 'Proyecto no disponible';
require __DIR__ . '/../includes/header.php';
?>
<main id="contenido-principal" class="project-detail-page">
    <section class="internal-hero" aria-labelledby="project-detail-title">
        <div class="internal-hero-pattern" aria-hidden="true"></div>
        <div class="container position-relative">
            <p class="eyebrow"><span></span> Proyectos municipales</p>
            <h1 id="project-detail-title" class="internal-hero-title"><?= $escape(is_array($project) ? (string) $project['titulo'] : ($unavailable ? 'No es posible cargar este proyecto' : 'Proyecto no disponible')) ?></h1>
            <?php if (!is_array($project)): ?>
                <p class="internal-hero-lead" role="status"><?= $unavailable ? 'En este momento no es posible cargar la información. Intenta nuevamente más tarde.' : 'El proyecto solicitado no existe o no está disponible.' ?></p>
                <a class="btn btn-primary-custom" href="<?= $escape($backUrl) ?>">Volver a Proyectos</a>
            <?php endif; ?>
        </div>
    </section>
    <?php if (is_array($project)): ?>
        <?php
        $mainImage = archivos_imagen_url_segura(['ruta' => $project['imagen_principal_ruta'], 'nombre_almacenado' => $project['imagen_principal_nombre']], '../');
        $mainAlt = trim((string) ($project['imagen_principal_alt'] ?? '')) ?: (string) $project['titulo'];
        $metadata = [];
        if (trim((string) ($project['ubicacion'] ?? '')) !== '') $metadata['Ubicación'] = (string) $project['ubicacion'];
        foreach (['fecha_inicio' => 'Inicio', 'fecha_finalizacion' => 'Finalización'] as $field => $label) {
            $date = is_string($project[$field] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $project[$field]) : false;
            if ($date && $date->format('Y-m-d') === $project[$field]) $metadata[$label] = $date->format('d/m/Y');
        }
        ?>
        <section class="project-detail-section" aria-labelledby="project-information-title">
            <div class="container">
                <a class="project-link" href="<?= $escape($backUrl) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a Proyectos</a>
                <div class="row g-4 mt-3 align-items-start">
                    <?php if ($mainImage !== null): ?>
                        <div class="col-lg-6"><figure class="project-detail-photo"><img src="<?= $escape($mainImage) ?>"<?= archivos_imagen_atributos_publicos($mainImage, '(min-width: 992px) 50vw, 100vw') ?> alt="<?= $escape($mainAlt) ?>" decoding="async"></figure></div>
                    <?php endif; ?>
                    <div class="col<?= $mainImage !== null ? '-lg-6' : '-12' ?>">
                        <article class="project-detail-information">
                            <p class="section-label">Proyecto municipal</p>
                            <h2 id="project-information-title">Información del proyecto</h2>
                            <?php proyectos_publicos_renderizar_contenido($project, true); ?>
                            <?php if ($metadata !== []): ?><dl class="project-meta">
                                <?php foreach ($metadata as $label => $value): ?><div><dt><?= $escape($label) ?></dt><dd><?= $escape($value) ?></dd></div><?php endforeach; ?>
                            </dl><?php endif; ?>
                        </article>
                    </div>
                </div>
                <?php proyectos_publicos_renderizar_fotografias($project, $gallery); ?>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
