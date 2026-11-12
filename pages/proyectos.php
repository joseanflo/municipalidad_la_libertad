<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/image_paths.php';
require_once __DIR__ . '/../includes/project_content.php';

function proyectos_publicos_escapar(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function proyectos_publicos_imagen_url(mixed $ruta, mixed $nombreAlmacenado): ?string
{
	return archivos_imagen_url_segura([
		'ruta' => $ruta,
		'nombre_almacenado' => $nombreAlmacenado,
	], '../');
}

function proyectos_publicos_fecha(mixed $value): ?string
{
	if (!is_string($value) || $value === '') {
		return null;
	}

	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

	return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value
		? $date->format('d/m/Y')
		: null;
}

// Siete proyectos en una página completa: destacado + seis del catálogo.
$pageSize = 6;
$requestedPage = 1;
$pageParameter = $_GET['pagina'] ?? null;
if (is_string($pageParameter) && preg_match('/\A[1-9][0-9]*\z/', $pageParameter) === 1) {
	$validatedPage = filter_var($pageParameter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
	if (is_int($validatedPage)) {
		$requestedPage = $validatedPage;
	}
}

$featuredProject = null;
$otherProjects = [];
$totalOtherProjects = 0;
$totalPages = 1;
$projectPage = 1;
$projectsUnavailable = false;
try {
	$pdo = obtener_conexion();
	$projectSelection =
		'SELECT p.id, p.titulo, p.resumen, p.descripcion, p.ubicacion, p.fecha_inicio, p.fecha_finalizacion, '
		. 'a.id AS imagen_principal_id, a.ruta AS imagen_principal_ruta, a.nombre_almacenado AS imagen_principal_nombre '
		. 'FROM proyectos p '
		. 'LEFT JOIN archivos a ON a.id = ('
		. 'SELECT ap.archivo_id FROM archivos_proyectos ap '
		. 'WHERE ap.proyecto_id = p.id AND ap.es_principal = 1 '
		. 'ORDER BY ap.orden ASC, ap.archivo_id ASC LIMIT 1'
		. ') ';
	$projectOrder = 'ORDER BY p.orden ASC, p.created_at DESC, p.id DESC';

	$statement = $pdo->query(
		$projectSelection . 'WHERE p.visible = 1 ' . $projectOrder . ' LIMIT 1'
	);
	$featuredProject = $statement->fetch() ?: null;

	if (is_array($featuredProject)) {
		$statement = $pdo->query('SELECT COUNT(*) FROM proyectos WHERE visible = 1');
		$totalOtherProjects = max(0, (int) $statement->fetchColumn() - 1);
		$totalPages = max(1, (int) ceil($totalOtherProjects / $pageSize));
		$projectPage = min($requestedPage, $totalPages);
		$offset = ($projectPage - 1) * $pageSize;

		$statement = $pdo->prepare(
			$projectSelection . 'WHERE p.visible = 1 AND p.id <> :featured_id '
			. $projectOrder . ' LIMIT :page_size OFFSET :page_offset'
		);
		$statement->bindValue(':featured_id', (int) $featuredProject['id'], PDO::PARAM_INT);
		$statement->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
		$statement->bindValue(':page_offset', $offset, PDO::PARAM_INT);
		$statement->execute();
		$otherProjects = $statement->fetchAll();
	}
} catch (Throwable) {
	$projectsUnavailable = true;
	http_response_code(503);
	$featuredProject = null;
	$otherProjects = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<main id="contenido-principal" class="projects-page">
	<section class="internal-hero" aria-labelledby="projects-title">
		<div class="internal-hero-pattern" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> Gestión municipal</p>
					<h1 id="projects-title" class="internal-hero-title reveal-up reveal-delay-1">Proyectos <em>Municipales</em></h1>
					<p class="internal-hero-lead reveal-up reveal-delay-2">Conozca las obras y proyectos que contribuyen al desarrollo de nuestro municipio.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="projects-intro-section" aria-labelledby="projects-intro-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up"><p class="section-label">Desarrollo municipal</p><h2 id="projects-intro-title">Proyectos para nuestro municipio</h2></div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1"><div class="projects-intro-copy"><span class="accent-line" aria-hidden="true"></span><div><p>Conozca las obras y proyectos municipales que la Alcaldía mantiene visibles para la ciudadanía.</p></div></div></div>
			</div>
		</div>
	</section>

	<?php if (is_array($featuredProject)): ?>
	<section id="proyecto-destacado" class="featured-project-section" aria-labelledby="featured-project-title">
		<?php
		$featuredImage = proyectos_publicos_imagen_url(
			$featuredProject['imagen_principal_ruta'] ?? null,
			$featuredProject['imagen_principal_nombre'] ?? null
		);
		$featuredStart = proyectos_publicos_fecha($featuredProject['fecha_inicio'] ?? null);
		$featuredEnd = proyectos_publicos_fecha($featuredProject['fecha_finalizacion'] ?? null);
		$featuredPeriod = $featuredStart !== null && $featuredEnd !== null
			? $featuredStart . ' – ' . $featuredEnd
			: ($featuredStart ?? $featuredEnd);
		?>
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-7 reveal-up">
					<div class="project-photo project-photo--featured"<?= $featuredImage === null ? ' role="img" aria-label="Imagen no disponible para el proyecto"' : '' ?>>
						<?php if ($featuredImage !== null): ?>
							<img src="<?= proyectos_publicos_escapar($featuredImage) ?>"<?= archivos_imagen_atributos_publicos($featuredImage, '(min-width: 992px) 58vw, 100vw') ?> alt="<?= proyectos_publicos_escapar((string) $featuredProject['titulo']) ?>" loading="eager">
						<?php else: ?>
							<i class="bi bi-image" aria-hidden="true"></i><span>Imagen no disponible</span>
						<?php endif; ?>
					</div>
				</div>
				<div class="col-lg-5 reveal-up reveal-delay-1">
					<p class="section-label">Proyecto destacado</p>
					<h2 id="featured-project-title"><?= proyectos_publicos_escapar((string) $featuredProject['titulo']) ?></h2>
					<?php proyectos_publicos_renderizar_contenido($featuredProject); ?>
					<a class="project-link project-detail-link" href="proyecto.php?id=<?= (int) $featuredProject['id'] ?>&amp;pagina=<?= $projectPage ?>&amp;origen=destacado">Ver proyecto <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
					<?php if (!empty($featuredProject['ubicacion']) || $featuredPeriod !== null): ?>
						<dl class="project-meta">
							<?php if (!empty($featuredProject['ubicacion'])): ?><div><dt>Ubicación</dt><dd><?= proyectos_publicos_escapar((string) $featuredProject['ubicacion']) ?></dd></div><?php endif; ?>
							<?php if ($featuredPeriod !== null): ?><div><dt>Periodo</dt><dd><?= proyectos_publicos_escapar($featuredPeriod) ?></dd></div><?php endif; ?>
						</dl>
					<?php endif; ?>
					<?php if ($otherProjects !== []): ?><a class="project-link" href="#obras-proyectos">Ver otros proyectos <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
				</div>
			</div>
		</div>
	</section>
	<?php else: ?>
	<span id="proyecto-destacado" aria-hidden="true"></span>
	<?php endif; ?>

	<section id="obras-proyectos" class="project-gallery-section" aria-labelledby="project-gallery-title">
		<div class="container">
			<div class="section-heading reveal-up"><p class="section-label">Obras y proyectos</p><h2 id="project-gallery-title">Conozca nuestros proyectos</h2></div>
			<div class="row g-4 align-items-start">
				<?php if ($projectsUnavailable): ?>
					<div class="col-12"><p class="projects-empty-note" role="status">En este momento no es posible cargar los proyectos. Intenta nuevamente más tarde.</p></div>
				<?php elseif ($otherProjects === []): ?>
					<div class="col-12"><p class="projects-empty-note" role="status"><?= is_array($featuredProject) ? 'No hay otros proyectos disponibles por el momento.' : 'No hay proyectos visibles para mostrar.' ?></p></div>
				<?php else: ?>
				<?php foreach ($otherProjects as $projectIndex => $project): ?>
					<?php
					$projectImage = proyectos_publicos_imagen_url(
						$project['imagen_principal_ruta'] ?? null,
						$project['imagen_principal_nombre'] ?? null
					);
					?>
					<div class="col-md-4 reveal-up reveal-delay-<?= ($projectIndex % 3) + 1 ?>">
						<article class="project-card">
							<div class="project-photo project-photo--card"<?= $projectImage === null ? ' role="img" aria-label="Imagen no disponible para el proyecto"' : '' ?>>
								<?php if ($projectImage !== null): ?>
									<img src="<?= proyectos_publicos_escapar($projectImage) ?>"<?= archivos_imagen_atributos_publicos($projectImage, '(min-width: 768px) 33vw, 100vw') ?> alt="<?= proyectos_publicos_escapar((string) $project['titulo']) ?>" loading="lazy">
								<?php else: ?>
									<i class="bi bi-image" aria-hidden="true"></i><span>Imagen no disponible</span>
								<?php endif; ?>
							</div>
							<p class="card-kicker">Proyecto</p>
							<h3><?= proyectos_publicos_escapar((string) $project['titulo']) ?></h3>
							<?php proyectos_publicos_renderizar_contenido($project); ?>
							<a class="project-link project-detail-link" href="proyecto.php?id=<?= (int) $project['id'] ?>&amp;pagina=<?= $projectPage ?>&amp;origen=catalogo">Ver proyecto <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
						</article>
					</div>
				<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<?php if (!$projectsUnavailable && $totalPages > 1): ?>
				<?php
				$paginationStart = max(1, $projectPage - 2);
				$paginationEnd = min($totalPages, $projectPage + 2);
				?>
				<nav class="project-pagination" aria-label="Paginación de obras y proyectos">
					<ul>
						<?php if ($projectPage > 1): ?>
							<li><a href="?pagina=<?= $projectPage - 1 ?>#obras-proyectos" rel="prev">Anterior</a></li>
						<?php endif; ?>
						<?php if ($paginationStart > 1): ?>
							<li><a href="?pagina=1#obras-proyectos" aria-label="Página 1">1</a></li>
							<?php if ($paginationStart > 2): ?><li class="project-pagination-gap" aria-hidden="true">…</li><?php endif; ?>
						<?php endif; ?>
						<?php for ($pageNumber = $paginationStart; $pageNumber <= $paginationEnd; $pageNumber++): ?>
							<?php if ($pageNumber === $projectPage): ?>
								<li><span class="is-current" aria-current="page"><?= $pageNumber ?></span></li>
							<?php else: ?>
								<li><a href="?pagina=<?= $pageNumber ?>#obras-proyectos" aria-label="Página <?= $pageNumber ?>"><?= $pageNumber ?></a></li>
							<?php endif; ?>
						<?php endfor; ?>
						<?php if ($paginationEnd < $totalPages): ?>
							<?php if ($paginationEnd < $totalPages - 1): ?><li class="project-pagination-gap" aria-hidden="true">…</li><?php endif; ?>
							<li><a href="?pagina=<?= $totalPages ?>#obras-proyectos" aria-label="Página <?= $totalPages ?>"><?= $totalPages ?></a></li>
						<?php endif; ?>
						<?php if ($projectPage < $totalPages): ?>
							<li><a href="?pagina=<?= $projectPage + 1 ?>#obras-proyectos" rel="next">Siguiente</a></li>
						<?php endif; ?>
					</ul>
				</nav>
			<?php endif; ?>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
