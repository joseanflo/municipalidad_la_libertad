<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/documents_public.php';
// El renderizador aislado de Servicios retira los require de la plantilla.
require_once dirname(__DIR__) . '/includes/tramites_public.php';
function verify(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FALLO: ' . $label);
    echo 'OK: ', $label, PHP_EOL;
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE documentos (id INTEGER PRIMARY KEY,archivo_id INTEGER,titulo TEXT,descripcion TEXT,categoria TEXT,visible INTEGER,orden INTEGER)');
$pdo->exec('CREATE TABLE archivos (id INTEGER PRIMARY KEY,ruta TEXT,nombre_almacenado TEXT,nombre_original TEXT,mime_type TEXT,tamano_bytes INTEGER)');
$temporary = sys_get_temp_dir() . '/municipal-public-' . bin2hex(random_bytes(8));
$oldDirectory = getenv('DOCUMENT_STORAGE_DIR');
$paths = [];
try {
    if (!mkdir($temporary, 0700)) throw new RuntimeException('No se pudo crear fixture privado');
    putenv('DOCUMENT_STORAGE_DIR=' . $temporary);
    $name = str_repeat('a', 32) . '.pdf'; $path = $temporary . '/' . $name; $paths[] = $path;
    $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    file_put_contents($path, $pdf);
    $insert = $pdo->prepare('INSERT INTO archivos VALUES (?,?,?,?,?,?)');
    $insert->execute([1, 'privados/documentos/' . $name, $name, 'Acta pública 2026.pdf', 'application/pdf', strlen($pdf)]);
    $pdo->exec("INSERT INTO documentos VALUES (1,1,'Licencia','Solicitud vecinal','Gestiones',1,2),(2,1,'Acta','Consulta vecinal','Actas',1,1),(3,1,'Oculto','Reservado','Privado',0,0),(4,999,'Sin archivo','Disponible próximamente','Gestiones',1,2)");
    $catalog = documentos_publicos_catalogo($pdo, documentos_publicos_filtros([]));
    verify(array_column($catalog['documentos'], 'id') === [2,1,4], 'visibilidad y orden estable por orden/id');
    verify($catalog['categorias'] === ['Actas','Gestiones'], 'categorías solo de documentos visibles');
    foreach ([['q' => 'Licencia'], ['q' => 'Solicitud'], ['q' => 'vecinal', 'categoria' => 'Gestiones']] as $filters) {
        $result = documentos_publicos_catalogo($pdo, documentos_publicos_filtros($filters));
        verify(array_column($result['documentos'], 'id') === [1], 'búsqueda por título/descripcion y combinación');
    }
    verify(documentos_publicos_catalogo($pdo, documentos_publicos_filtros(['categoria' => 'Actas']))['total'] === 1, 'categoría');
    foreach (['inexistente', '%', "' OR 1=1 --"] as $query) {
        verify(documentos_publicos_catalogo($pdo, documentos_publicos_filtros(['q' => $query]))['total'] === 0, 'sin resultados y búsqueda literal segura');
    }
    verify(documentos_publicos_filtros(['q' => [], 'categoria' => [], 'pagina' => []]) === ['q'=>'','categoria'=>'','pagina'=>1], 'parámetros no escalares seguros');
    foreach ([null, [], '0', '-1', '1 OR 1=1', '../1', '9999999999999999999'] as $id) verify(documentos_publicos_id($id) === null, 'ID inválido rechazado');
    verify(documentos_publicos_id('1') === 1, 'ID válido');
    $download = documentos_publicos_abrir($pdo, 1);
    verify($download !== null && stream_get_contents($download['stream']) === $pdf, 'descarga visible con bytes exactos');
    verify(str_contains($download['disposition'], "filename*=UTF-8''Acta%20p%C3%BAblica%202026.pdf") && !str_contains($download['disposition'], $temporary), 'nombre UTF-8 sin rutas privadas');
    fclose($download['stream']);
    verify(documentos_publicos_abrir($pdo, 3) === null, 'oculto bloqueado incluso con ID directo');
    verify(documentos_publicos_abrir($pdo, 999) === null && documentos_publicos_abrir($pdo, 4) === null, 'inexistente o sin archivo bloqueado');
    $pdo->exec("UPDATE archivos SET ruta='../../secreto.pdf' WHERE id=1");
    verify(documentos_publicos_abrir($pdo, 1) === null, 'traversal rechazado');
    $pdo->prepare('UPDATE archivos SET ruta=? WHERE id=1')->execute(['privados/documentos/' . $name]);
    file_put_contents($path, 'contenido no PDF');
    verify(documentos_publicos_abrir($pdo, 1) === null, 'archivo físico incorrecto rechazado');
    unlink($path);
    verify(documentos_publicos_abrir($pdo, 1) === null, 'archivo físico ausente controlado');
    verify(!preg_match('/[\r\n]/', documentos_publicos_disposicion("acta\r\nX-Test: malo.pdf")), 'inyección de cabeceras rechazada');
    for ($id=5;$id<=31;$id++) $pdo->exec("INSERT INTO documentos VALUES ($id,1,'Documento','Detalle','Actas',1,3)");
    $page = documentos_publicos_catalogo($pdo, documentos_publicos_filtros(['pagina' => 2]));
    verify($page['total'] === 30 && $page['paginas'] === 2 && count($page['documentos']) === 6, 'paginación acotada a 24 y orden estable');
    $pdo->exec("UPDATE documentos SET titulo='<script>alert(1)</script>',descripcion='Texto <b>sin HTML</b>' WHERE id=1");
    $render = static function (array $query) use ($pdo): string {
        $source = file_get_contents(dirname(__DIR__) . '/pages/servicios.php');
        $source = preg_replace('/^(?:require_once|require).*;\\s*$/m', '', $source);
        $source = str_replace("<?php require_once __DIR__ . '/../includes/footer.php'; ?>", '', $source);
        $source = str_replace("require_once __DIR__ . '/../includes/header.php'; ?>", '?>', $source);
        $source = str_replace('obtener_conexion()', '$pdo', $source);
        $_GET = $query;
        ob_start();
        try { eval('?>' . $source); return ob_get_contents(); }
        finally { ob_end_clean(); }
    };
    $html = $render([]);
    verify(substr_count($html, 'class="service-access-card"') === 2, 'dos accesos principales sin contacto redundante');
    $paginationHtml = $render(['q' => 'Documento', 'categoria' => 'Actas', 'pagina' => 2]);
    verify(str_contains($paginationHtml, 'q=Documento&amp;categoria=Actas&amp;pagina=1#documentos-requisitos'), 'paginación conserva filtros y fragmento');
    verify(!str_contains($html, '<script>alert(1)</script>') && str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'escape HTML del catálogo real');
    verify(str_contains($html, 'descargar_documento.php?id=1') && !str_contains($html, 'privados/documentos'), 'enlace por ID sin rutas privadas');
    verify(str_contains($html, 'method="get"') && str_contains($html, 'name="categoria"'), 'filtros accesibles sin JavaScript');
    verify(str_contains($render(['q' => 'no hay coincidencia']), 'No se encontraron documentos con estos filtros.'), 'estado sin resultados en plantilla real');
    $pdo->exec('UPDATE documentos SET visible=0');
    verify(str_contains($render([]), 'No hay documentos públicos disponibles por el momento.'), 'estado vacío en plantilla real');
    $empty = documentos_publicos_catalogo($pdo, documentos_publicos_filtros([]));
    verify($empty['documentos'] === [] && $empty['categorias'] === [], 'estado vacío');
    $pdo->exec('DROP TABLE documentos');
    verify(str_contains($render([]), 'No se pudieron cargar los documentos.') && !str_contains($render([]), 'SQLSTATE'), 'error de consulta controlado sin detalles técnicos');
} finally {
    putenv($oldDirectory === false ? 'DOCUMENT_STORAGE_DIR' : 'DOCUMENT_STORAGE_DIR=' . $oldDirectory);
    foreach ($paths as $path) if (is_file($path) && !unlink($path)) throw new RuntimeException('Limpieza fallida');
    if (is_dir($temporary) && !rmdir($temporary)) throw new RuntimeException('Limpieza fallida');
    echo 'OK: temporales eliminados', PHP_EOL;
}
