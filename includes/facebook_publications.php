<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/facebook_urls.php';

function facebook_publico_escapar(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function facebook_publico_url_valida(string $url): bool
{
    return facebook_url_normalizar($url) !== null;
}

function facebook_publico_obtener_publicaciones(PDO $pdo, string $section, int $limit = 3, int $offset = 0): array
{
    if (!in_array($section, ['inicio', 'noticias', 'omm'], true) || $limit < 1 || $limit > 12 || $offset < 0) {
        throw new InvalidArgumentException('Sección o límite de publicaciones no válido.');
    }

    $statement = $pdo->prepare(
        'SELECT p.id, p.url_publicacion, p.titulo_descripcion, p.fecha_publicacion '
        . 'FROM publicaciones_facebook p '
        . 'INNER JOIN publicaciones_facebook_secciones s ON s.publicacion_facebook_id = p.id '
        . 'WHERE p.visible = 1 AND s.seccion = :section '
        . 'ORDER BY p.orden ASC, (p.fecha_publicacion IS NULL) ASC, p.fecha_publicacion DESC, p.id DESC '
        . 'LIMIT :limit OFFSET :offset'
    );
    $statement->bindValue(':section', $section, PDO::PARAM_STR);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

function facebook_publico_obtener_pagina(PDO $pdo, string $section, int $page, int $pageSize = 6): array
{
    if (!in_array($section, ['inicio', 'noticias', 'omm'], true) || $pageSize < 1 || $pageSize > 12) {
        throw new InvalidArgumentException('Sección o tamaño de página no válido.');
    }
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM publicaciones_facebook p '
        . 'INNER JOIN publicaciones_facebook_secciones s ON s.publicacion_facebook_id = p.id '
        . 'WHERE p.visible = 1 AND s.seccion = :section'
    );
    $statement->execute(['section' => $section]);
    $totalItems = (int) $statement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalItems / $pageSize));
    $page = min(max(1, $page), $totalPages);

    return [
        'items' => facebook_publico_obtener_publicaciones($pdo, $section, $pageSize, ($page - 1) * $pageSize),
        'page' => $page,
        'total_pages' => $totalPages,
        'total_items' => $totalItems,
    ];
}
