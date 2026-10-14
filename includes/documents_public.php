<?php

declare(strict_types=1);

require_once __DIR__ . '/document_paths.php';

function documentos_publicos_filtros(array $input): array
{
    $text = static function (mixed $value, int $length): string {
        return is_string($value) && preg_match('//u', $value) === 1
            && strlen($value) <= $length && preg_match('/[\x00-\x1f\x7f]/', $value) !== 1 ? trim($value) : '';
    };
    return ['q' => $text($input['q'] ?? '', 200), 'categoria' => $text($input['categoria'] ?? '', 400),
        'pagina' => max(1, min(1000000, (int) (filter_var($input['pagina'] ?? 1, FILTER_VALIDATE_INT) ?: 1)))];
}

function documentos_publicos_catalogo(PDO $pdo, array $filters): array
{
    $where = 'd.visible = 1'; $params = [];
    if ($filters['q'] !== '') {
        $where .= " AND (d.titulo LIKE :titulo ESCAPE '!' OR d.descripcion LIKE :descripcion ESCAPE '!')";
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']) . '%';
        $params['titulo'] = $pattern; $params['descripcion'] = $pattern;
    }
    if ($filters['categoria'] !== '') { $where .= ' AND d.categoria = :categoria'; $params['categoria'] = $filters['categoria']; }
    $statement = $pdo->prepare('SELECT COUNT(*) FROM documentos d WHERE ' . $where);
    $statement->execute($params); $total = (int) $statement->fetchColumn();
    $pages = max(1, (int) ceil($total / 24)); $page = min($filters['pagina'], $pages);
    $statement = $pdo->prepare('SELECT d.id,d.titulo,d.descripcion,d.categoria,a.tamano_bytes '
        . 'FROM documentos d LEFT JOIN archivos a ON a.id=d.archivo_id WHERE ' . $where
        . ' ORDER BY d.orden ASC,d.id ASC LIMIT 24 OFFSET ' . (($page - 1) * 24));
    $statement->execute($params);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    $categories = $pdo->query("SELECT DISTINCT categoria FROM documentos WHERE visible=1 AND categoria <> '' ORDER BY categoria ASC")->fetchAll(PDO::FETCH_COLUMN);
    return ['documentos' => $rows, 'categorias' => $categories, 'total' => $total, 'pagina' => $page, 'paginas' => $pages];
}

function documentos_publicos_id(mixed $value): ?int
{
    if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

/** Devuelve un descriptor abierto; el controlador no acepta rutas del visitante. */
function documentos_publicos_abrir(PDO $pdo, int $id): ?array
{
    $statement = $pdo->prepare('SELECT a.ruta,a.nombre_almacenado,a.nombre_original,a.mime_type,a.tamano_bytes '
        . 'FROM documentos d JOIN archivos a ON a.id=d.archivo_id WHERE d.id=:id AND d.visible=1');
    $statement->execute(['id' => $id]); $file = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$file || $file['mime_type'] !== 'application/pdf') return null;
    $path = documentos_archivo_ruta_segura($file);
    if ($path === null || !is_readable($path)) return null;
    $stream = @fopen($path, 'rb');
    if ($stream === false) return null;
    $stat = fstat($stream); $header = fread($stream, 8192);
    if ($stat === false || $stat['size'] < 1 || $stat['size'] > 26214400
        || $stat['size'] !== (int) $file['tamano_bytes'] || !is_string($header)
        || preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $header) !== 1
        || !extension_loaded('fileinfo') || (new finfo(FILEINFO_MIME_TYPE))->buffer($header) !== 'application/pdf'
        || !rewind($stream)) { fclose($stream); return null; }
    return ['stream' => $stream, 'size' => $stat['size'], 'disposition' => documentos_publicos_disposicion((string) $file['nombre_original'])];
}

function documentos_publicos_disposicion(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    if (preg_match('//u', $name) !== 1) $name = 'documento.pdf';
    $name = preg_replace('/[\x00-\x1f\x7f]/', '', $name) ?? 'documento.pdf';
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') $name = 'documento.pdf';
    $fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: 'documento.pdf';
    return 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($name);
}
