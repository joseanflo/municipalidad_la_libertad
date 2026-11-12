<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/image_paths.php';
require_once __DIR__ . '/../includes/facebook_post.php';

function programas_publicos_escapar(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function programas_publicos_extracto(mixed $resumen, mixed $descripcion): string
{
	$summary = is_string($resumen) ? trim($resumen) : '';
	if ($summary !== '') {
		return $summary;
	}

	$description = is_string($descripcion) ? trim($descripcion) : '';
	if ($description === '') {
		return '';
	}

	$plainText = preg_replace('/\s+/u', ' ', $description);
	if (!is_string($plainText)) {
		$plainText = preg_replace('/\s+/', ' ', $description) ?: $description;
	}
	if (preg_match('/\A.{0,220}/us', $plainText, $matches) !== 1) {
		return '';
	}

	$excerpt = trim($matches[0]);
	if ($excerpt !== $plainText) {
		$lastSpace = strrpos($excerpt, ' ');
		if (is_int($lastSpace) && $lastSpace > 0) {
			$excerpt = substr($excerpt, 0, $lastSpace);
		}
		$excerpt = rtrim($excerpt) . '...';
	}

	return $excerpt;
}

$programs = [];
$programsUnavailable = false;
$programPageSize = 9;
$programPage = 1;
$programTotalPages = 1;
$requestedProgramPage = $_GET['programas_pagina'] ?? '1';
if (is_string($requestedProgramPage) && preg_match('/\A[1-9][0-9]*\z/', $requestedProgramPage) === 1) {
	$validatedProgramPage = filter_var($requestedProgramPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
	if (is_int($validatedProgramPage)) $programPage = $validatedProgramPage;
}
try {
	$pdo = obtener_conexion();
	$programTotal = (int) $pdo->query('SELECT COUNT(*) FROM programas WHERE visible = 1')->fetchColumn();
	$programTotalPages = max(1, (int) ceil($programTotal / $programPageSize));
	$programPage = min($programPage, $programTotalPages);
	$statement = $pdo->prepare(
		'SELECT p.titulo, p.slug, p.resumen, p.descripcion, '
		. 'a.ruta, a.nombre_almacenado, a.texto_alternativo '
		. 'FROM programas p '
		. 'LEFT JOIN archivos a ON a.id = ('
		. 'SELECT ap.archivo_id FROM archivos_programas ap '
		. 'WHERE ap.programa_id = p.id AND ap.es_principal = 1 '
		. 'ORDER BY ap.orden ASC, ap.archivo_id ASC LIMIT 1'
		. ') '
		. 'WHERE p.visible = 1 '
		. 'ORDER BY p.orden ASC, p.updated_at DESC, p.id DESC LIMIT :limit OFFSET :offset'
	);
	$statement->bindValue(':limit', $programPageSize, PDO::PARAM_INT);
	$statement->bindValue(':offset', ($programPage - 1) * $programPageSize, PDO::PARAM_INT);
	$statement->execute();
	$programs = $statement->fetchAll();
} catch (Throwable) {
	$programsUnavailable = true;
}

$ommPosts = [];
$ommUnavailable = false;
$ommPage = filter_var($_GET['omm_pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$ommPage = $ommPage === false ? 1 : $ommPage;
$ommTotalPages = 1;
try {
	$ommFeed = facebook_publico_obtener_pagina($pdo ?? obtener_conexion(), 'omm', $ommPage, 6);
	$ommPosts = $ommFeed['items'];
	$ommPage = $ommFeed['page'];
	$ommTotalPages = $ommFeed['total_pages'];
} catch (Throwable) {
	$ommUnavailable = true;
}

if ($programsUnavailable && $ommUnavailable) http_response_code(503);

require_once __DIR__ . '/../includes/header.php';
?>

<main id="contenido-principal" class="programs-page">
	<section class="internal-hero" aria-labelledby="programs-title">
		<div class="internal-hero-pattern" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> Desarrollo social</p>
					<h1 id="programs-title" class="internal-hero-title reveal-up reveal-delay-1">Programas <em>Municipales</em></h1>
					<p class="internal-hero-lead reveal-up reveal-delay-2">Conozca los programas e iniciativas orientados al bienestar y desarrollo de nuestra comunidad.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="programs-intro-section" aria-labelledby="programs-intro-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up"><p class="section-label">Programas municipales</p><h2 id="programs-intro-title">Trabajando por nuestra comunidad</h2></div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1"><div class="programs-intro-copy"><span class="accent-line" aria-hidden="true"></span><p>En este espacio se presentarán los programas municipales y las iniciativas de atención a la población.</p></div></div>
			</div>
		</div>
	</section>

	<section class="program-list-section" aria-labelledby="program-list-title">
		<div id="programas-municipales" class="container">
			<div class="section-heading reveal-up"><p class="section-label">Programas municipales</p><h2 id="program-list-title">Conozca nuestros programas</h2></div>
			<div class="row g-4">
				<?php if ($programsUnavailable): ?>
					<div class="col-12"><p class="projects-empty-note" role="status">En este momento no es posible cargar los programas. Intenta nuevamente más tarde.</p></div>
				<?php elseif ($programs === []): ?>
					<div class="col-12"><p class="projects-empty-note" role="status">Actualmente no hay programas disponibles.</p></div>
				<?php else: ?>
					<?php foreach ($programs as $programIndex => $program): ?>
						<?php
						$imageUrl = archivos_imagen_url_segura($program, '../');
						$imageAlt = trim((string) ($program['texto_alternativo'] ?? ''));
						if ($imageAlt === '') {
							$imageAlt = (string) $program['titulo'];
						}
						$summary = programas_publicos_extracto($program['resumen'] ?? null, $program['descripcion'] ?? null);
						?>
						<div class="col-lg-4 col-sm-6 reveal-up reveal-delay-<?= ($programIndex % 3) + 1 ?>">
							<article class="program-card">
								<div class="program-placeholder<?= $imageUrl !== null ? ' program-placeholder--image' : '' ?>">
									<?php if ($imageUrl !== null): ?>
										<img src="<?= programas_publicos_escapar($imageUrl) ?>"<?= archivos_imagen_atributos_publicos($imageUrl, '(min-width: 768px) 33vw, 100vw') ?> alt="<?= programas_publicos_escapar($imageAlt) ?>" loading="lazy">
									<?php else: ?>
										<i class="bi bi-image" aria-hidden="true"></i><span>Imagen no disponible</span>
									<?php endif; ?>
								</div>
								<div class="program-card-body">
									<p class="card-kicker">Programa municipal</p>
									<h3><?= programas_publicos_escapar((string) $program['titulo']) ?></h3>
									<?php if ($summary !== ''): ?><p><?= programas_publicos_escapar($summary) ?></p><?php endif; ?>
									<a class="program-link" href="programa.php?slug=<?= rawurlencode((string) $program['slug']) ?>">Ver programa <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
								</div>
							</article>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<?php if (!$programsUnavailable && $programTotalPages > 1): ?>
				<nav class="project-pagination" aria-label="Paginación de programas">
					<ul>
						<?php if ($programPage > 1): ?><li><a href="programas.php?programas_pagina=<?= $programPage - 1 ?>&amp;omm_pagina=<?= $ommPage ?>#programas-municipales" rel="prev">Anterior</a></li><?php endif; ?>
						<li><span aria-current="page">Página <?= $programPage ?> de <?= $programTotalPages ?></span></li>
						<?php if ($programPage < $programTotalPages): ?><li><a href="programas.php?programas_pagina=<?= $programPage + 1 ?>&amp;omm_pagina=<?= $ommPage ?>#programas-municipales" rel="next">Siguiente</a></li><?php endif; ?>
					</ul>
				</nav>
			<?php endif; ?>
		</div>
	</section>
	<section id="omm" class="omm-facebook-section" aria-labelledby="omm-title">
		<div class="container">
			<div class="section-heading reveal-up">
				<p class="section-label">Publicaciones oficiales</p>
				<h2 id="omm-title">Oficina Municipal de la Mujer (OMM)</h2>
			</div>
			<?php if ($ommUnavailable): ?>
				<p class="facebook-public-post-message" role="status">En este momento no es posible cargar las publicaciones de la OMM. Intenta nuevamente más tarde.</p>
			<?php elseif ($ommPosts === []): ?>
				<p class="facebook-public-post-message" role="status">Actualmente no hay publicaciones disponibles de la OMM.</p>
			<?php else: ?>
				<div class="facebook-post-grid" data-count="<?= count($ommPosts) ?>">
					<?php foreach ($ommPosts as $postIndex => $publication): ?>
						<div class="facebook-public-post-column reveal-up reveal-delay-<?= ($postIndex % 3) + 1 ?>">
							<?php facebook_publico_renderizar_publicacion($publication); ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php if ($ommTotalPages > 1): ?>
					<nav class="omm-pagination" aria-label="Paginación de publicaciones de la OMM">
						<?php if ($ommPage > 1): ?><a href="programas.php?omm_pagina=<?= $ommPage - 1 ?>&amp;programas_pagina=<?= $programPage ?>#omm" rel="prev">Anterior</a><?php endif; ?>
						<span>Página <?= $ommPage ?> de <?= $ommTotalPages ?></span>
						<?php if ($ommPage < $ommTotalPages): ?><a href="programas.php?omm_pagina=<?= $ommPage + 1 ?>&amp;programas_pagina=<?= $programPage ?>#omm" rel="next">Siguiente</a><?php endif; ?>
					</nav>
				<?php endif; ?>
				<script src="../assets/js/facebook_posts.js" defer></script>
			<?php endif; ?>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
