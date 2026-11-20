<?php
require_once __DIR__ . '/../includes/external_content.php';
require_once __DIR__ . '/../includes/contact_form.php';
try { [$contactIssued, $contactNotice] = contacto_iniciar(); }
catch (Throwable) { http_response_code(503); $contactIssued = ['token' => '']; $contactNotice = ['error', 'El formulario no está disponible temporalmente.']; }
$contactAddress = 'Barrio El Centro, frente al parque central.';
require_once __DIR__ . '/../includes/header.php';
?>

<main id="contenido-principal" class="contact-page">
	<section class="internal-hero" aria-labelledby="contact-title">
		<div class="internal-hero-pattern" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> Atención ciudadana</p>
					<h1 id="contact-title" class="internal-hero-title reveal-up reveal-delay-1">Contacto</h1>
					<p class="internal-hero-lead reveal-up reveal-delay-2">Estamos para atenderle y facilitar su comunicación con la Alcaldía Municipal de La Libertad.</p>
				</div>
			</div>
		</div>
	</section>

	<section class="contact-intro-section" aria-labelledby="contact-intro-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up">
					<p class="section-label">Comunicación ciudadana</p>
					<h2 id="contact-intro-title">Comuníquese con nosotros</h2>
				</div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1">
					<div class="contact-intro-copy"><span class="accent-line" aria-hidden="true"></span><p>Utilice este formulario para enviar consultas, opiniones, sugerencias o solicitudes de información general.</p></div>
				</div>
			</div>
		</div>
	</section>

	<section class="contact-main-section" aria-labelledby="contact-form-title">
		<div class="container">
			<div class="row g-5 align-items-start">
				<div class="col-lg-7 reveal-up">
					<div class="contact-form-panel">
						<div class="contact-panel-heading">
							<p class="section-label">Formulario de contacto</p>
							<h2 id="contact-form-title">Envíenos un mensaje</h2>
						</div>
						<?php if ($contactNotice): ?><div class="alert <?= $contactNotice[0] === 'success' ? 'alert-success' : 'alert-warning' ?>" role="status"><?= htmlspecialchars($contactNotice[1], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
						<p class="contact-privacy-note">El nombre, correo, asunto y mensaje se guardan para gestionar tu consulta en la bandeja administrativa. No incluyas información confidencial. <a href="privacidad.php">Información de privacidad</a>. No necesitas permitir Facebook ni Google Maps para enviar el formulario.</p>
                        <form class="contact-form" method="post" action="contacto.php#contact-form-title">
							<input type="hidden" name="csrf" value="<?= htmlspecialchars($contactIssued['token'], ENT_QUOTES, 'UTF-8') ?>">
							<div hidden aria-hidden="true"><label for="contact-website">Deje este campo vacío</label><input id="contact-website" name="sitio_web" type="text" value="" tabindex="-1" autocomplete="off"></div>
							<div class="row g-4">
								<div class="col-md-6">
									<label for="contact-name">Nombre completo</label>
									<input id="contact-name" name="nombre" type="text" autocomplete="name" minlength="2" maxlength="150" required>
								</div>
								<div class="col-md-6">
									<label for="contact-email">Correo electrónico</label>
									<input id="contact-email" name="correo" type="email" autocomplete="email" maxlength="190" required>
								</div>
								<div class="col-12">
									<label for="contact-subject">Asunto</label>
									<input id="contact-subject" name="asunto" type="text" minlength="3" maxlength="200" required>
								</div>
								<div class="col-12">
									<label for="contact-message">Mensaje</label>
									<textarea id="contact-message" name="mensaje" rows="6" minlength="10" maxlength="5000" required></textarea>
								</div>
								<div class="col-12 contact-form-actions">
									<button class="btn btn-primary-custom" type="submit">Enviar mensaje <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
									<span>Su consulta será recibida por la Municipalidad. No incluya información confidencial.</span>
								</div>
							</div>
						</form>
					</div>
				</div>
				<div class="col-lg-5 reveal-up reveal-delay-1">
					<aside class="contact-info-panel" aria-labelledby="contact-info-title">
						<p class="section-label">Canales institucionales</p>
						<h2 id="contact-info-title">Información de contacto</h2>
						<div class="contact-info-list">
							<div class="contact-info-item"><i class="bi bi-geo-alt" aria-hidden="true"></i><div><strong>Dirección</strong><span><?= htmlspecialchars($contactAddress, ENT_QUOTES, 'UTF-8') ?></span></div></div>
							<div class="contact-info-item"><i class="bi bi-telephone" aria-hidden="true"></i><div><strong>Teléfono</strong><span><a href="tel:+50499715633">9971-5633</a></span></div></div>
							<div class="contact-info-item"><i class="bi bi-envelope" aria-hidden="true"></i><div><strong>Correo electrónico</strong><span><a href="mailto:libalcaldiamunicipal@gmail.com">libalcaldiamunicipal@gmail.com</a></span></div></div>
							<div class="contact-info-item"><i class="bi bi-clock" aria-hidden="true"></i><div><strong>Horario de atención</strong><span>Lunes a viernes: de 8:00 a. m. a 4:00 p. m.</span><span>Sábados: de 8:00 a. m. a 12:00 p. m.</span></div></div>
						</div>
					</aside>
				</div>
			</div>
		</div>
	</section>

	<section class="contact-location-section" aria-labelledby="location-title">
		<div class="container">
			<div class="row align-items-center g-5">
				<div class="col-lg-5 reveal-up">
					<p class="section-label">Referencia territorial</p>
					<h2 id="location-title">Ubicación</h2>
					<p class="contact-location-copy">Encuentra nuestras oficinas</p>
				</div>
				<div class="col-lg-6 offset-lg-1 reveal-up reveal-delay-1">
					<div class="contact-map-block">
						<?php contenido_externo_renderizar('maps', 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3491.4578341898605!2d-87.61334422542429!3d14.758520473191867!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x8f65f6b72379bc99%3A0xd887da56915f151d!2sPalacio%20Municipal%20de%20La%20Libertad%2C%20Comayagua!5e1!3m2!1ses!2shn!4v1792854272505!5m2!1ses!2shn', 'Ubicación del Palacio Municipal de La Libertad, Comayagua', 'contact-map'); ?>
						<div class="contact-map-info">
							<p class="contact-map-address"><i class="bi bi-geo-alt" aria-hidden="true"></i><span><?= htmlspecialchars(rtrim($contactAddress, '.'), ENT_QUOTES, 'UTF-8') ?></span></p>
							<a class="btn btn-primary-custom contact-directions" href="https://maps.app.goo.gl/skmKk4V2AkYmmAAx6" target="_blank" rel="noopener noreferrer">Cómo llegar<span class="visually-hidden"> (se abre en una pestaña nueva)</span><i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
