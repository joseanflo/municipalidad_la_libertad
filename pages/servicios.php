<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main id="contenido-principal" class="services-page">
	<section class="internal-hero" aria-labelledby="services-title">
		<div class="internal-hero-pattern" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> Atención ciudadana</p>
					<h1 id="services-title" class="internal-hero-title reveal-up reveal-delay-1">Servicios y <em>Trámites</em></h1>
					<p class="internal-hero-lead reveal-up reveal-delay-2">Encuentre información sobre los servicios, trámites y gestiones disponibles en la Municipalidad de La Libertad.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="services-intro-section" aria-labelledby="services-intro-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up"><p class="section-label">Servicios municipales</p><h2 id="services-intro-title">Gestiones más claras y accesibles</h2></div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1"><div class="services-intro-copy"><span class="accent-line" aria-hidden="true"></span><div><p>Consulte la información necesaria para realizar sus gestiones municipales.</p><p class="services-note">El catálogo oficial de trámites y requisitos será incorporado próximamente.</p></div></div></div>
			</div>
		</div>
	</section>

	<section id="documentos-requisitos" class="service-access-section" aria-labelledby="service-access-title">
		<div class="container">
			<div class="section-heading reveal-up"><p class="section-label">Orientación ciudadana</p><h2 id="service-access-title">Accesos principales</h2></div>
			<div class="row g-4">
				<!-- Estas rutas se sustituirán cuando estén disponibles las páginas definitivas. -->
				<div class="col-md-4 reveal-up reveal-delay-1"><a class="service-access-card" href="#"><span class="service-access-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><h3>Trámites municipales</h3><p>Consulte los trámites disponibles y la información necesaria para realizarlos.</p><span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span></a></div>
				<div class="col-md-4 reveal-up reveal-delay-2"><a class="service-access-card" href="#"><span class="service-access-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span><h3>Documentos y requisitos</h3><p>Conozca los documentos y requisitos relacionados con las gestiones municipales.</p><span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span></a></div>
				<div id="atencion-ciudadana" class="col-md-4 reveal-up reveal-delay-3"><a class="service-access-card" href="#"><span class="service-access-icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></span><h3>Atención ciudadana</h3><p>Encuentre orientación para realizar sus gestiones ante la Municipalidad.</p><span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span></a></div>
			</div>
		</div>
	</section>

	<section id="tramites" class="procedure-section" aria-labelledby="procedure-title">
		<div class="container">
			<div class="section-heading reveal-up"><p class="section-label">Trámites</p><h2 id="procedure-title">Encuentre el trámite que necesita</h2></div>
			<div class="procedure-search reveal-up reveal-delay-1"><label class="visually-hidden" for="buscar-tramite">Buscar un trámite</label><i class="bi bi-search" aria-hidden="true"></i><input id="buscar-tramite" type="search" placeholder="Buscar un trámite..." autocomplete="off"></div>
			<div class="row g-4 mt-2">
				<!-- Estas tarjetas son demostrativas y luego podrán generarse desde la base de datos. -->
				<div class="col-md-4 reveal-up reveal-delay-1"><article class="procedure-card"><span class="card-kicker">Trámite</span><h3>Trámite municipal</h3><p>Información y requisitos próximamente.</p><!-- El enlace abrirá el detalle del trámite cuando exista la ruta. --><a class="procedure-link" href="#">Ver información <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article></div>
				<div class="col-md-4 reveal-up reveal-delay-2"><article class="procedure-card"><span class="card-kicker">Trámite</span><h3>Trámite municipal</h3><p>Información y requisitos próximamente.</p><!-- El enlace abrirá el detalle del trámite cuando exista la ruta. --><a class="procedure-link" href="#">Ver información <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article></div>
				<div class="col-md-4 reveal-up reveal-delay-3"><article class="procedure-card"><span class="card-kicker">Trámite</span><h3>Trámite municipal</h3><p>Información y requisitos próximamente.</p><!-- El enlace abrirá el detalle del trámite cuando exista la ruta. --><a class="procedure-link" href="#">Ver información <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article></div>
			</div>
		</div>
	</section>

	<section class="services-contact-section compact-closing-section" aria-labelledby="services-contact-title">
		<div class="container"><div class="row align-items-center g-4"><div class="col-lg-8 reveal-up"><h2 id="services-contact-title">¿Necesita orientación?</h2><p>Puede comunicarse con la Municipalidad para recibir información sobre sus gestiones.</p></div><div class="col-lg-4 reveal-up reveal-delay-1"><a class="btn btn-primary-custom" href="contacto.php">Contacto <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div></div></div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
