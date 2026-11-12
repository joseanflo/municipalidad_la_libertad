<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/project_content.php';
$checks = 0;
function check_project(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function project_fixture(array $options = [], string $route = 'proyecto.php'): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __DIR__ . '/public_modules_fixture.php', json_encode(['route' => $route] + $options, JSON_THROW_ON_ERROR)], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Fixture start failed');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || $error !== '') throw new RuntimeException('Fixture failed: ' . $error);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}
function project_dom(string $html): DOMXPath {
    $doc = new DOMDocument(); @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($doc);
}
foreach ([null, '', '0', '-1', '1.5', '1 OR 1=1', ['1'], '9999999999999999999999', '999', '28'] as $id) {
    $result = project_fixture(['get' => ['id' => $id], 'project_images' => ['28' => 3]]);
    check_project($result['status'] === 404 && $result['error'] === null, 'Invalid/hidden/missing not 404');
    check_project(!str_contains($result['html'], 'OCULTO_NO_PUBLICAR') && !str_contains($result['html'], 'Foto 28/'), 'Private row exposed');
    check_project($result['project_gallery_queries'] === 0, 'Gallery queried for missing project');
}
$result = project_fixture(['get' => ['id' => '1'], 'fail' => true]);
check_project($result['status'] === 503 && !str_contains($result['html'], 'SECRET_FAILURE'), 'Data failure not controlled');
$result = project_fixture(['get' => ['id' => '1'], 'fail_project_gallery' => true]);
check_project($result['status'] === 503 && !str_contains($result['html'], 'SECRET_GALLERY_FAILURE') && !str_contains($result['html'], 'Resumen sintético'), 'Partial detail exposed after gallery failure');
foreach ([1, 2, 3, 6] as $count) {
    $result = project_fixture(['get' => ['id' => '1', 'pagina' => '2', 'origen' => 'catalogo'], 'project_images' => ['1' => $count, '28' => 3]]);
    check_project($result['status'] === 200 && $result['error'] === null, 'Detail failed');
    check_project($result['project_gallery_queries'] === 1, 'Gallery query duplicated');
    $xp = project_dom($result['html']);
    check_project($xp->query('//main//details')->length === 0, 'Obsolete details');
    check_project($xp->query('//h2[@id="project-gallery-title"]')->length === ($count > 1 ? 1 : 0), 'Empty gallery heading');
    $photos = $xp->query('//div[@class="project-photographs-grid"]//img');
    check_project($photos->length === $count - 1, 'Extra count incorrect');
    $urls = [];
    foreach ($photos as $position => $photo) {
        check_project($photo->getAttribute('alt') === 'Foto 1/' . ($count - $position) . ' <segura>', 'Order or text changed');
        check_project($photo->getAttribute('loading') === 'lazy', 'Extra not lazy');
        $urls[] = $photo->getAttribute('src');
    }
    $main = $xp->query('//figure[@class="project-detail-photo"]/img')->item(0);
    check_project($main !== null && !in_array($main->getAttribute('src'), $urls, true) && count(array_unique($urls)) === count($urls), 'Principal duplicated');
    check_project($xp->query('//a[contains(@class,"project-link") and @href="proyectos.php?pagina=2#obras-proyectos"]')->length === 1, 'Return context lost');
    check_project($xp->query('//a[contains(@class,"nav-link") and contains(@class,"active") and contains(@href,"pages/proyectos.php")]')->length === 1, 'Wrong active section');
}
foreach (['missing_main', 'unmarked_main', 'duplicate_extra', 'unsafe_extra'] as $mode) {
    $result = project_fixture(['get' => ['id' => '1'], 'project_images' => ['1' => 3], $mode => true]);
    $xp = project_dom($result['html']);
    check_project($result['status'] === 200, 'Defensive image handling failed');
    check_project($xp->query('//div[@class="project-photographs-grid"]//img')->length === match ($mode) {'unmarked_main' => 3, 'unsafe_extra' => 1, default => 2}, 'Defensive extra count incorrect');
}
foreach ([['Uno', " Uno\n " ,1], ['', 'Descripción',1], ['Resumen','',1], ['', '',0], ['Intro', "Descripción\n<script>bad</script>",2]] as [$summary, $description, $paragraphs]) {
    $result = project_fixture(['get' => ['id'=>'1'], 'project_texts'=>['1'=>[$summary,$description]]]);
    $xp = project_dom($result['html']);
    check_project($xp->query('//div[@class="project-content"]/p')->length === $paragraphs, 'Text duplicated or lost');
    check_project($xp->query('//main//script')->length === 0 && !str_contains($result['html'], '<script>bad'), 'Stored HTML interpreted');
}
foreach ([[], ['pagina'=>'2','origen'=>'https://example.test'], ['pagina'=>['2'],'origen'=>'catalogo'], ['pagina'=>'0','origen'=>'catalogo']] as $context) check_project(proyectos_publicos_regreso($context) === 'proyectos.php', 'Unsafe return context');
check_project(proyectos_publicos_regreso(['pagina'=>'3','origen'=>'destacado']) === 'proyectos.php?pagina=3#proyecto-destacado', 'Featured context lost');
$list = project_fixture(['get'=>['pagina'=>'2']], 'proyectos.php');
$xp = project_dom($list['html']);
check_project($list['project_gallery_queries'] === 0 && $xp->query('//main//details')->length === 0, 'List loads gallery/disclosures');
check_project($xp->query('//a[contains(@class,"project-detail-link")]')->length === 7, 'Page size changed');
check_project(str_contains($list['html'], 'pagina=2&amp;origen=catalogo'), 'Detail origin missing');
$program = project_fixture(['get' => ['slug' => 'programa-1']], 'programa.php');
$xp = project_dom($program['html']);
check_project($program['status'] === 200 && $xp->query('//section[@class="program-detail-gallery"]//img')->length === 1, 'Program detail regression');
$program = project_fixture([], 'programas.php');
$xp = project_dom($program['html']);
check_project($program['status'] === 200 && $xp->query('//a[@class="program-link" and contains(@href,"programa.php?slug=")]')->length === 9, 'Program pagination regression');
echo "PASS $checks project detail checks; isolated SQLite and synthetic files only.\n";
