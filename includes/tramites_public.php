<?php
declare(strict_types=1);

function tramites_publicos_escapar(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tramites_publicos_filtros(array $input): array
{
    $q = $input['tramite_q'] ?? '';
    if (!is_string($q) || strlen($q) > 800 || preg_match('//u', $q) !== 1
        || preg_match('/[\x00-\x1f\x7f]/', $q) || preg_match_all('/./us', $q) > 200) $q = '';
    $raw = $input['tramite_pagina'] ?? '1';
    $page = is_string($raw) && preg_match('/\A[1-9][0-9]{0,6}\z/', $raw) ? min(1000000, (int) $raw) : 1;
    return ['q' => trim($q), 'pagina' => $page];
}

function tramites_publicos_id(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,18}\z/', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function tramites_publicos_extracto(mixed $summary, mixed $description, int $limit = 220): string
{
    $hasSummary = is_string($summary) && trim($summary) !== '';
    $text = $hasSummary ? $summary : (string) ($description ?? '');
    $text = preg_replace('/\s+/u', ' ', strip_tags($text));
    if (!is_string($text)) return '';
    $text = trim($text);
    if ($hasSummary || preg_match_all('/./us', $text) <= $limit) return $text;
    preg_match('/\A.{0,' . $limit . '}/us', $text, $match);
    $cut = $match[0] ?? '';
    $space = strrpos($cut, ' ');
    return rtrim($space !== false && $space > strlen($cut) / 2 ? substr($cut, 0, $space) : $cut) . '…';
}

/** Dos consultas acotadas; no recuperar campos extensos ajenos a las tarjetas. */
function tramites_publicos_catalogo(PDO $pdo, array $filters): array
{
    $where = 'visible = 1'; $params = [];
    if ($filters['q'] !== '') {
        $where .= " AND (titulo LIKE :titulo ESCAPE '!' OR resumen LIKE :resumen ESCAPE '!')";
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']) . '%';
        $params = ['titulo' => $pattern, 'resumen' => $pattern];
    }
    $s = $pdo->prepare('SELECT COUNT(*) FROM tramites WHERE ' . $where);
    $s->execute($params); $total = (int) $s->fetchColumn();
    $pages = max(1, (int) ceil($total / 9)); $page = min($filters['pagina'], $pages);
    $s = $pdo->prepare('SELECT id, titulo, resumen, descripcion FROM tramites WHERE ' . $where . ' ORDER BY orden ASC, id DESC LIMIT :limit OFFSET :offset');
    foreach ($params as $key => $value) $s->bindValue(':' . $key, $value, PDO::PARAM_STR);
    $s->bindValue(':limit', 9, PDO::PARAM_INT); $s->bindValue(':offset', ($page - 1) * 9, PDO::PARAM_INT);
    $s->execute();
    return ['items' => $s->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'pagina' => $page, 'paginas' => $pages];
}

function tramites_publicos_obtener(PDO $pdo, int $id): ?array
{
    $s = $pdo->prepare('SELECT id,titulo,descripcion,requisitos,procedimiento,oficina_responsable,horario_atencion,costo,plazo FROM tramites WHERE id=:id AND visible=1');
    $s->execute(['id' => $id]); $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function tramites_publicos_url(array $filters, int $page = 1, array $documentState = []): string
{
    $params = [];
    // Estado de Documentos ya normalizado por su helper existente; nunca aceptar destinos externos.
    foreach (['q','categoria','pagina'] as $key) if (isset($documentState[$key]) && (is_string($documentState[$key]) || is_int($documentState[$key]))) $params[$key] = $documentState[$key];
    if ($filters['q'] !== '') $params['tramite_q'] = $filters['q'];
    if ($page > 1) $params['tramite_pagina'] = $page;
    return 'servicios.php' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)) . '#tramites';
}
