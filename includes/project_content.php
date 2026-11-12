<?php

declare(strict_types=1);

/** Compare whitespace only; retain the original strings for presentation. */
function proyectos_publicos_contenido(array $project): array
{
    $summary = (string) ($project['resumen'] ?? '');
    $description = (string) ($project['descripcion'] ?? '');
    $normalize = static fn (string $text): string => trim(preg_replace('/[\s\p{Z}]+/u', ' ', $text) ?? $text);
    $summaryKey = $normalize($summary);
    $descriptionKey = $normalize($description);

    return [
        'principal' => $summaryKey !== '' ? $summary : ($descriptionKey !== '' ? $description : ''),
        'adicional' => $summaryKey !== '' && $descriptionKey !== '' && $summaryKey !== $descriptionKey
            ? $description : '',
    ];
}

function proyectos_publicos_renderizar_contenido(array $project, bool $complete = false): void
{
    $content = proyectos_publicos_contenido($project);
    if ($content['principal'] === '') return;
    $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<div class="project-content"><p class="project-content-primary">', $escape($content['principal']), '</p>';
    if ($complete && $content['adicional'] !== '') {
        echo '<p class="project-content-description">', $escape($content['adicional']), '</p>';
    }
    echo '</div>';
}

/** A local page number and a known section, never a user-provided redirect URL. */
function proyectos_publicos_regreso(array $context): string
{
    $page = $context['pagina'] ?? null;
    $section = $context['origen'] ?? null;
    if (!is_string($page) || preg_match('/\A[1-9][0-9]*\z/', $page) !== 1
        || filter_var($page, FILTER_VALIDATE_INT) === false
        || !in_array($section, ['destacado', 'catalogo'], true)) return 'proyectos.php';
    return 'proyectos.php?pagina=' . (int) $page . ($section === 'destacado' ? '#proyecto-destacado' : '#obras-proyectos');
}
