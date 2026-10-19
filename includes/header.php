<!DOCTYPE html>
<html lang="es">
<head>
	<?php
	$sitePath = basename(dirname($_SERVER['SCRIPT_NAME'])) === 'pages' ? '../' : '';
	$currentPage = basename($_SERVER['SCRIPT_NAME']);
	$activeSectionPage = match ($currentPage) {
		'programa.php' => 'programas.php',
		'tramite.php' => 'servicios.php',
		default => $currentPage,
	};
	$pageTitle = $currentPage === 'municipalidad.php' ? 'Municipalidad | Municipalidad de La Libertad' : ($currentPage === 'alcalde.php' ? 'Autoridades | Municipalidad de La Libertad' : ($currentPage === 'servicios.php' ? 'Servicios | Municipalidad de La Libertad' : ($currentPage === 'proyectos.php' ? 'Proyectos | Municipalidad de La Libertad' : ($currentPage === 'programas.php' ? 'Programas | Municipalidad de La Libertad' : ($currentPage === 'noticias.php' ? 'Noticias | Municipalidad de La Libertad' : ($currentPage === 'transparencia.php' ? 'Transparencia | Municipalidad de La Libertad' : ($currentPage === 'contacto.php' ? 'Contacto | Municipalidad de La Libertad' : 'Municipalidad de La Libertad')))))));
	if (isset($detailPageTitle) && is_string($detailPageTitle) && trim($detailPageTitle) !== '') {
		$pageTitle = $detailPageTitle . ' | Municipalidad de La Libertad';
	}
	?>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="description" content="Sitio web oficial de la Municipalidad de La Libertad, Comayagua, Honduras.">
	<title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
	<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
	<link rel="stylesheet" href="<?php echo $sitePath; ?>assets/css/styles.css">
<?php if ($currentPage === 'servicios.php'): ?><script src="<?php echo $sitePath; ?>assets/js/documents_navigation.js"></script><?php endif; ?>
</head>
<body>
	<a class="skip-link" href="#contenido-principal">Ir al contenido principal</a>

	<header class="site-header" id="inicio">
		<nav class="navbar navbar-expand-lg" aria-label="Navegación principal">
			<div class="container">
				<a class="navbar-brand d-flex align-items-center gap-3" href="<?php echo $sitePath; ?>index.php" aria-label="Municipalidad de La Libertad, inicio">
					<img class="municipal-logo" src="<?php echo $sitePath; ?>assets/img/logo_municipalidad.jpeg" alt="Escudo oficial de la Municipalidad de La Libertad">
					<span class="brand-copy">
						<strong>Municipalidad</strong>
						<small>de La Libertad</small>
					</span>
				</a>

				<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu-principal" aria-controls="menu-principal" aria-expanded="false" aria-label="Abrir menú de navegación">
					<span class="navbar-toggler-icon"></span>
				</button>

				<div class="collapse navbar-collapse" id="menu-principal">
					<ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
						<li class="nav-item"><a class="nav-link<?php echo $currentPage === 'index.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'index.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>index.php">Inicio</a></li>
						<li class="nav-item dropdown"><a class="nav-link<?php echo $currentPage === 'municipalidad.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'municipalidad.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/municipalidad.php">Municipalidad</a><button class="nav-dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mostrar opciones de Municipalidad"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="dropdown-menu"><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/municipalidad.php#nuestra-municipalidad-title">Información municipal</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/municipalidad.php#history-title">Historia</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/municipalidad.php#values-title">Misión y visión</a></li></ul></li>
						<li class="nav-item dropdown"><a class="nav-link<?php echo $currentPage === 'alcalde.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'alcalde.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/alcalde.php">Autoridades</a><button class="nav-dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mostrar opciones de Autoridades"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="dropdown-menu"><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/alcalde.php#mayor-title">Alcaldía Municipal</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/alcalde.php#corporation-title">Corporación Municipal</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/alcalde.php#departamentos-unidades">Departamentos y Unidades</a></li></ul></li>
						<li class="nav-item dropdown"><a class="nav-link<?php echo $activeSectionPage === 'servicios.php' ? ' active' : ''; ?>"<?php echo $activeSectionPage === 'servicios.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/servicios.php">Servicios</a><button class="nav-dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mostrar opciones de Servicios"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="dropdown-menu"><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/servicios.php#tramites">Trámites</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/servicios.php#documentos-requisitos">Documentos y requisitos</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/servicios.php#atencion-ciudadana">Atención ciudadana</a></li></ul></li>
						<li class="nav-item dropdown"><a class="nav-link<?php echo $currentPage === 'proyectos.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'proyectos.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/proyectos.php">Proyectos</a><button class="nav-dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mostrar opciones de Proyectos"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="dropdown-menu"><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/proyectos.php#proyecto-destacado">Proyecto destacado</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/proyectos.php#obras-proyectos">Obras y proyectos</a></li></ul></li>
						<li class="nav-item dropdown"><a class="nav-link<?php echo $activeSectionPage === 'programas.php' ? ' active' : ''; ?>"<?php echo $activeSectionPage === 'programas.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/programas.php">Programas</a><button class="nav-dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mostrar opciones de Programas"><i class="bi bi-chevron-down" aria-hidden="true"></i></button><ul class="dropdown-menu"><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/programas.php#programas-municipales">Programas municipales</a></li><li><a class="dropdown-item" href="<?php echo $sitePath; ?>pages/programas.php#omm">Oficina Municipal de la Mujer (OMM)</a></li></ul></li>
						<li class="nav-item"><a class="nav-link<?php echo $currentPage === 'noticias.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'noticias.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/noticias.php">Noticias</a></li>
						<li class="nav-item"><a class="nav-link<?php echo $currentPage === 'transparencia.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'transparencia.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/transparencia.php">Transparencia</a></li>
						<li class="nav-item"><a class="nav-link<?php echo $currentPage === 'contacto.php' ? ' active' : ''; ?>"<?php echo $currentPage === 'contacto.php' ? ' aria-current="page"' : ''; ?> href="<?php echo $sitePath; ?>pages/contacto.php">Contacto</a></li>
					</ul>
				</div>
			</div>
		</nav>
	</header>
