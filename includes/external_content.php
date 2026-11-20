<?php
declare(strict_types=1);

/** El template no contiene src: ningún proveedor se carga hasta la elección en JS. */
function contenido_externo_renderizar(string $service, string $url, string $title, string $class): void
{
    $hosts = ['facebook' => 'www.facebook.com', 'maps' => 'www.google.com'];
    $parts = parse_url($url);
    if (!isset($hosts[$service]) || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
        || ($parts['host'] ?? '') !== $hosts[$service] || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['port'])
        || ($service === 'maps' ? ($parts['path'] ?? '') !== '/maps/embed' : ($parts['path'] ?? '') !== '/plugins/post.php')) {
        return;
    }
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $label = $service === 'maps' ? 'Google Maps' : 'Facebook';
    ?>
    <div class="external-content" role="region" aria-label="Contenido de <?= $label ?>" tabindex="-1" data-external-service="<?= $escape($service) ?>">
        <div class="external-content-placeholder">
            <p><strong>Contenido de <?= $label ?></strong></p>
            <p>Está bloqueado hasta que decidas cargarlo. Al permitirlo, tu navegador se conectará con <?= $label ?>, que podrá recibir datos de conexión y utilizar sus propias cookies.</p>
            <button class="btn btn-primary-custom" type="button" data-external-allow="<?= $escape($service) ?>" hidden>Permitir <?= $label ?></button>
            <button class="btn btn-outline-custom" type="button" data-external-deny="<?= $escape($service) ?>" hidden>No cargar <?= $label ?></button>
            <noscript><p>Sin JavaScript, el contenido incrustado no se carga. Puedes utilizar el enlace externo disponible junto a este bloque.</p></noscript>
        </div>
        <template><iframe data-external-src="<?= $escape($url) ?>" class="<?= $escape($class) ?>" title="<?= $escape($title) ?>" width="600" height="360" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"<?php if ($service === 'facebook'): ?> scrolling="auto" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"<?php endif; ?>></iframe></template>
    </div>
    <?php
}
