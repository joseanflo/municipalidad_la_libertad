<?php

declare(strict_types=1);

require_once __DIR__ . '/facebook_publications.php';

function facebook_publico_renderizar_publicacion(array $publication): void
{
    $url = (string) ($publication['url_publicacion'] ?? '');
    $title = trim((string) ($publication['titulo_descripcion'] ?? '')) ?: 'Publicación de Facebook';
    $urlIsValid = facebook_publico_url_valida($url);
    $permanentUrl = facebook_url_normalizar($url);
    $embedUrl = $urlIsValid && !facebook_url_es_compartida($url)
        ? 'https://www.facebook.com/plugins/post.php?' . http_build_query([
            'href' => $permanentUrl, 'show_text' => 'true', 'width' => 300,
        ], '', '&', PHP_QUERY_RFC3986)
        : null;
    ?>
    <article class="facebook-post-item facebook-public-post">
        <div class="facebook-public-post-copy">
            <p class="section-label"><i class="bi bi-facebook" aria-hidden="true"></i> Publicación oficial</p>
            <h3><?= facebook_publico_escapar($title) ?></h3>
        </div>
        <?php if ($embedUrl !== null): ?>
            <iframe class="facebook-public-post-embed" src="<?= facebook_publico_escapar($embedUrl) ?>" title="<?= facebook_publico_escapar($title . ', publicación de Facebook') ?>" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" scrolling="auto" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" allowfullscreen></iframe>
            <button class="facebook-public-post-toggle" type="button" aria-expanded="false" hidden>Ampliar publicación</button>
        <?php else: ?>
            <p class="facebook-public-post-message"><?= $urlIsValid ? 'Esta publicación utiliza un enlace compartido. Puede verla directamente en Facebook.' : 'La publicación no está disponible.' ?></p>
        <?php endif; ?>
        <?php if ($urlIsValid): ?>
            <a class="facebook-public-post-link" href="<?= facebook_publico_escapar($url) ?>" target="_blank" rel="noopener noreferrer">Ver publicación en Facebook <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
        <?php endif; ?>
    </article>
    <?php
}
