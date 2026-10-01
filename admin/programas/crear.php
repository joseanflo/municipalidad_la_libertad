<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';

$values = [
    'titulo' => '',
    'resumen' => '',
    'descripcion' => '',
    'orden' => '0',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_validar_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }

    [$values, $errors] = programas_validar_datos($_POST);

    if ($errors === []) {
        try {
            $saved = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $slug = programas_generar_slug($pdo, $values['titulo']);
                try {
                    $statement = $pdo->prepare(
                        'INSERT INTO programas (autor_id, titulo, slug, resumen, descripcion, orden) '
                        . 'VALUES (:autor_id, :titulo, :slug, :resumen, :descripcion, :orden)'
                    );
                    $statement->execute([
                        'autor_id' => (int) $user['id'],
                        'titulo' => $values['titulo'],
                        'slug' => $slug,
                        'resumen' => programas_valor_bd($values['resumen']),
                        'descripcion' => programas_valor_bd($values['descripcion']),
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

            programas_redirigir_con_mensaje('El programa se creó correctamente.');
        } catch (Throwable) {
            $errors['form'] = 'No se pudo guardar el programa. Revisa los datos e intenta nuevamente.';
        }
    }
}

$pageTitle = 'Crear programa';
$submitLabel = 'Crear programa';
$formAction = 'crear.php';
require dirname(__DIR__) . '/includes/header.php';
?>
<section aria-labelledby="program-form-title">
    <div class="content-toolbar">
        <div>
            <p class="eyebrow">Gestión del portal</p>
            <h1 id="program-form-title">Crear programa</h1>
        </div>
    </div>
    <?php require __DIR__ . '/_formulario.php'; ?>
</section>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>