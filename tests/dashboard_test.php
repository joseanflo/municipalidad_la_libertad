<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/admin/includes/dashboard.php';
function admin_escapar(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function admin_token_csrf(): string { return 'test-only'; }

class DashboardPDO extends PDO
{
    public array $reads = [];
    public ?string $failTable = null;
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->reads[] = $query;
        if ($this->failTable !== null && str_contains($query, 'FROM '.$this->failTable)) throw new PDOException('private SQL');
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}
function dashboard_check(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo 'OK '.$label.PHP_EOL;
}
$pdo = new DashboardPDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (['proyectos','programas','noticias','documentos','tramites','publicaciones_facebook'] as $table) {
    $pdo->exec('CREATE TABLE '.$table.' (id INTEGER PRIMARY KEY, visible INTEGER, estado TEXT)');
    $pdo->exec("INSERT INTO $table VALUES (1,1,'borrador'),(2,0,'publicado'),(3,1,'estado_real')");
}
$pdo->exec('CREATE TABLE publicaciones_facebook_secciones (publicacion_facebook_id INTEGER, seccion TEXT)');
$pdo->exec("INSERT INTO publicaciones_facebook_secciones VALUES (1,'omm'),(1,'inicio'),(1,'omm'),(2,'noticias'),(3,'omm')");
$pdo->exec('CREATE TABLE mensajes_contacto (estado TEXT)');
$pdo->exec("INSERT INTO mensajes_contacto VALUES ('nuevo'),('nuevo'),('en_seguimiento'),('atendido')");
$pdo->exec('CREATE TABLE usuarios (estado TEXT)');
$pdo->exec("INSERT INTO usuarios VALUES ('activo'),('inactivo'),('activo')");
$admin = ['id'=>1,'rol'=>'Administrador'];
$editor = ['id'=>2,'rol'=>'Editor'];
$statistics = admin_dashboard_estadisticas($pdo, $admin);
dashboard_check(count($pdo->reads) === 9, 'una consulta agregada por bloque');
dashboard_check($statistics['contacto'] === ['Total'=>4,'Nuevos'=>2,'En seguimiento'=>1,'Atendidos'=>1], 'Contacto cuenta cada estado real');
dashboard_check($statistics['usuarios'] === ['Total'=>3,'Activos'=>2,'Inactivos'=>1], 'Usuarios cuenta activos e inactivos');
foreach ([$admin, $editor] as $actor) {
    $pdo->reads = [];
    $actual = admin_dashboard_estadisticas($pdo, $actor);
    dashboard_check($actual['contacto'] === ['Total'=>4,'Nuevos'=>2,'En seguimiento'=>1,'Atendidos'=>1], 'estados de Contacto conservados '.$actor['rol']);
    dashboard_check(($actual['usuarios'] ?? null) === ($actor['rol'] === 'Administrador' ? ['Total'=>3,'Activos'=>2,'Inactivos'=>1] : null), 'estados de Usuarios según rol '.$actor['rol']);
    foreach (['proyectos','programas','noticias','documentos','tramites','facebook','omm'] as $key) {
        dashboard_check($actual[$key] === ['Total'=>$key === 'omm' ? 2 : 3, 'Visibles'=>2, 'Ocultos'=>$key === 'omm' ? 0 : 1], 'solo total y visibilidad '.$key.' '.$actor['rol']);
    }
    foreach ($pdo->reads as $sql) {
        if (!str_contains($sql, 'FROM mensajes_contacto') && !str_contains($sql, 'FROM usuarios')) {
            dashboard_check(!preg_match('/\bestado\b/i', $sql), 'consulta de contenido sin estado '.$actor['rol']);
        }
    }
}
dashboard_check($statistics['omm']['Total'] === 2 && $statistics['facebook']['Total'] === 3, 'OMM es un subconjunto sin duplicar por ubicaciones');
$pdo->reads = [];
$editorStatistics = admin_dashboard_estadisticas($pdo, $editor);
dashboard_check(!isset($editorStatistics['usuarios']) && count($pdo->reads) === 8 && !str_contains(implode(' ', $pdo->reads), 'FROM usuarios'), 'Editor no consulta estadísticas de Usuarios');
$pdo->reads = [];
dashboard_check(admin_dashboard_estadisticas($pdo, ['id'=>3,'rol'=>'Visitante']) === [] && $pdo->reads === [], 'rol no autorizado sin consultas ni enlaces');
$pdo->failTable = 'noticias';
$failed = admin_dashboard_estadisticas($pdo, $admin);
dashboard_check($failed['noticias'] === null && $failed['contacto']['Total'] === 4, 'falla aislada sin cero incorrecto');
$pdo->exec('DELETE FROM mensajes_contacto');
dashboard_check(admin_dashboard_estadisticas($pdo, $admin)['contacto'] === ['Total'=>0,'Nuevos'=>0,'En seguimiento'=>0,'Atendidos'=>0], 'tabla vacía muestra ceros válidos');

// Only the in-memory fixture changes: exercise empty aggregates and failures for both roles.
$pdo->exec('DELETE FROM programas');
foreach ([$admin, $editor] as $actor) {
    $pdo->failTable = null;
    $actual = admin_dashboard_estadisticas($pdo, $actor);
    dashboard_check($actual['programas'] === ['Total'=>0,'Visibles'=>0,'Ocultos'=>0], 'contenido vacío conserva ceros '.$actor['rol']);
    dashboard_check($actual['contacto'] === ['Total'=>0,'Nuevos'=>0,'En seguimiento'=>0,'Atendidos'=>0], 'Contacto vacío conserva estados '.$actor['rol']);
    $pdo->failTable = 'programas';
    $actual = admin_dashboard_estadisticas($pdo, $actor);
    dashboard_check($actual['programas'] === null && $actual['facebook']['Total'] === 3, 'indisponibilidad aislada no se convierte en cero '.$actor['rol']);
    $modules = admin_dashboard_modulos($actor);
    $statistics = $actual;
    ob_start(); require dirname(__DIR__).'/admin/includes/dashboard_summary.php'; $failureHtml = ob_get_clean();
    dashboard_check(substr_count($failureHtml, 'No disponible') === 1 && !str_contains($failureHtml, 'private SQL'), 'error visible sin detalles técnicos '.$actor['rol']);
    $pdo->failTable = null;
    $statistics = admin_dashboard_estadisticas($pdo, $actor);
    ob_start(); require dirname(__DIR__).'/admin/includes/dashboard_summary.php'; $emptyHtml = ob_get_clean();
    dashboard_check(!str_contains($emptyHtml, 'No disponible') && str_contains($emptyHtml, '<dd>0</dd>'), 'ceros válidos presentados sin error '.$actor['rol']);
}
$pdo->failTable = null;

foreach (['admin'=>$admin,'editor'=>$editor] as $role=>$user) {
    $modules = admin_dashboard_modulos($user);
    $statistics = $role === 'admin' ? $failed : $editorStatistics;
    ob_start();
    require dirname(__DIR__).'/admin/includes/dashboard_summary.php';
    $html = ob_get_clean();
    dashboard_check(str_contains($html, 'usuarios/index.php') === ($role === 'admin'), 'enlace Usuarios según rol '.$role);
    dashboard_check(!str_contains($html, 'private SQL') && !str_contains($html, 'data-message-new-count'), 'estadísticas independientes de campanita '.$role);
    dashboard_check(!str_contains($html, 'Estado:') && !str_contains($html, 'borrador'), 'sin etiquetas técnicas de contenido '.$role);
    dashboard_check(substr_count($html, 'Publicaciones de Facebook asignadas a OMM') === 1, 'aclaración OMM única '.$role);
    preg_match_all('/href="([^"]+)"/', $html, $matches);
    foreach ($matches[1] as $url) dashboard_check(is_file(dirname(__DIR__).'/admin/'.$url), 'destino existente '.$url);
    if ($role === 'admin') dashboard_check(str_contains($html, 'No disponible'), 'error visible en plantilla');
    if (($argv[1] ?? '') === '--preview') {
        $user['nombre'] = 'Cuenta de prueba';
        $adminBasePath = '../admin/';
        $activePage = 'inicio';
        $pageTitle = 'Panel administrativo';
        $adminMessageKnownCount = 2;
        ob_start();
        require dirname(__DIR__).'/admin/includes/header.php';
        echo $html;
        require dirname(__DIR__).'/admin/includes/footer.php';
        $preview = ob_get_clean();
        file_put_contents(__DIR__.'/dashboard_preview_'.$role.'.html', $preview);
    }
}
