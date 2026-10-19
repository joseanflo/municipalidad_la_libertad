<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/documents_public.php';
$documentFilters = documentos_publicos_filtros($_GET);
$documentError = false;
try { $documentCatalog = documentos_publicos_catalogo(obtener_conexion(), $documentFilters); }
catch (Throwable) { $documentError = true; $documentCatalog = ['documentos' => [], 'categorias' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1]; }
$documentEscape = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
require_once __DIR__ . '/../includes/tramites_public.php';
$tramiteFilters = tramites_publicos_filtros($_GET);
$tramiteDocumentState = array_intersect_key($documentFilters, $_GET);
$tramiteError = false;
try { $tramiteCatalog = tramites_publicos_catalogo(obtener_conexion(), $tramiteFilters); }
catch (Throwable) { $tramiteError = true; $tramiteCatalog = ['items' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1]; }
if ($documentError && $tramiteError) http_response_code(503);
require_once __DIR__ . '/../includes/header.php'; ?>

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
			<div class="row align-items-center gx-4 gy-5 gx-sm-5">
				<div class="col-lg-5 reveal-up"><p class="section-label">Servicios municipales</p><h2 id="services-intro-title">Gestiones más claras y accesibles</h2></div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1"><div class="services-intro-copy"><span class="accent-line" aria-hidden="true"></span><div><p>Consulte la información necesaria para realizar sus gestiones municipales.</p><p class="services-note">Consulte los trámites publicados y la información disponible para cada gestión.</p></div></div></div>
			</div>
		</div>
	</section>

	<section class="service-access-section" aria-labelledby="service-access-title">
		<div class="container">
			<div class="section-heading reveal-up"><p class="section-label">Orientación ciudadana</p><h2 id="service-access-title">Accesos principales</h2></div>
			<div class="row g-4">

				<div class="col-md-6 reveal-up reveal-delay-1"><a class="service-access-card" href="#tramites"><span class="service-access-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span><h3>Trámites municipales</h3><p>Consulte los trámites disponibles y la información necesaria para realizarlos.</p><span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span></a></div>
				<div class="col-md-6 reveal-up reveal-delay-2"><a class="service-access-card" href="#documentos-requisitos"><span class="service-access-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span><h3>Documentos y requisitos</h3><p>Conozca los documentos y requisitos relacionados con las gestiones municipales.</p><span class="card-arrow"><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span></a></div>
			</div>
		</div>
	</section>

	<section id="tramites" class="procedure-section" aria-labelledby="procedure-title">
		<div class="container">
			<div class="section-heading reveal-up"><p class="section-label">Trámites</p><h2 id="procedure-title">Encuentre el trámite que necesita</h2></div>
			<form class="procedure-search reveal-up reveal-delay-1" method="get" action="servicios.php#tramites">
                <?php foreach ($tramiteDocumentState as $key => $value): ?><input type="hidden" name="<?= tramites_publicos_escapar($key) ?>" value="<?= tramites_publicos_escapar($value) ?>"><?php endforeach; ?>
                <label class="visually-hidden" for="buscar-tramite">Buscar un trámite</label>
                <button type="submit" class="tramites-search-button" aria-label="Buscar trámites"><i class="bi bi-search" aria-hidden="true"></i></button>
                <input id="buscar-tramite" name="tramite_q" type="search" maxlength="200" placeholder="Buscar un trámite..." autocomplete="off" value="<?= tramites_publicos_escapar($tramiteFilters['q']) ?>">
            </form>
            <?php if ($tramiteFilters['q'] !== ''): ?><a class="procedure-link" href="<?= tramites_publicos_escapar(tramites_publicos_url(['q' => ''], 1, $tramiteDocumentState)) ?>">Limpiar búsqueda</a><?php endif; ?>
            <?php if ($tramiteError): ?><p class="mt-4" role="status">No fue posible cargar los trámites. Intente nuevamente más tarde.</p>
            <?php elseif ($tramiteCatalog['items'] === []): ?><p class="mt-4" role="status"><?= $tramiteFilters['q'] !== '' ? 'No se encontraron trámites con esta búsqueda.' : 'No hay trámites publicados por el momento.' ?></p>
            <?php else: ?>
			<div class="row g-4 mt-2">
                <?php foreach ($tramiteCatalog['items'] as $index => $tramite): ?>
				<div class="col-md-4 reveal-up reveal-delay-<?= $index % 3 + 1 ?>"><article class="procedure-card"><span class="card-kicker">Trámite</span><h3><?= tramites_publicos_escapar($tramite['titulo']) ?></h3><p><?= tramites_publicos_escapar(tramites_publicos_extracto($tramite['resumen'], $tramite['descripcion'])) ?></p><a class="procedure-link" href="tramite.php?id=<?= (int) $tramite['id'] ?>">Ver información <span class="visually-hidden">: <?= tramites_publicos_escapar($tramite['titulo']) ?></span><i class="bi bi-arrow-right" aria-hidden="true"></i></a></article></div>
                <?php endforeach; ?>
			</div>
            <?php endif; ?>
            <?php if ($tramiteCatalog['paginas'] > 1): ?><nav class="mt-4 d-flex flex-wrap gap-3 align-items-center" aria-label="Paginación de trámites">
                <?php if ($tramiteCatalog['pagina'] > 1): ?><a class="procedure-link mt-0" rel="prev" href="<?= tramites_publicos_escapar(tramites_publicos_url($tramiteFilters, $tramiteCatalog['pagina'] - 1, $tramiteDocumentState)) ?>">Anterior</a><?php endif; ?>
                <span>Página <?= $tramiteCatalog['pagina'] ?> de <?= $tramiteCatalog['paginas'] ?></span>
                <?php if ($tramiteCatalog['pagina'] < $tramiteCatalog['paginas']): ?><a class="procedure-link mt-0" rel="next" href="<?= tramites_publicos_escapar(tramites_publicos_url($tramiteFilters, $tramiteCatalog['pagina'] + 1, $tramiteDocumentState)) ?>">Siguiente</a><?php endif; ?>
            </nav><?php endif; ?>
		</div>
	</section>

    <section id="documentos-requisitos" class="procedure-section documents-section" aria-labelledby="documents-title">
        <div class="container">
            <div class="section-heading"><p class="section-label">Documentos y requisitos</p><h2 id="documents-title">Documentos disponibles</h2></div>
            <form method="get" action="servicios.php#documentos-requisitos" class="documents-filters">
                <div class="procedure-search"><label class="visually-hidden" for="buscar-documento">Buscar por título o descripción</label><i class="bi bi-search" aria-hidden="true"></i><input id="buscar-documento" name="q" type="search" maxlength="200" placeholder="Buscar documentos..." value="<?= $documentEscape($documentFilters['q']) ?>"></div>
                <div><label for="categoria-documento">Categoría</label><select id="categoria-documento" name="categoria" class="form-select"><option value="">Todas las categorías</option><?php foreach ($documentCatalog['categorias'] as $category): ?><option value="<?= $documentEscape($category) ?>"<?= $category === $documentFilters['categoria'] ? ' selected' : '' ?>><?= $documentEscape($category) ?></option><?php endforeach; ?></select></div>
                <button type="submit" class="btn btn-primary-custom">Buscar</button>
                <a class="procedure-link" href="servicios.php#documentos-requisitos">Limpiar filtros</a>
            </form>
            <?php if ($documentError): ?><p role="status">No se pudieron cargar los documentos. Intente nuevamente más tarde.</p>
            <?php elseif ($documentCatalog['documentos'] === []): ?><p role="status"><?= $documentFilters['q'] !== '' || $documentFilters['categoria'] !== '' ? 'No se encontraron documentos con estos filtros.' : 'No hay documentos públicos disponibles por el momento.' ?></p>
            <?php else: ?>
            <div class="row g-4 mt-2">
                <?php foreach ($documentCatalog['documentos'] as $document): ?>
                <div class="col-md-6 col-lg-4"><article class="procedure-card">
                    <span class="card-kicker"><?= $documentEscape($document['categoria']) ?></span>
                    <h3><?= $documentEscape($document['titulo']) ?></h3>
                    <?php if ($document['descripcion'] !== null && $document['descripcion'] !== ''): ?><p class="document-description"><?= $documentEscape($document['descripcion']) ?></p><?php endif; ?>
                    <p class="document-size">PDF<?php if ($document['tamano_bytes'] !== null): ?> · <?= $documentEscape(number_format((int) $document['tamano_bytes'] / 1000000, 2, ',', '.')) ?> MB<?php endif; ?></p>
                    <a class="procedure-link" href="descargar_documento.php?id=<?= (int) $document['id'] ?>">Descargar PDF <span class="visually-hidden">: <?= $documentEscape($document['titulo']) ?></span><i class="bi bi-download" aria-hidden="true"></i></a>
                </article></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($documentCatalog['paginas'] > 1): ?>
            <nav class="mt-4" aria-label="Paginación de documentos">
                <?php foreach ([-1 => 'Anterior', 1 => 'Siguiente'] as $step => $label): $target = $documentCatalog['pagina'] + $step; if ($target < 1 || $target > $documentCatalog['paginas']) continue; ?>
                <a class="procedure-link me-3" href="servicios.php?<?= $documentEscape(http_build_query(['q' => $documentFilters['q'], 'categoria' => $documentFilters['categoria'], 'pagina' => $target])) ?>#documentos-requisitos"><?= $label ?></a>
                <?php endforeach; ?><span>Página <?= $documentCatalog['pagina'] ?> de <?= $documentCatalog['paginas'] ?></span>
            </nav>
            <?php endif; ?>
        </div>
    </section>

	<section id="atencion-ciudadana" class="services-contact-section compact-closing-section" aria-labelledby="services-contact-title">
		<div class="container"><div class="row align-items-center g-4"><div class="col-lg-8 reveal-up"><h2 id="services-contact-title">¿Necesita orientación?</h2><p>Puede comunicarse con la Municipalidad para recibir información sobre sus gestiones.</p></div><div class="col-lg-4 reveal-up reveal-delay-1"><a class="btn btn-primary-custom" href="contacto.php">Contacto <i class="bi bi-arrow-right" aria-hidden="true"></i></a></div></div></div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
