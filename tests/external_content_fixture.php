<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['SCRIPT_NAME'] = '/municipalidad_la_libertad/pages/external-fixture';
$detailPageTitle = 'Prueba aislada de contenido externo';
require dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/facebook_post.php';
?>
<main id="contenido-principal" class="privacy-content"><div class="container">
<h1>Prueba sintética aislada</h1>
<?php facebook_publico_renderizar_publicacion(['url_publicacion' => 'https://www.facebook.com/example/posts/123456789', 'titulo_descripcion' => 'Publicación sintética <sin HTML>']); ?>
<?php contenido_externo_renderizar('maps', 'https://www.google.com/maps/embed?pb=synthetic', 'Mapa sintético', 'contact-map'); ?>
<a href="https://maps.app.goo.gl/skmKk4V2AkYmmAAx6" rel="noopener noreferrer">Cómo llegar</a>
</div></main>
<script src="../assets/js/facebook_posts.js" defer></script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
