<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/image_paths.php';

function noticias_publicas_escapar(string $value): string
{
	return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function noticias_publicas_extracto(mixed $summary, mixed $content, int $maxLength = 220): string
{
	$text = is_string($summary) && trim($summary) !== ''
		? trim($summary)
		: (is_string($content) ? trim($content) : '');
	$text = preg_replace('/<\s*(?:br\b[^>]*|\/(?:p|div|li|h[1-6]))\s*>/i', ' ', $text) ?? $text;
	$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
	$length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
	if ($length <= $maxLength) {
		return $text;
	}

	$excerpt = function_exists('mb_substr')
		? mb_substr($text, 0, $maxLength, 'UTF-8')
		: substr($text, 0, $maxLength);

	return rtrim($excerpt) . '...';
}

function noticias_publicas_fecha(mixed $value): ?DateTimeImmutable
{
	if (!is_string($value) || $value === '') {
		return null;
	}

	$date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

	return $date instanceof DateTimeImmutable ? $date : null;
}

function noticias_publicas_url_facebook_valida(string $url): bool
{
	$parts = parse_url($url);
	if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
		return false;
	}

	$host = strtolower((string) ($parts['host'] ?? ''));
	$allowedHosts = [
		'facebook.com',
		'www.facebook.com',
		'm.facebook.com',
		'mobile.facebook.com',
		'mbasic.facebook.com',
		'web.facebook.com',
		'touch.facebook.com',
		'fb.watch',
	];

	return in_array($host, $allowedHosts, true)
		&& !isset($parts['user'])
		&& !isset($parts['pass'])
		&& (!isset($parts['port']) || $parts['port'] === 443);
}

$newsItems = [];
$newsDetail = null;
$newsDetailImages = [];
$newsImagesById = [];
$newsUnavailable = false;
$page = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $page === false ? 1 : $page;
$pageSize = 9;
$totalPages = 1;
$requestedSlug = $_GET['slug'] ?? null;
$hasRequestedSlug = is_string($requestedSlug) && $requestedSlug !== '';

try {
	$pdo = obtener_conexion();

	if ($hasRequestedSlug) {
		$slugIsValid = strlen($requestedSlug) <= 220
			&& preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $requestedSlug) === 1;
		if (!$slugIsValid) {
			$newsDetail = null;
		} else {
			$statement = $pdo->prepare(
				'SELECT id, titulo, slug, resumen, contenido, fecha_publicacion '
				. 'FROM noticias WHERE slug = :slug AND visible = 1 LIMIT 1'
			);
			$statement->execute(['slug' => $requestedSlug]);
			$newsDetail = $statement->fetch() ?: null;

			if (is_array($newsDetail)) {
				$statement = $pdo->prepare(
					'SELECT a.id, a.nombre_original, a.ruta, a.nombre_almacenado, a.texto_alternativo, '
					. 'a.mime_type, a.tamano_bytes, an.es_principal, an.orden '
					. 'FROM archivos_noticias an INNER JOIN archivos a ON a.id = an.archivo_id '
					. 'WHERE an.noticia_id = :noticia_id ORDER BY an.orden, an.archivo_id'
				);
				$statement->execute(['noticia_id' => (int) $newsDetail['id']]);
				$newsDetailImages = $statement->fetchAll();
			}
		}
	} else {
		$ownCount = (int) $pdo->query('SELECT COUNT(*) FROM noticias WHERE visible = 1')->fetchColumn();
		$facebookCountStatement = $pdo->prepare(
			'SELECT COUNT(*) FROM publicaciones_facebook p '
			. 'INNER JOIN publicaciones_facebook_secciones s ON s.publicacion_facebook_id = p.id '
			. 'WHERE p.visible = 1 AND s.seccion = :section'
		);
		$facebookCountStatement->execute(['section' => 'noticias']);
		$totalItems = $ownCount + (int) $facebookCountStatement->fetchColumn();
		$totalPages = max(1, (int) ceil($totalItems / $pageSize));
		$page = min($page, $totalPages);
		$offset = ($page - 1) * $pageSize;

		$statement = $pdo->prepare(
			'SELECT * FROM ('
			. 'SELECT \'noticia\' AS tipo, n.id, n.titulo, n.slug, n.resumen, n.contenido, '
			. 'n.fecha_publicacion, n.orden, NULL AS url_publicacion '
			. 'FROM noticias n WHERE n.visible = 1 '
			. 'UNION ALL '
			. 'SELECT \'facebook\' AS tipo, p.id, '
			. 'COALESCE(NULLIF(p.titulo_descripcion, \'\'), \'Publicación de Facebook\') AS titulo, '
			. 'NULL AS slug, p.titulo_descripcion AS resumen, NULL AS contenido, '
			. 'p.fecha_publicacion, p.orden, p.url_publicacion '
			. 'FROM publicaciones_facebook p '
			. 'INNER JOIN publicaciones_facebook_secciones s ON s.publicacion_facebook_id = p.id '
			. 'WHERE p.visible = 1 AND s.seccion = :section'
			. ') AS feed '
			. 'ORDER BY feed.orden ASC, (feed.fecha_publicacion IS NULL) ASC, '
			. 'feed.fecha_publicacion DESC, feed.tipo ASC, feed.id DESC '
			. 'LIMIT :limit OFFSET :offset'
		);
		$statement->bindValue(':section', 'noticias', PDO::PARAM_STR);
		$statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
		$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
		$statement->execute();
		$newsItems = $statement->fetchAll();

		$newsIds = [];
		foreach ($newsItems as $item) {
			if ($item['tipo'] === 'noticia') {
				$newsIds[] = (int) $item['id'];
			}
		}

		if ($newsIds !== []) {
			$placeholders = [];
			$parameters = [];
			foreach ($newsIds as $index => $newsId) {
				$placeholder = 'news_id_' . $index;
				$placeholders[] = ':' . $placeholder;
				$parameters[$placeholder] = $newsId;
			}
			$statement = $pdo->prepare(
				'SELECT an.noticia_id, a.ruta, a.nombre_almacenado, a.texto_alternativo '
				. 'FROM archivos_noticias an INNER JOIN archivos a ON a.id = an.archivo_id '
				. 'WHERE an.es_principal = 1 AND an.noticia_id IN (' . implode(', ', $placeholders) . ') '
				. 'ORDER BY an.noticia_id, an.es_principal DESC, an.orden, an.archivo_id'
			);
			$statement->execute($parameters);
			foreach ($statement->fetchAll() as $image) {
				$newsId = (int) $image['noticia_id'];
				if (!isset($newsImagesById[$newsId])) {
					$image['url'] = archivos_imagen_url_segura($image, '../');
					if ($image['url'] !== null) {
						$newsImagesById[$newsId] = $image;
					}
				}
			}
		}
	}
} catch (Throwable) {
	$newsUnavailable = true;
	if ($hasRequestedSlug) {
		$newsDetail = null;
	}
	http_response_code(503);
}

if ($hasRequestedSlug && !$newsUnavailable && $newsDetail === null) {
	http_response_code(404);
}

require_once __DIR__ . '/../includes/header.php';
?>

<main id="contenido-principal" class="news-page">
	<?php if ($hasRequestedSlug): ?>
		<?php if ($newsDetail === null): ?>
			<section class="internal-hero" aria-labelledby="news-title">
				<div class="internal-hero-pattern" aria-hidden="true"></div>
				<div class="container position-relative">
					<p class="eyebrow reveal-up"><span></span> Comunicación institucional</p>
					<h1 id="news-title" class="internal-hero-title">Noticias</h1>
					<p class="internal-hero-lead" role="status">
						<?= $newsUnavailable ? 'En este momento no es posible cargar la noticia. Intenta nuevamente más tarde.' : 'La noticia solicitada no existe o no está disponible.' ?>
					</p>
					<a class="btn btn-primary-custom" href="noticias.php">Volver a Noticias</a>
				</div>
			</section>
		<?php else: ?>
			<section class="internal-hero" aria-labelledby="news-title">
				<div class="internal-hero-pattern" aria-hidden="true"></div>
				<div class="container position-relative">
					<p class="eyebrow reveal-up"><span></span> Comunicación institucional</p>
					<h1 id="news-title" class="internal-hero-title reveal-up"><?= noticias_publicas_escapar((string) $newsDetail['titulo']) ?></h1>
					<?php if (trim((string) ($newsDetail['resumen'] ?? '')) !== ''): ?>
						<p class="internal-hero-lead reveal-up reveal-delay-1"><?= noticias_publicas_escapar(trim((string) $newsDetail['resumen'])) ?></p>
					<?php endif; ?>
				</div>
			</section>

			<section class="news-detail-section" aria-labelledby="news-content-title">
				<div class="container news-detail-container">
					<a class="news-back-link" href="noticias.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver a Noticias</a>
					<?php
					$mainImage = null;
					$galleryImages = [];
					foreach ($newsDetailImages as $image) {
						$image['url'] = archivos_imagen_url_segura($image, '../');
						if ($image['url'] === null) {
							continue;
						}
						if ((int) $image['es_principal'] === 1) {
							if ($mainImage === null) {
								$mainImage = $image;
							}
						} else {
							$galleryImages[] = $image;
						}
					}
					$publicationDate = noticias_publicas_fecha($newsDetail['fecha_publicacion'] ?? null);
					?>
					<?php if ($publicationDate instanceof DateTimeImmutable): ?>
						<p class="news-detail-date"><time datetime="<?= noticias_publicas_escapar($publicationDate->format(DateTimeInterface::ATOM)) ?>"><?= noticias_publicas_escapar($publicationDate->format('d/m/Y H:i')) ?></time></p>
					<?php endif; ?>
					<?php if ($mainImage !== null): ?>
						<figure class="news-detail-main-image">
							<img src="<?= noticias_publicas_escapar((string) $mainImage['url']) ?>" alt="<?= noticias_publicas_escapar(trim((string) ($mainImage['texto_alternativo'] ?? '')) ?: (string) $newsDetail['titulo']) ?>">
						</figure>
					<?php endif; ?>
					<article class="news-detail-copy">
						<h2 id="news-content-title">Información de la noticia</h2>
						<div class="news-detail-content"><?= nl2br(noticias_publicas_escapar((string) $newsDetail['contenido'])) ?></div>
					</article>
					<?php if ($galleryImages !== []): ?>
						<section class="news-detail-gallery" aria-labelledby="news-gallery-title">
							<h2 id="news-gallery-title">Imágenes de la noticia</h2>
							<div class="news-gallery-grid">
								<?php foreach ($galleryImages as $image): ?>
									<figure class="news-gallery-item"><img src="<?= noticias_publicas_escapar((string) $image['url']) ?>" alt="<?= noticias_publicas_escapar(trim((string) ($image['texto_alternativo'] ?? '')) ?: (string) $newsDetail['titulo']) ?>" loading="lazy"></figure>
								<?php endforeach; ?>
							</div>
						</section>
					<?php endif; ?>
				</div>
			</section>
		<?php endif; ?>
	<?php else: ?>
		<section class="internal-hero" aria-labelledby="news-title">
			<div class="internal-hero-pattern" aria-hidden="true"></div>
			<div class="container position-relative">
				<div class="row">
					<div class="col-lg-8 col-xl-7">
						<p class="eyebrow reveal-up"><span></span> Comunicación institucional</p>
						<h1 id="news-title" class="internal-hero-title reveal-up reveal-delay-1">Noticias</h1>
						<p class="internal-hero-lead reveal-up reveal-delay-2">Conozca las actividades, comunicados y acontecimientos compartidos por la Alcaldía Municipal.</p>
					</div>
				</div>
			</div>
		</section>

		<section class="news-list-section" aria-labelledby="news-list-title">
			<div class="container">
				<div class="section-heading reveal-up">
					<p class="section-label">Publicaciones oficiales</p>
					<h2 id="news-list-title">Noticias y actualidad</h2>
				</div>

				<?php if ($newsUnavailable): ?>
					<p class="news-empty-message" role="status">En este momento no es posible cargar las publicaciones. Intenta nuevamente más tarde.</p>
				<?php elseif ($newsItems === []): ?>
					<p class="news-empty-message" role="status">Actualmente no hay publicaciones disponibles.</p>
				<?php else: ?>
					<div class="row g-4 news-feed-grid">
						<?php foreach ($newsItems as $itemIndex => $item): ?>
							<div class="col-lg-4 col-md-6 reveal-up reveal-delay-<?= ($itemIndex % 4) + 1 ?>">
								<?php if ($item['tipo'] === 'noticia'): ?>
									<?php
									$newsId = (int) $item['id'];
									$image = $newsImagesById[$newsId] ?? null;
									$date = noticias_publicas_fecha($item['fecha_publicacion'] ?? null);
									$excerpt = noticias_publicas_extracto($item['resumen'] ?? null, $item['contenido'] ?? null);
									?>
									<article class="news-card">
										<?php if (is_array($image) && is_string($image['url'] ?? null)): ?>
											<a class="news-card-image" href="noticias.php?slug=<?= rawurlencode((string) $item['slug']) ?>">
												<img src="<?= noticias_publicas_escapar((string) $image['url']) ?>" alt="<?= noticias_publicas_escapar(trim((string) ($image['texto_alternativo'] ?? '')) ?: (string) $item['titulo']) ?>" loading="lazy">
											</a>
										<?php endif; ?>
										<div class="news-card-copy">
											<p class="section-label">Noticias municipales</p>
											<?php if ($date instanceof DateTimeImmutable): ?><time class="news-card-date" datetime="<?= noticias_publicas_escapar($date->format(DateTimeInterface::ATOM)) ?>"><?= noticias_publicas_escapar($date->format('d/m/Y')) ?></time><?php endif; ?>
											<h3><a href="noticias.php?slug=<?= rawurlencode((string) $item['slug']) ?>"><?= noticias_publicas_escapar((string) $item['titulo']) ?></a></h3>
											<?php if ($excerpt !== ''): ?><p class="news-card-summary"><?= noticias_publicas_escapar($excerpt) ?></p><?php endif; ?>
											<a class="news-card-link" href="noticias.php?slug=<?= rawurlencode((string) $item['slug']) ?>">Leer noticia <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
										</div>
									</article>
								<?php else: ?>
									<?php $facebookUrl = (string) $item['url_publicacion']; ?>
									<article class="news-card news-facebook-card">
										<div class="news-card-copy news-facebook-copy">
											<p class="section-label"><i class="bi bi-facebook" aria-hidden="true"></i> Publicación de Facebook</p>
											<h3><?= noticias_publicas_escapar((string) $item['titulo']) ?></h3>
											<?php $date = noticias_publicas_fecha($item['fecha_publicacion'] ?? null); ?>
											<?php if ($date instanceof DateTimeImmutable): ?><time class="news-card-date" datetime="<?= noticias_publicas_escapar($date->format(DateTimeInterface::ATOM)) ?>"><?= noticias_publicas_escapar($date->format('d/m/Y')) ?></time><?php endif; ?>
										</div>
										<?php if (noticias_publicas_url_facebook_valida($facebookUrl)): ?>
											<iframe class="news-facebook-embed" src="https://www.facebook.com/plugins/post.php?href=<?= noticias_publicas_escapar(rawurlencode($facebookUrl)) ?>&amp;show_text=true&amp;width=500" title="<?= noticias_publicas_escapar((string) $item['titulo']) ?>, publicación de Facebook" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" scrolling="no" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" allowfullscreen></iframe>
											<a class="news-card-link news-facebook-link" href="<?= noticias_publicas_escapar($facebookUrl) ?>" target="_blank" rel="noopener noreferrer">Ver publicación en Facebook <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
										<?php endif; ?>
										<?php if (!noticias_publicas_url_facebook_valida($facebookUrl)): ?>
											<p class="news-card-summary">La publicación no está disponible.</p>
										<?php endif; ?>
									</article>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<?php if ($totalPages > 1): ?>
						<nav class="news-pagination" aria-label="Paginación de noticias">
							<?php if ($page > 1): ?><a href="noticias.php?pagina=<?= $page - 1 ?>" rel="prev">Anterior</a><?php endif; ?>
							<span>Página <?= $page ?> de <?= $totalPages ?></span>
							<?php if ($page < $totalPages): ?><a href="noticias.php?pagina=<?= $page + 1 ?>" rel="next">Siguiente</a><?php endif; ?>
						</nav>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
