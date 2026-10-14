<?php
if (!defined('ADMIN_FACEBOOK_AUTHENTICATED')) {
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
            <label for="url-publicacion">URL oficial de la publicación <span aria-hidden="true">*</span></label>
            <input type="url" id="url-publicacion" name="url_publicacion" maxlength="500" required value="<?= admin_escapar($values['url_publicacion']) ?>" placeholder="https://www.facebook.com/..." spellcheck="false">
            <span class="project-form-note">Puedes pegar «Copiar enlace». Intentaremos obtener su enlace permanente sin iniciar sesión. Si Facebook no lo proporciona, usa el enlace de la fecha u opción Insertar.</span>
            <?php if (isset($errors['url_publicacion'])): ?><span class="project-field-error"><?= admin_escapar($errors['url_publicacion']) ?></span><?php endif; ?>
        </div>
        <div class="project-field project-field-wide">
            <label for="titulo-descripcion">Título o descripción administrativa</label>
            <input type="text" id="titulo-descripcion" name="titulo_descripcion" maxlength="500" value="<?= admin_escapar($values['titulo_descripcion']) ?>">
            <?php if (isset($errors['titulo_descripcion'])): ?><span class="project-field-error"><?= admin_escapar($errors['titulo_descripcion']) ?></span><?php endif; ?>
        </div>
        <fieldset class="project-field project-field-wide project-fieldset facebook-publication-sections">
            <legend class="project-field-label">Ubicaciones <span aria-hidden="true">*</span></legend>
            <?php foreach (publicaciones_facebook_secciones_disponibles() as $sectionId => $sectionLabel): ?>
                <label class="facebook-publication-checkbox-option">
                    <input class="facebook-publication-checkbox" type="checkbox" name="secciones[]" value="<?= admin_escapar($sectionId) ?>"<?= in_array($sectionId, $values['secciones'], true) ? ' checked' : '' ?>>
                    <?= admin_escapar($sectionLabel) ?>
                </label>
            <?php endforeach; ?>
            <?php if (isset($errors['secciones'])): ?><span class="project-field-error"><?= admin_escapar($errors['secciones']) ?></span><?php endif; ?>
        </fieldset>
        <div class="project-field">
            <label for="orden">Orden</label>
            <input type="number" id="orden" name="orden" min="-2147483648" max="2147483647" step="1" required value="<?= admin_escapar($values['orden']) ?>">
            <?php if (isset($errors['orden'])): ?><span class="project-field-error"><?= admin_escapar($errors['orden']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <span class="project-field-label">Visibilidad</span>
            <label class="facebook-publication-checkbox-option">
                <input type="hidden" name="visible" value="0">
                <input class="facebook-publication-checkbox" type="checkbox" name="visible" value="1"<?= $values['visible'] === '1' ? ' checked' : '' ?>>
                Visible
            </label>
            <?php if (isset($errors['visible'])): ?><span class="project-field-error"><?= admin_escapar($errors['visible']) ?></span><?php endif; ?>
        </div>
    </div>
    <p class="project-form-note">Se guarda solo el enlace permanente y los datos administrativos, sin importar imágenes ni videos. Una URL válida no garantiza que Facebook permita insertarla.</p>
    <div class="project-form-actions">
        <button class="admin-button admin-button-primary" type="submit"><?= admin_escapar($submitLabel) ?></button>
        <a class="admin-button" href="index.php">Cancelar</a>
    </div>
</form>
