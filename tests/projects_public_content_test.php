<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/project_content.php';

$checks = 0;
$verify = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) throw new RuntimeException($message);
    $checks++;
};
$long = "Primera línea\n\nSegunda línea <script>alert(1)</script> & \"texto\"\n"
    . 'https://example.test/' . str_repeat('palabralarga', 500);
$cases = [
    ['Resumen', 'Descripción distinta', 'Resumen', 'Descripción distinta'],
    ['', 'Solo descripción', 'Solo descripción', ''],
    ['Solo resumen', '', 'Solo resumen', ''],
    ['', '', '', ''],
    ['  ', "\n\t", '', ''],
    ["  Uno\n dos  ", "Uno \t dos", "  Uno\n dos  ", ''],
    ["Uno\u{00A0}dos", 'Uno dos', "Uno\u{00A0}dos", ''],
    ['Resumen', 'Resumen con información adicional', 'Resumen', 'Resumen con información adicional'],
    ['Texto', 'texto', 'Texto', 'texto'],
    ['<b>Resumen</b>', $long, '<b>Resumen</b>', $long],
    ['', $long, $long, ''],
    ["\n", "  Descripción\noriginal  ", "  Descripción\noriginal  ", ''],
];
foreach ($cases as [$summary, $description, $primary, $additional]) {
    $project = ['resumen' => $summary, 'descripcion' => $description];
    $verify(proyectos_publicos_contenido($project) === ['principal' => $primary, 'adicional' => $additional], 'Selection or original text changed');
    ob_start(); proyectos_publicos_renderizar_contenido($project, true); $html = ob_get_clean();
    if ($primary === '') {
        $verify($html === '', 'Empty project must not render an empty component');
        continue;
    }
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $details = $document->getElementsByTagName('details');
    $verify($details->length === 0, 'Obsolete disclosure rendered');
    $verify(str_contains($html, htmlspecialchars($primary, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), 'Primary text changed or was not escaped');
    $verify($document->getElementsByTagName('script')->length === 0 && $document->getElementsByTagName('b')->length === 0, 'Stored HTML interpreted');
    if ($additional !== '') {
        $verify(str_contains($html, htmlspecialchars($additional, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), 'Additional text changed, truncated or not escaped');
        $verify(!str_contains($html, 'role=') && !str_contains($html, '<button') && !str_contains($html, 'onclick='), 'Unnecessary interactive controls');
    }
}
$verify(proyectos_publicos_contenido([]) === ['principal' => '', 'adicional' => ''], 'Missing fields not handled');
echo "PASS {$checks} project content checks; no database or filesystem writes.\n";
