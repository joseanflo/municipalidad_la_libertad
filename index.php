<?php
require_once __DIR__ . '/includes/facebook_post.php';

$homeFacebookPosts = [];
$homeFacebookUnavailable = false;
try {
	$homeFacebookPosts = facebook_publico_obtener_publicaciones(obtener_conexion(), 'inicio', 3);
} catch (Throwable) {
	$homeFacebookUnavailable = true;
}

require_once __DIR__ . '/includes/header.php';
?>

<main id="contenido-principal">
	<section class="hero-section" aria-labelledby="hero-title">
		<div class="hero-media" aria-hidden="true">
			<img src="assets/img/adoquinado.jpeg" alt="" loading="eager">
		</div>
		<div class="hero-pattern" aria-hidden="true"></div>
		<div class="container hero-content">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> La Libertad, Comayagua</p>
					<h1 id="hero-title" class="hero-title reveal-up reveal-delay-1">Municipalidad de<br><em>La Libertad</em></h1>
					<p class="hero-lead reveal-up reveal-delay-2">Trabajando por el desarrollo de nuestro municipio</p>
				</div>
			</div>
		</div>
		<div class="hero-scroll" aria-hidden="true"><span></span> Desplazar</div>
	</section>

	<section class="welcome-section" id="bienvenida" aria-labelledby="welcome-title">
		<div class="container">
			<div class="row align-items-center g-4 g-lg-5">
				<div class="col-lg-5 reveal-up">
					<p class="section-label">La Libertad, Comayagua</p>
					<h2 id="welcome-title">Bienvenidos a<br><span>La Libertad</span></h2>
				</div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1">
					<div class="welcome-copy">
						<span class="accent-line" aria-hidden="true"></span>
						<div class="welcome-copy-text">
							<p class="section-label">Tu municipio, más cerca</p>
							<p class="welcome-lead">Conoce nuestro municipio, su historia y sus autoridades.</p>
							<p class="welcome-description">Encuentra información sobre trámites, servicios, proyectos y actualidad municipal en un solo lugar.</p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<section class="quick-access-section" aria-labelledby="quick-access-title">
		<div class="container">
			<div class="section-heading reveal-up">
				<p class="section-label">Orientación ciudadana</p>
				<h2 id="quick-access-title">Accesos rápidos</h2>
			</div>
			<div class="row g-3 g-lg-4">
				<div class="col-sm-6 col-lg-3 reveal-up reveal-delay-1">
					<a class="access-card" href="pages/servicios.php">
						<span class="access-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
						<strong>Trámites y servicios</strong>
						<span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
					</a>
				</div>
				<div class="col-sm-6 col-lg-3 reveal-up reveal-delay-2">
					<a class="access-card" href="pages/proyectos.php">
						<span class="access-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
						<strong>Proyectos</strong>
						<span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
					</a>
				</div>
				<div class="col-sm-6 col-lg-3 reveal-up reveal-delay-3">
					<a class="access-card" href="pages/transparencia.php">
						<span class="access-icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
						<strong>Transparencia</strong>
						<span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
					</a>
				</div>
				<div class="col-sm-6 col-lg-3 reveal-up reveal-delay-4">
					<a class="access-card" href="pages/contacto.php">
						<span class="access-icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></span>
						<strong>Contacto</strong>
						<span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
					</a>
				</div>
			</div>
		</div>
	</section>

	<section class="coffee-section" aria-labelledby="coffee-title">
		<div class="coffee-overlay" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row align-items-center g-4 g-lg-5">
				<div class="col-lg-5">
					<div class="coffee-photo-frame">
						<img class="coffee-photo" src="assets/img/territorio-e-identidad.webp" width="1600" height="1067" alt="Racimos de frutos de café rojos y verdes entre las hojas de un cafeto" loading="lazy" decoding="async">
					</div>
				</div>
				<div class="col-lg-7 reveal-up">
					<p class="section-label">Territorio e identidad</p>
					<h2 id="coffee-title">El corazón de una tierra cafetalera</h2>
					<p class="coffee-copy">En La Libertad, Comayagua, el café forma parte de la identidad local. Su cultivo une el paisaje montañoso con la tradición y el trabajo de las familias caficultoras.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="home-news-section" aria-labelledby="home-news-title">
		<div class="container">
			<div class="row align-items-end g-4 mb-5">
				<div class="col-lg-7 reveal-up">
					<p class="section-label">Comunicación institucional</p>
					<h2 id="home-news-title">Noticias y actualidad</h2>
				</div>
				<div class="col-lg-5 text-lg-end reveal-up reveal-delay-1">
					<a class="outline-link" href="pages/noticias.php">Ver más noticias <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
				</div>
			</div>
			<?php if ($homeFacebookUnavailable): ?>
				<p class="facebook-public-post-message" role="status">En este momento no es posible cargar las publicaciones. Intenta nuevamente más tarde.</p>
			<?php elseif ($homeFacebookPosts === []): ?>
				<p class="facebook-public-post-message" role="status">Actualmente no hay publicaciones disponibles.</p>
			<?php else: ?>
			<div class="facebook-post-grid" data-count="<?= count($homeFacebookPosts) ?>">
				<?php foreach ($homeFacebookPosts as $postIndex => $publication): ?>
					<div class="facebook-public-post-column reveal-up reveal-delay-<?php echo $postIndex + 1; ?>">
						<?php facebook_publico_renderizar_publicacion($publication); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<script src="assets/js/facebook_posts.js" defer></script>
			<?php endif; ?>
		</div>
	</section>

	<section class="culture-section" aria-labelledby="culture-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-6 reveal-up">
					<div class="culture-photo-frame">
						<img class="culture-photo" src="assets/img/cultura-local.webp" width="1600" height="1200" alt="Grupo de personas con vestidos de colores y camisas, varias con sombreros, posando al aire libre" loading="lazy" decoding="async">
					</div>
				</div>
				<div class="col-lg-5 offset-lg-1 reveal-up reveal-delay-1">
					<p class="section-label">Cultura local</p>
					<h2 id="culture-title">Cuadro de Danza Municipal</h2>
					<p class="culture-copy">El Cuadro de Danza Municipal representa una expresión de nuestra identidad cultural y contribuye a preservar y compartir las tradiciones de nuestro municipio.</p>
				</div>
			</div>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
