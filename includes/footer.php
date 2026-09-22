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
					</ul>
				</div>
				<div class="col-6 col-lg-4">
					<h2 class="footer-heading">Contacto y redes</h2>
					<p class="footer-note">Información de contacto y redes sociales institucionales, próximamente.</p>
					<div class="social-links" aria-label="Espacios reservados para redes sociales">
						<span aria-label="Facebook, próximamente"><i class="bi bi-facebook" aria-hidden="true"></i></span>
						<span aria-label="Instagram, próximamente"><i class="bi bi-instagram" aria-hidden="true"></i></span>
						<span aria-label="YouTube, próximamente"><i class="bi bi-youtube" aria-hidden="true"></i></span>
					</div>
				</div>
			</div>
			<div class="footer-bottom">
				<p>&copy; <?php echo date('Y'); ?> Municipalidad de La Libertad. Todos los derechos reservados.</p>
			</div>
		</div>
	</footer>

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
	<script src="<?php echo $sitePath; ?>assets/js/main.js"></script>
</body>
</html>
