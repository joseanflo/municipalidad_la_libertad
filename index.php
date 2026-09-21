<?php require_once __DIR__ . '/includes/header.php'; ?>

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
					<div class="hero-actions reveal-up reveal-delay-3">
						<a class="btn btn-primary-custom" href="#bienvenida">Conozca nuestro municipio <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
						<a class="text-link" href="pages/servicios.php">Servicios municipales <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
					</div>
				</div>
			</div>
		</div>
		<div class="hero-scroll" aria-hidden="true"><span></span> Desplazar</div>
	</section>

	<section class="welcome-section" id="bienvenida" aria-labelledby="welcome-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up">
					<p class="section-label">La Libertad, Comayagua</p>
					<h2 id="welcome-title">Bienvenidos a<br><span>La Libertad</span></h2>
				</div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1">
					<div class="welcome-copy">
						<span class="accent-line" aria-hidden="true"></span>
						<p>Contenido institucional pendiente de proporcionar por la Municipalidad.</p>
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
					<a class="access-card" href="pages/transparencia.php">
						<span class="access-icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
						<strong>Transparencia</strong>
						<span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
					</a>
				</div>
				<div class="col-sm-6 col-lg-3 reveal-up reveal-delay-3">
					<a class="access-card" href="pages/proyectos.php">
						<span class="access-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
						<strong>Proyectos</strong>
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

	<section class="services-section" aria-labelledby="services-title">
		<div class="container">
			<div class="row align-items-end g-4 mb-5">
				<div class="col-lg-7 reveal-up">
					<p class="section-label">Atención ciudadana</p>
					<h2 id="services-title">Servicios municipales</h2>
				</div>
				<div class="col-lg-5 text-lg-end reveal-up reveal-delay-1">
					<a class="outline-link" href="pages/servicios.php">Ver todos los servicios <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
				</div>
			</div>
			<div class="row g-3 g-lg-4">
				<div class="col-md-4 reveal-up reveal-delay-1">
					<article class="service-item">
						<span class="service-number">01</span>
						<h3>Trámites municipales</h3>
						<span class="coming-soon">Próximamente</span>
					</article>
				</div>
				<div class="col-md-4 reveal-up reveal-delay-2">
					<article class="service-item">
						<span class="service-number">02</span>
						<h3>Documentos y requisitos</h3>
						<span class="coming-soon">Próximamente</span>
					</article>
				</div>
				<div class="col-md-4 reveal-up reveal-delay-3">
					<article class="service-item">
						<span class="service-number">03</span>
						<h3>Atención ciudadana</h3>
						<span class="coming-soon">Próximamente</span>
					</article>
				</div>
			</div>
		</div>
	</section>

	<section class="coffee-section" aria-labelledby="coffee-title">
		<div class="coffee-overlay" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row justify-content-end">
				<div class="col-lg-7 reveal-up">
					<p class="section-label">Territorio e identidad</p>
					<h2 id="coffee-title">El corazón de una tierra cafetalera</h2>
					<p class="coffee-copy">La Libertad posee una identidad vinculada con su territorio y la actividad cafetalera.</p>
					<span class="future-media-note"><i class="bi bi-image" aria-hidden="true"></i> Fotografía oficial próximamente</span>
				</div>
			</div>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
