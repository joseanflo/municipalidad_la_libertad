<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/image_paths.php';

function programa_publico_escapar(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$slug = $_GET['slug'] ?? null;
$program = null;
$gallery = [];
$programUnavailable = false;
$slugIsValid = is_string($slug)
	&& $slug !== ''
	&& strlen($slug) <= 220
	&& preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1;

if ($slugIsValid) {
	try {
		$pdo = obtener_conexion();
		$statement = $pdo->prepare(
			'SELECT p.id, p.titulo, p.resumen, p.descripcion, '
			. 'a.id AS imagen_principal_id, a.ruta AS imagen_principal_ruta, '
			. 'a.nombre_almacenado AS imagen_principal_nombre, a.texto_alternativo AS imagen_principal_alt '
			. 'FROM programas p '
			. 'LEFT JOIN archivos a ON a.id = ('
			. 'SELECT ap.archivo_id FROM archivos_programas ap '
			. 'WHERE ap.programa_id = p.id AND ap.es_principal = 1 '
			. 'ORDER BY ap.orden ASC, ap.archivo_id ASC LIMIT 1'
			. ') '
			. 'WHERE p.slug = :slug AND p.visible = 1 LIMIT 1'
		);
		$statement->execute(['slug' => $slug]);
		$program = $statement->fetch() ?: null;

		if (is_array($program)) {
			$gallerySql =
				'SELECT a.ruta, a.nombre_almacenado, a.texto_alternativo '
				. 'FROM archivos_programas ap INNER JOIN archivos a ON a.id = ap.archivo_id '
				. 'WHERE ap.programa_id = :programa_id';
			$galleryParameters = ['programa_id' => (int) $program['id']];
			if ($program['imagen_principal_id'] !== null) {
				$gallerySql .= ' AND ap.archivo_id <> :principal_id';
				$galleryParameters['principal_id'] = (int) $program['imagen_principal_id'];
			}
			$gallerySql .= ' ORDER BY ap.orden ASC, ap.archivo_id ASC';
			$statement = $pdo->prepare($gallerySql);
			$statement->execute($galleryParameters);
			$gallery = $statement->fetchAll();
			$validGallery = [];
			foreach ($gallery as $image) {
				$image['url'] = archivos_imagen_url_segura($image, '../');
				if ($image['url'] !== null) {
					$validGallery[] = $image;
				}
			}
			$gallery = $validGallery;
		}
	} catch (Throwable) {
		$programUnavailable = true;
	}
}

if (!$slugIsValid || (!$programUnavailable && !is_array($program))) {
	http_response_code(404);
} elseif ($programUnavailable) {
	http_response_code(503);
}

$detailPageTitle = !$programUnavailable && is_array($program) ? (string) $program['titulo'] : null;
require_once __DIR__ . '/../includes/header.php';
?>

<main id="contenido-principal" class="program-detail-page">
	<?php if ($programUnavailable || !is_array($program)): ?>
		<section class="internal-hero" aria-labelledby="program-detail-message-title">
			<div class="internal-hero-pattern" aria-hidden="true"></div>
			<div class="container position-relative">
				<p class="eyebrow"><span></span> Programas municipales</p>
				<h1 id="program-detail-message-title" class="internal-hero-title">
					<?= $programUnavailable ? 'No es posible cargar este programa' : 'Programa no disponible' ?>
				</h1>
				<p class="internal-hero-lead" role="status">
					<?= $programUnavailable
						? 'En este momento no es posible cargar la información. Intenta nuevamente más tarde.'
						: 'El programa solicitado no existe o no está disponible.' ?>
				</p>
				<a class="btn btn-primary-custom" href="programas.php#programas-municipales">Volver a Programas <i class="bi bi-arrow-left" aria-hidden="true"></i></a>
			</div>
		</section>
	<?php else: ?>
		<section class="internal-hero" aria-labelledby="program-detail-title">
			<div class="internal-hero-pattern" aria-hidden="true"></div>
			<div class="container position-relative">
				<p class="eyebrow reveal-up"><span></span> Programas municipales</p>
				<h1 id="program-detail-title" class="internal-hero-title reveal-up reveal-delay-1"><?= programa_publico_escapar((string) $program['titulo']) ?></h1>
				<?php if (trim((string) ($program['resumen'] ?? '')) !== ''): ?>
					<p class="internal-hero-lead reveal-up reveal-delay-2"><?= programa_publico_escapar(trim((string) $program['resumen'])) ?></p>
				<?php endif; ?>
			</div>
		</section>

		<section class="program-list-section" aria-labelledby="program-detail-content-title">
			<div class="container">
				<a class="program-link" href="programas.php#programas-municipales"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a Programas</a>
				<div class="row g-4 mt-3 align-items-start">
					<?php
					$mainImage = $program['imagen_principal_id'] !== null
						? archivos_imagen_url_segura([
							'ruta' => $program['imagen_principal_ruta'],
							'nombre_almacenado' => $program['imagen_principal_nombre'],
						], '../')
						: null;
					$mainAlt = trim((string) ($program['imagen_principal_alt'] ?? ''));
					if ($mainAlt === '') {
						$mainAlt = (string) $program['titulo'];
					}
					?>
					<?php if ($mainImage !== null): ?>
						<div class="col-lg-6">
							<div class="program-placeholder program-placeholder--image program-detail-photo">
								<img src="<?= programa_publico_escapar($mainImage) ?>"<?= archivos_imagen_atributos_publicos($mainImage, '(min-width: 992px) 50vw, 100vw') ?> alt="<?= programa_publico_escapar($mainAlt) ?>">
							</div>
						</div>
					<?php endif; ?>
					<div class="col<?= $mainImage !== null ? '-lg-6' : '-12' ?>">
						<article class="program-card program-detail-copy">
							<div class="program-card-body">
								<p class="card-kicker">Programa municipal</p>
								<h2 id="program-detail-content-title">Información del programa</h2>
								<?php if (trim((string) ($program['descripcion'] ?? '')) !== ''): ?>
									<div class="program-detail-description"><?= nl2br(programa_publico_escapar(trim((string) $program['descripcion']))) ?></div>
								<?php endif; ?>
							</div>
						</article>
					</div>
				</div>

				<?php if ($gallery !== []): ?>
					<section class="program-detail-gallery" aria-labelledby="program-gallery-title">
						<div class="section-heading"><p class="section-label">Galería</p><h2 id="program-gallery-title">Imágenes del programa</h2></div>
						<div class="row g-4">
							<?php foreach ($gallery as $image): ?>
								<?php
								$imageAlt = trim((string) ($image['texto_alternativo'] ?? ''));
								if ($imageAlt === '') {
									$imageAlt = (string) $program['titulo'];
								}
								?>
								<div class="col-sm-6 col-lg-4">
									<div class="program-placeholder program-placeholder--image">
										<img src="<?= programa_publico_escapar((string) $image['url']) ?>"<?= archivos_imagen_atributos_publicos((string) $image['url'], '(min-width: 992px) 33vw, (min-width: 576px) 50vw, 100vw') ?> alt="<?= programa_publico_escapar($imageAlt) ?>" loading="lazy">
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
