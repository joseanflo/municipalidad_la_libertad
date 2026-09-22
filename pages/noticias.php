<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main id="contenido-principal" class="news-page">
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
			<div class="row g-4 facebook-post-grid">
				<?php for ($postIndex = 0; $postIndex < 6; $postIndex++) { ?>
					<div class="col-lg-4 col-md-6 reveal-up reveal-delay-<?php echo ($postIndex % 4) + 1; ?>">
						<article class="facebook-post-item">
							<div class="facebook-post-placeholder" role="img" aria-label="Espacio reservado para una publicación de Facebook">
								<i class="bi bi-facebook" aria-hidden="true"></i>
								<strong>Publicación de Facebook</strong>
								<span>Contenido oficial próximamente</span>
							</div>
						</article>
					</div>
				<?php } ?>
			</div>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
