<?php
if (!defined('ADMIN_NOTICIAS_AUTHENTICATED')) {
    http_response_code(404);
    exit;
}
?>
<?php if (!empty($errors['form'])): ?>
    <p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($errors['form']) ?></p>
<?php endif; ?>
<form class="project-form" method="post" action="<?= admin_escapar($formAction) ?>"<?= !empty($allowNewsImageUpload) ? ' enctype="multipart/form-data"' : '' ?>>
    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
    <div class="project-form-grid">
        <div class="project-field project-field-wide">
            <label for="titulo">Título <span aria-hidden="true">*</span></label>
            <input type="text" id="titulo" name="titulo" maxlength="200" required value="<?= admin_escapar($values['titulo']) ?>">
            <?php if (isset($errors['titulo'])): ?><span class="project-field-error"><?= admin_escapar($errors['titulo']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="resumen">Resumen</label>
            <input type="text" id="resumen" name="resumen" maxlength="500" value="<?= admin_escapar($values['resumen']) ?>">
            <?php if (isset($errors['resumen'])): ?><span class="project-field-error"><?= admin_escapar($errors['resumen']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="contenido">Contenido <span aria-hidden="true">*</span></label>
            <textarea id="contenido" name="contenido" rows="10" required><?= admin_escapar($values['contenido']) ?></textarea>
            <?php if (isset($errors['contenido'])): ?><span class="project-field-error"><?= admin_escapar($errors['contenido']) ?></span><?php endif; ?>
        </div>
        <?php if (!empty($allowNewsImageUpload)): ?>
            <div class="project-field project-field-wide">
                <label for="imagenes-noticia">Imágenes</label>
                <input type="file" id="imagenes-noticia" name="imagenes[]" accept="image/jpeg,image/png,image/webp" multiple>
                <span class="project-form-note">JPG, PNG o WEBP · Máximo 5 MB por imagen</span>
                <?php if (is_string($imageUploadError ?? null)): ?><span class="project-field-error" role="alert"><?= admin_escapar((string) ($imageUploadError ?? '')) ?></span><?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="project-field">
            <label for="fecha-publicacion">Fecha de publicación</label>
            <input type="datetime-local" id="fecha-publicacion" name="fecha_publicacion" value="<?= admin_escapar($values['fecha_publicacion']) ?>">
            <?php if (isset($errors['fecha_publicacion'])): ?><span class="project-field-error"><?= admin_escapar($errors['fecha_publicacion']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <label for="orden">Orden</label>
            <input type="number" id="orden" name="orden" min="-2147483648" max="2147483647" step="1" required value="<?= admin_escapar($values['orden']) ?>">
            <?php if (isset($errors['orden'])): ?><span class="project-field-error"><?= admin_escapar($errors['orden']) ?></span><?php endif; ?>
        </div>
    </div>
    <p class="project-form-note">El slug se genera desde el título. La noticia se crea oculta; puedes hacerla visible desde el listado.</p>
    <div class="project-form-actions">
        <button class="admin-button admin-button-primary" type="submit"><?= admin_escapar($submitLabel) ?></button>
        <a class="admin-button" href="index.php">Cancelar</a>
    </div>
</form>