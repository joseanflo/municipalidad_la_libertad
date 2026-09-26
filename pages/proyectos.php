<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

function proyectos_publicos_escapar(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function proyectos_publicos_imagen_url(mixed $ruta, mixed $nombreAlmacenado): ?string
{
	if (
		!is_string($ruta)
		|| !is_string($nombreAlmacenado)
		|| preg_match('#\Auploads/proyectos/([a-f0-9]{32}\.(?:jpg|png|webp))\z#', $ruta, $matches) !== 1
		|| $matches[1] !== $nombreAlmacenado
	) {
		return null;
	}

	$projectRoot = dirname(__DIR__);
	$uploadsDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads';
	$managedDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos';
	$realProjectRoot = realpath($projectRoot);
	$realUploadsDirectory = realpath($uploadsDirectory);
	$realManagedDirectory = realpath($managedDirectory);
	if (
		$realProjectRoot === false
		|| $realUploadsDirectory === false
		|| $realManagedDirectory === false
		|| is_link($uploadsDirectory)
		|| is_link($managedDirectory)
		|| strcasecmp($realUploadsDirectory, $realProjectRoot . DIRECTORY_SEPARATOR . 'uploads') !== 0
		|| strcasecmp($realManagedDirectory, $realUploadsDirectory . DIRECTORY_SEPARATOR . 'proyectos') !== 0
	) {
		return null;
	}

	$physicalPath = $realManagedDirectory . DIRECTORY_SEPARATOR . $matches[1];
	if (is_link($physicalPath)) {
		return null;
	}

	$realPhysicalPath = realpath($physicalPath);
	if (
		$realPhysicalPath === false
		|| !is_file($realPhysicalPath)
		|| strcasecmp(dirname($realPhysicalPath), $realManagedDirectory) !== 0
	) {
		return null;
	}

	return '../uploads/proyectos/' . rawurlencode($matches[1]);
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
$currentPage = 1;
$projectsUnavailable = false;
try {
	$pdo = obtener_conexion();
	$projectSelection =
		'SELECT p.id, p.titulo, p.resumen, p.descripcion, p.ubicacion, p.fecha_inicio, p.fecha_finalizacion, '
		. 'a.ruta AS imagen_principal_ruta, a.nombre_almacenado AS imagen_principal_nombre '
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
		$currentPage = min($requestedPage, $totalPages);
		$offset = ($currentPage - 1) * $pageSize;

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
		$featuredDescription = trim((string) ($featuredProject['resumen'] ?? ''));
		if ($featuredDescription === '') {
			$featuredDescription = trim((string) ($featuredProject['descripcion'] ?? ''));
		}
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
							<img src="<?= proyectos_publicos_escapar($featuredImage) ?>" alt="<?= proyectos_publicos_escapar((string) $featuredProject['titulo']) ?>" loading="eager">
						<?php else: ?>
							<i class="bi bi-image" aria-hidden="true"></i><span>Imagen no disponible</span>
						<?php endif; ?>
					</div>
				</div>
				<div class="col-lg-5 reveal-up reveal-delay-1">
					<p class="section-label">Proyecto destacado</p>
					<h2 id="featured-project-title"><?= proyectos_publicos_escapar((string) $featuredProject['titulo']) ?></h2>
					<?php if ($featuredDescription !== ''): ?><p class="project-copy"><?= proyectos_publicos_escapar($featuredDescription) ?></p><?php endif; ?>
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
			<div class="row g-4">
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
					$projectDescription = trim((string) ($project['resumen'] ?? ''));
					if ($projectDescription === '') {
						$projectDescription = trim((string) ($project['descripcion'] ?? ''));
					}
					?>
					<div class="col-md-4 reveal-up reveal-delay-<?= ($projectIndex % 3) + 1 ?>">
						<article class="project-card">
							<div class="project-photo project-photo--card"<?= $projectImage === null ? ' role="img" aria-label="Imagen no disponible para el proyecto"' : '' ?>>
								<?php if ($projectImage !== null): ?>
									<img src="<?= proyectos_publicos_escapar($projectImage) ?>" alt="<?= proyectos_publicos_escapar((string) $project['titulo']) ?>" loading="lazy">
								<?php else: ?>
									<i class="bi bi-image" aria-hidden="true"></i><span>Imagen no disponible</span>
								<?php endif; ?>
							</div>
							<p class="card-kicker">Proyecto</p>
							<h3><?= proyectos_publicos_escapar((string) $project['titulo']) ?></h3>
							<?php if ($projectDescription !== ''): ?><p><?= proyectos_publicos_escapar($projectDescription) ?></p><?php endif; ?>
						</article>
					</div>
				<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<?php if (!$projectsUnavailable && $totalPages > 1): ?>
				<?php
				$paginationStart = max(1, $currentPage - 2);
				$paginationEnd = min($totalPages, $currentPage + 2);
				?>
				<nav class="project-pagination" aria-label="Paginación de obras y proyectos">
					<ul>
						<?php if ($currentPage > 1): ?>
							<li><a href="?pagina=<?= $currentPage - 1 ?>#obras-proyectos" rel="prev">Anterior</a></li>
						<?php endif; ?>
						<?php if ($paginationStart > 1): ?>
							<li><a href="?pagina=1#obras-proyectos" aria-label="Página 1">1</a></li>
							<?php if ($paginationStart > 2): ?><li class="project-pagination-gap" aria-hidden="true">…</li><?php endif; ?>
						<?php endif; ?>
						<?php for ($pageNumber = $paginationStart; $pageNumber <= $paginationEnd; $pageNumber++): ?>
							<?php if ($pageNumber === $currentPage): ?>
								<li><span class="is-current" aria-current="page"><?= $pageNumber ?></span></li>
							<?php else: ?>
								<li><a href="?pagina=<?= $pageNumber ?>#obras-proyectos" aria-label="Página <?= $pageNumber ?>"><?= $pageNumber ?></a></li>
							<?php endif; ?>
						<?php endfor; ?>
						<?php if ($paginationEnd < $totalPages): ?>
							<?php if ($paginationEnd < $totalPages - 1): ?><li class="project-pagination-gap" aria-hidden="true">…</li><?php endif; ?>
							<li><a href="?pagina=<?= $totalPages ?>#obras-proyectos" aria-label="Página <?= $totalPages ?>"><?= $totalPages ?></a></li>
						<?php endif; ?>
						<?php if ($currentPage < $totalPages): ?>
							<li><a href="?pagina=<?= $currentPage + 1 ?>#obras-proyectos" rel="next">Siguiente</a></li>
						<?php endif; ?>
					</ul>
				</nav>
			<?php endif; ?>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
