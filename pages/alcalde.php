<?php require_once __DIR__ . '/../includes/header.php'; ?>

<main id="contenido-principal" class="authorities-page">
	<section class="internal-hero" aria-labelledby="authorities-title">
		<div class="internal-hero-pattern" aria-hidden="true"></div>
		<div class="container position-relative">
			<div class="row">
				<div class="col-lg-8 col-xl-7">
					<p class="eyebrow reveal-up"><span></span> Gobierno municipal</p>
					<h1 id="authorities-title" class="internal-hero-title reveal-up reveal-delay-1">Autoridades <em>Municipales</em></h1>
					<p class="internal-hero-lead reveal-up reveal-delay-2">Conozca a las autoridades que integran el gobierno municipal de La Libertad.</p>
				</div>
			</div>
		</div>
	</section>

	<section id="corporation-title" class="corporation-section" aria-labelledby="authorities-list-title">
		<div class="container">
			<div class="section-heading reveal-up">
				<p class="section-label">Gobierno local</p>
				<h2 id="authorities-list-title">Autoridades municipales</h2>
			</div>
			<?php
			$authorityMembers = [
				['name' => 'Samuel Romero Cubas', 'role' => 'Alcalde', 'image' => 'samuel-romero.webp', 'width' => 700, 'height' => 700, 'frame' => 'samuel', 'anchor' => 'mayor-title'],
				['name' => 'Lesly Ester Reyes', 'role' => 'Vicealcaldesa', 'image' => 'ester-reyes.webp', 'width' => 700, 'height' => 841, 'frame' => 'ester', 'anchor' => 'vice-mayor-title', 'nameAnchor' => 'vice-mayor-name'],
				['name' => 'José Delmis Suazo', 'role' => 'Primer regidor', 'image' => 'delmis-suazo.webp', 'width' => 700, 'height' => 622, 'frame' => 'delmis'],
				['name' => 'Karla Patricia Cruz', 'role' => 'Segundo regidor', 'image' => 'karla-cruz.webp', 'width' => 600, 'height' => 800, 'frame' => 'karla'],
				['name' => 'Yansi Elizabeth Colindres', 'role' => 'Tercer regidor', 'image' => 'yansi-colindres.webp', 'width' => 900, 'height' => 1200, 'frame' => 'yansi'],
				['name' => 'Edwin Levy Donaire', 'role' => 'Cuarto regidor', 'image' => 'edwin-donayre.webp', 'width' => 552, 'height' => 579, 'frame' => 'edwin'],
				['name' => 'Bayron Hernández', 'role' => 'Quinto regidor', 'image' => 'bayron-hernandez.webp', 'width' => 600, 'height' => 775, 'frame' => 'bayron'],
				['name' => 'Wilberto Romero Cubas', 'role' => 'Sexto regidor', 'image' => 'wilberto-romero.webp', 'width' => 600, 'height' => 573, 'frame' => 'wilberto'],
				['name' => 'Cintia Valeska Machado', 'role' => 'Séptimo regidor', 'image' => 'cintia-machado.webp', 'width' => 600, 'height' => 883, 'frame' => 'cintia'],
				['name' => 'Luis Alonso Caballero', 'role' => 'Octavo regidor', 'image' => 'luis-caballero.webp', 'width' => 600, 'height' => 628, 'frame' => 'luis'],
			];
			?>
			<ul class="corporation-profiles" role="list">
				<?php foreach ($authorityMembers as $member): ?>
				<li<?php if (isset($member['anchor'])): ?> id="<?= htmlspecialchars($member['anchor'], ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?> class="corporation-profile reveal-up">
					<article>
						<?php if (isset($member['image'])): ?>
						<div class="corporation-portrait corporation-portrait--<?= htmlspecialchars($member['frame'], ENT_QUOTES, 'UTF-8') ?>"><img src="../assets/img/<?= htmlspecialchars($member['image'], ENT_QUOTES, 'UTF-8') ?>" width="<?= (int) $member['width'] ?>" height="<?= (int) $member['height'] ?>" loading="lazy" alt="<?= htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8') ?>"></div>
						<?php else: ?>
						<div class="corporation-portrait corporation-portrait--pending"><i class="bi bi-person" aria-hidden="true"></i><span>Fotografía pendiente</span></div>
						<?php endif; ?>
						<p class="corporation-role"><?= htmlspecialchars($member['role'], ENT_QUOTES, 'UTF-8') ?></p>
						<h3<?php if (isset($member['nameAnchor'])): ?> id="<?= htmlspecialchars($member['nameAnchor'], ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>><?= htmlspecialchars($member['name'], ENT_QUOTES, 'UTF-8') ?></h3>
					</article>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
