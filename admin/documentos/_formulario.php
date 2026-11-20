<?php
if (!defined('ADMIN_DOCUMENTOS_AUTHENTICATED')) {
    http_response_code(404);
    exit;
}
?>
<?php if (isset($errors['form'])): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($errors['form']) ?></p><?php endif; ?>
<form class="project-form" method="post" action="<?= admin_escapar($formAction ?? 'crear.php') ?>" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
    <div class="project-form-grid">
        <div class="project-field project-field-wide">
            <label for="titulo">Título *</label><input id="titulo" name="titulo" type="text" maxlength="200" required value="<?= admin_escapar($values['titulo']) ?>">
            <?php if (isset($errors['titulo'])): ?><span class="project-field-error"><?= admin_escapar($errors['titulo']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" rows="5"><?= admin_escapar($values['descripcion']) ?></textarea>
            <?php if (isset($errors['descripcion'])): ?><span class="project-field-error"><?= admin_escapar($errors['descripcion']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="categoria">Categoría *</label><input id="categoria" name="categoria" type="text" maxlength="100" required value="<?= admin_escapar($values['categoria']) ?>">
            <?php if (isset($errors['categoria'])): ?><span class="project-field-error"><?= admin_escapar($errors['categoria']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="orden">Orden *</label><input id="orden" name="orden" type="number" min="0" max="2147483647" step="1" required value="<?= admin_escapar($values['orden']) ?>">
            <span class="project-form-note">Orden ascendente: 0, 1, 2, 3…</span>
            <?php if (isset($errors['orden'])): ?><span class="project-field-error"><?= admin_escapar($errors['orden']) ?></span><?php endif; ?>
        </div>
        <?php if (!empty($isEditing)): ?>
        <div class="project-field">
            <span class="project-field-label">Visibilidad</span>
            <label class="facebook-publication-checkbox-option">
                <input type="hidden" name="visible" value="0">
                <input class="facebook-publication-checkbox" type="checkbox" name="visible" value="1"<?= $values['visible'] === '1' ? ' checked' : '' ?>>
                Visible
            </label>
            <?php if (isset($errors['visible'])): ?><span class="project-field-error"><?= admin_escapar($errors['visible']) ?></span><?php endif; ?>
        </div>
        <?php else: ?>
        <input type="hidden" name="visible" value="0">
        <p class="project-form-note project-field-wide">El documento se guardará oculto. Revísalo antes de hacerlo visible desde Editar.</p>
        <?php endif; ?>
        <div class="project-field project-field-wide">
            <?php if (!empty($isEditing)): ?>
                <span class="project-field-label">PDF actual</span>
                <p class="project-form-note"><?= admin_escapar((string) $document['nombre_original']) ?> · <?= admin_escapar(number_format((int) $document['tamano_bytes'] / 1000000, 2, ',', '.')) ?> MB</p>
                <label for="pdf">Reemplazar PDF (opcional)</label>
                <input id="pdf" name="pdf" type="file" accept=".pdf,application/pdf">
                <span class="project-form-note">Si no seleccionás otro archivo, se conservará el PDF actual. Si reemplazás el PDF, el documento quedará oculto aunque marques Visible.</span>
            <?php else: ?>
                <label for="pdf">Archivo PDF *</label><input id="pdf" name="pdf" type="file" accept=".pdf,application/pdf" required>
            <?php endif; ?>
            <span class="project-form-note">Solo PDF · Tamaño máximo: 26,21 MB. Tras un error, selecciona nuevamente el archivo.</span>
            <?php if (isset($errors['pdf'])): ?><span class="project-field-error" role="alert"><?= admin_escapar($errors['pdf']) ?></span><?php endif; ?>
        </div>
    </div>
    <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit"><?= !empty($isEditing) ? 'Guardar cambios' : 'Registrar documento' ?></button><a class="admin-button" href="index.php">Cancelar</a></div>
</form>
