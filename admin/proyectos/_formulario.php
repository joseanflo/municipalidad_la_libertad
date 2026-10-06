<?php
if (!defined('ADMIN_PROYECTOS_AUTHENTICATED')) {
    http_response_code(404);
    exit;
}
?>
<?php if (!empty($errors['form'])): ?>
    <p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($errors['form']) ?></p>
<?php endif; ?>
<form class="project-form" method="post" action="<?= admin_escapar($formAction) ?>">
    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
    <div class="project-form-grid">
        <div class="project-field project-field-wide">
            <label for="titulo">Título <span aria-hidden="true">*</span></label>
            <input type="text" id="titulo" name="titulo" maxlength="200" required value="<?= admin_escapar($values['titulo']) ?>">
            <?php if (isset($errors['titulo'])): ?><span class="project-field-error"><?= admin_escapar($errors['titulo']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="resumen">Resumen</label>
            <input type="text" id="resumen" name="resumen" maxlength="500" aria-describedby="resumen-descripcion-ayuda<?= isset($errors['contenido_minimo']) ? ' resumen-descripcion-error' : '' ?>" value="<?= admin_escapar($values['resumen']) ?>">
            <?php if (isset($errors['resumen'])): ?><span class="project-field-error"><?= admin_escapar($errors['resumen']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="descripcion">Descripción</label>
            <textarea id="descripcion" name="descripcion" rows="7" aria-describedby="resumen-descripcion-ayuda<?= isset($errors['contenido_minimo']) ? ' resumen-descripcion-error' : '' ?>"><?= admin_escapar($values['descripcion']) ?></textarea>
            <span class="project-form-note" id="resumen-descripcion-ayuda">Completa al menos uno de estos campos: Resumen o Descripción.</span>
            <?php if (isset($errors['contenido_minimo'])): ?><span class="project-field-error" id="resumen-descripcion-error" role="alert"><?= admin_escapar($errors['contenido_minimo']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="ubicacion">Ubicación</label>
            <input type="text" id="ubicacion" name="ubicacion" maxlength="255" value="<?= admin_escapar($values['ubicacion']) ?>">
            <?php if (isset($errors['ubicacion'])): ?><span class="project-field-error"><?= admin_escapar($errors['ubicacion']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="fecha_inicio">Fecha de inicio</label>
            <input type="date" id="fecha_inicio" name="fecha_inicio" value="<?= admin_escapar($values['fecha_inicio']) ?>">
            <?php if (isset($errors['fecha_inicio'])): ?><span class="project-field-error"><?= admin_escapar($errors['fecha_inicio']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="fecha_finalizacion">Fecha de finalización</label>
            <input type="date" id="fecha_finalizacion" name="fecha_finalizacion" value="<?= admin_escapar($values['fecha_finalizacion']) ?>">
            <?php if (isset($errors['fecha_finalizacion'])): ?><span class="project-field-error"><?= admin_escapar($errors['fecha_finalizacion']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="orden">Orden</label>
            <input type="number" id="orden" name="orden" step="1" value="<?= admin_escapar($values['orden']) ?>" required>
            <?php if (isset($errors['orden'])): ?><span class="project-field-error"><?= admin_escapar($errors['orden']) ?></span><?php endif; ?>
        </div>
    </div>
    <p class="project-form-note">El proyecto se crea oculto. Puedes cambiar su visibilidad desde el listado.</p>
    <div class="project-form-actions">
        <button class="admin-button admin-button-primary" type="submit"><?= admin_escapar($submitLabel) ?></button>
        <a class="admin-button" href="index.php">Cancelar</a>
    </div>
</form>