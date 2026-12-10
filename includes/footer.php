<?php if (!isset($sitePath)) { $sitePath = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'pages' ? '../' : ''; } ?>
	<footer class="site-footer">
		<div class="container">
			<div class="row gy-4 align-items-start">
				<div class="col-lg-5">
					<div class="footer-brand d-flex align-items-center gap-3 mb-3">
						<img class="municipal-logo municipal-logo--footer" src="<?php echo $sitePath; ?>assets/img/logo_municipalidad.jpeg" alt="Escudo oficial de la Municipalidad de La Libertad">
						<div>
							<strong>Municipalidad de La Libertad</strong>
							<span>La Libertad, Comayagua, Honduras</span>
							<small class="footer-motto">SOLO TRABAJAMOS</small>
						</div>
					</div>
					<p class="footer-note">Espacio institucional al servicio de nuestro municipio.</p>
				</div>
				<div class="col-6 col-lg-3">
					<h2 class="footer-heading">Enlaces rápidos</h2>
					<ul class="footer-links list-unstyled">
						<li><a href="<?php echo $sitePath; ?>index.php">Inicio</a></li>
						<li><a href="<?php echo $sitePath; ?>pages/servicios.php">Servicios</a></li>
						<li><a href="<?php echo $sitePath; ?>pages/transparencia.php">Transparencia</a></li>
						<li><a href="<?php echo $sitePath; ?>pages/contacto.php">Contacto</a></li>
						<li><a href="<?php echo $sitePath; ?>admin/login.php">Acceso del personal</a></li>
					</ul>
				</div>
				<div class="col-6 col-lg-4">
					<h2 class="footer-heading">Contacto y redes</h2>
					<p class="footer-note">Conozca nuestros canales oficiales y manténgase informado sobre las actividades de la Alcaldía Municipal.</p>
					<div class="social-links" aria-label="Redes sociales oficiales">
						<a href="https://www.facebook.com/share/19HYQPm2K4/?mibextid=wwXIfr" target="_blank" rel="noopener noreferrer" aria-label="Facebook de la Alcaldía Municipal"><i class="bi bi-facebook" aria-hidden="true"></i></a>
						<a href="https://www.tiktok.com/@samuel.romero0306?_r=1&_t=ZS-99xGueIQQtB" target="_blank" rel="noopener noreferrer" aria-label="TikTok de la Alcaldía Municipal"><i class="bi bi-tiktok" aria-hidden="true"></i></a>
					</div>
				</div>
			</div>
            <nav class="footer-privacy" aria-label="Privacidad y contenido externo">
                <a href="<?php echo $sitePath; ?>pages/privacidad.php">Privacidad</a>
                <a href="<?php echo $sitePath; ?>pages/cookies.php">Cookies</a>
            </nav>
            <details class="external-preferences">
                <summary id="external-preferences">Preferencias de contenido externo</summary>
                <p>Controla únicamente las publicaciones incrustadas de Facebook y el mapa de Google Maps. No controla enlaces externos, los recursos técnicos necesarios para el portal ni las cookies necesarias de Contacto y administración. La elección se recuerda durante 30 días en este navegador.</p>
                <?php foreach (['facebook' => 'Facebook', 'maps' => 'Google Maps'] as $service => $label): ?>
                    <fieldset>
                        <legend><?= $label ?></legend>
                        <p data-external-state="<?= $service ?>"><?= $label ?>: bloqueado hasta autorizar.</p>
                        <button type="button" data-external-allow="<?= $service ?>" hidden>Permitir <?= $label ?></button>
                        <button type="button" data-external-deny="<?= $service ?>" hidden>No cargar <?= $label ?></button>
                    </fieldset>
                <?php endforeach; ?>
                <noscript><p>Sin JavaScript, los contenidos incrustados permanecen bloqueados. Los enlaces externos siguen disponibles.</p></noscript>
            </details>
            <p class="footer-note" data-external-notice role="status" aria-live="polite"></p>

			<div class="footer-bottom">
				<p>&copy; <?php echo date('Y'); ?> Municipalidad de La Libertad. Todos los derechos reservados.</p>
			</div>
		</div>
	</footer>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
	<script src="<?php echo $sitePath; ?>assets/js/main.js"></script>
<script src="<?php echo $sitePath; ?>assets/js/external_content.js" defer></script>
</body>
</html>
