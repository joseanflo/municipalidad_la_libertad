<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

$newsId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($newsId === false || $newsId < 1) {
    http_response_code(404);
    exit('No se encontró la noticia solicitada.');
}

try {
    $statement = $pdo->prepare(
        'SELECT id, titulo, slug, resumen, contenido, fecha_publicacion, orden '
        . 'FROM noticias WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $newsId]);
    $news = $statement->fetch();
} catch (Throwable) {
    http_response_code(503);
    exit('No se pudo cargar la noticia. Intenta nuevamente más tarde.');
}

if (!is_array($news)) {
    http_response_code(404);
    exit('No se encontró la noticia solicitada.');
}

$values = [
    'titulo' => (string) $news['titulo'],
    'resumen' => (string) ($news['resumen'] ?? ''),
    'contenido' => (string) $news['contenido'],
    'fecha_publicacion' => noticias_fecha_publicacion_formulario($news['fecha_publicacion'] ?? null),
    'orden' => (string) $news['orden'],
];
$originalTitle = $values['titulo'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = noticias_validar_datos($_POST);

    if ($errors === []) {
        try {
            $saved = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $slug = $values['titulo'] === $originalTitle
                    ? (string) $news['slug']
                    : noticias_generar_slug($pdo, $values['titulo'], (int) $news['id']);
                try {
                    $statement = $pdo->prepare(
                        'UPDATE noticias SET titulo = :titulo, slug = :slug, resumen = :resumen, '
                        . 'contenido = :contenido, fecha_publicacion = :fecha_publicacion, orden = :orden '
                        . 'WHERE id = :id'
                    );
                    $statement->execute([
                        'titulo' => $values['titulo'],
                        'slug' => $slug,
                        'resumen' => noticias_valor_bd($values['resumen']),
                        'contenido' => $values['contenido'],
                        'fecha_publicacion' => noticias_fecha_publicacion_bd($values['fecha_publicacion']),
                        'orden' => (int) $values['orden'],
                        'id' => (int) $news['id'],
                    ]);
                    $saved = true;
                    break;
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000' || $attempt === 4) {
                        throw $exception;
                    }
                }
            }

            if (!$saved) {
                throw new RuntimeException('No se pudo reservar un slug único.');
            }

            noticias_redirigir_con_mensaje('La noticia se actualizó correctamente.');
        } catch (Throwable) {
            $errors['form'] = 'No se pudo actualizar la noticia. Revisa los datos e intenta nuevamente.';
        }
    }
}

$pageTitle = 'Editar noticia';
$submitLabel = 'Guardar cambios';
$formAction = 'editar.php?id=' . (int) $news['id'];
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="news-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="news-form-title">Editar noticia</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>