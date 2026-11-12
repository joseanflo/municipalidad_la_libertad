<?php

declare(strict_types=1);

require_once __DIR__ . '/image_paths.php';

/** Only the published projects already selected for this page may supply images. */
function proyectos_publicos_fotografias(PDO $pdo, array $projects): array
{
    $selected = [];
    foreach ($projects as $project) $selected[(int) $project['id']] = $project;
    if ($selected === []) return [];
    $marks = implode(',', array_fill(0, count($selected), '?'));
    $statement = $pdo->prepare(
        'SELECT ap.proyecto_id, a.id, a.ruta, a.nombre_almacenado, a.texto_alternativo '
        . 'FROM archivos_proyectos ap INNER JOIN archivos a ON a.id = ap.archivo_id '
        . 'INNER JOIN proyectos p ON p.id = ap.proyecto_id '
        . "WHERE p.visible = 1 AND p.id IN ($marks) ORDER BY ap.proyecto_id, ap.orden, ap.archivo_id"
    );
    $statement->execute(array_keys($selected));
    $images = [];
    $seen = [];
    foreach ($statement->fetchAll() as $image) {
        $id = (int) $image['proyecto_id'];
        if (!isset($selected[$id]) || (int) $image['id'] === (int) ($selected[$id]['imagen_principal_id'] ?? 0)) continue;
        $url = archivos_imagen_url_segura($image, '../');
        if ($url === null || isset($seen[$id][$url])) continue;
        $seen[$id][$url] = true;
        $image['url'] = $url;
        $images[$id][] = $image;
    }
    return $images;
}

function proyectos_publicos_renderizar_fotografias(array $project, array $images): void
{
    if ($images === []) return;
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<section class="project-detail-gallery" aria-labelledby="project-gallery-title"><div class="section-heading"><p class="section-label">Galería</p><h2 id="project-gallery-title">Imágenes del proyecto</h2></div><div class="project-photographs-grid">';
    foreach ($images as $image) {
        $alt = trim((string) ($image['texto_alternativo'] ?? ''));
        if ($alt === '') $alt = 'Fotografía adicional de ' . (string) $project['titulo'];
        echo '<figure><img src="', $escape($image['url']), '"', archivos_imagen_atributos_publicos($image['url'], '(min-width: 768px) 33vw, 100vw'), ' alt="', $escape($alt), '" loading="lazy" decoding="async"></figure>';
    }
    echo '</div></section>';
}
