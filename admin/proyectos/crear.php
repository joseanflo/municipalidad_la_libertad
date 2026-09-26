<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

$values = [
    'titulo' => '',
    'resumen' => '',
    'descripcion' => '',
    'ubicacion' => '',
    'fecha_inicio' => '',
    'fecha_finalizacion' => '',
    'orden' => '0',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = proyectos_validar_datos($_POST);

    if ($errors === []) {
        try {
            $saved = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $slug = proyectos_generar_slug($pdo, $values['titulo']);
                try {
                    $statement = $pdo->prepare(
                        'INSERT INTO proyectos '
                        . '(autor_id, titulo, slug, resumen, descripcion, ubicacion, fecha_inicio, fecha_finalizacion, orden) '
                        . 'VALUES (:autor_id, :titulo, :slug, :resumen, :descripcion, :ubicacion, :fecha_inicio, :fecha_finalizacion, :orden)'
                    );
                    $statement->execute([
                        'autor_id' => (int) $user['id'],
                        'titulo' => $values['titulo'],
                        'slug' => $slug,
                        'resumen' => proyectos_valor_bd($values['resumen']),
                        'descripcion' => proyectos_valor_bd($values['descripcion']),
                        'ubicacion' => proyectos_valor_bd($values['ubicacion']),
                        'fecha_inicio' => proyectos_valor_bd($values['fecha_inicio']),
                        'fecha_finalizacion' => proyectos_valor_bd($values['fecha_finalizacion']),
                        'orden' => (int) $values['orden'],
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
                throw new RuntimeException('No se pudo reservar un identificador único.');
            }

            proyectos_redirigir_con_mensaje('El proyecto se creó correctamente.');
        } catch (Throwable) {
            $errors['form'] = 'No se pudo guardar el proyecto. Revisa los datos e intenta nuevamente.';
        }
    }
}

$pageTitle = 'Crear proyecto';
$submitLabel = 'Crear proyecto';
$formAction = 'crear.php';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="project-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="project-form-title">Crear proyecto</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>