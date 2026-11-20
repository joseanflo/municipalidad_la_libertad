<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/external_content.php';
function external_check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'OK ', $label, PHP_EOL;
}
$render = static function (string $service, string $url): string {
    ob_start();
    contenido_externo_renderizar($service, $url, 'Título <script> & "prueba"', 'contact-map');
    return ob_get_clean();
};
foreach (['maps' => 'https://www.google.com/maps/embed?pb=synthetic',
    'facebook' => 'https://www.facebook.com/plugins/post.php?href=synthetic'] as $service => $url) {
    $html = $render($service, $url);
    external_check(str_contains($html, '<template>') && str_contains($html, 'data-external-src='), 'destino inerte en template: ' . $service);
    external_check(!preg_match('/(?<![\w-])src\s*=/i', $html), 'sin src que provoque carga: ' . $service);
    external_check(str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>'), 'escape del título: ' . $service);
    external_check(str_contains($html, '<noscript>') && str_contains($html, 'data-external-deny'), 'alternativa y rechazo: ' . $service);
}
foreach (['http://www.google.com/maps/embed', 'https://example.invalid/maps/embed',
    'https://user@www.google.com/maps/embed', 'https://www.google.com:8443/maps/embed',
    'https://www.google.com/otro'] as $url) {
    external_check($render('maps', $url) === '', 'destino no autorizado sin salida');
}
external_check($render('otro', 'https://www.google.com/maps/embed') === '', 'servicio desconocido rechazado');
