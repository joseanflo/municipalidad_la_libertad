<?php
if (!defined('ADMIN_TRAMITES_AUTHENTICATED')) { http_response_code(404); exit; }
?>
<?php if (isset($errors['form'])): ?><p class="admin-alert admin-alert-error" role="alert"><?= admin_escapar($errors['form']) ?></p><?php endif; ?>
<form class="project-form" method="post" action="<?= admin_escapar($formAction ?? 'crear.php') ?>">
    <input type="hidden" name="csrf_token" value="<?= admin_escapar(admin_token_csrf()) ?>">
    <div class="project-form-grid">
        <?php foreach (tramites_campos() as $field => [$label, $max, $required]): $multiline = in_array($field, ['resumen', 'descripcion', 'requisitos', 'procedimiento'], true); ?>
        <div class="project-field<?= $multiline ? ' project-field-wide' : '' ?>">
            <label for="<?= $field ?>"><?= admin_escapar($label) ?><?= $required ? ' *' : '' ?></label>
            <?php if ($multiline): ?>
                <textarea id="<?= $field ?>" name="<?= $field ?>" rows="<?= $field === 'resumen' ? 2 : 5 ?>"<?= $field === 'resumen' ? ' style="min-height: 0;"' : '' ?> maxlength="<?= $max ?>"<?= $required ? ' required' : '' ?>><?= admin_escapar($values[$field]) ?></textarea>
            <?php else: ?>
                <input id="<?= $field ?>" name="<?= $field ?>" type="text" maxlength="<?= $max ?>"<?= $required ? ' required' : '' ?> value="<?= admin_escapar($values[$field]) ?>">
            <?php endif; ?>
            <?php if (isset($errors[$field])): ?><span class="project-field-error"><?= admin_escapar($errors[$field]) ?></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="project-field">
            <label for="orden">Orden *</label><input id="orden" name="orden" type="number" min="0" max="2147483647" step="1" required value="<?= admin_escapar($values['orden']) ?>">
            <span class="project-form-note">Orden ascendente. Los campos opcionales pueden dejarse vacíos.</span>
            <?php if (isset($errors['orden'])): ?><span class="project-field-error"><?= admin_escapar($errors['orden']) ?></span><?php endif; ?>
        </div>
        <div class="project-field">
            <span class="project-field-label">Visibilidad</span>
            <label class="facebook-publication-checkbox-option"><input type="hidden" name="visible" value="0"><input class="facebook-publication-checkbox" type="checkbox" name="visible" value="1"<?= $values['visible'] === '1' ? ' checked' : '' ?>> Visible</label>
            <?php if (isset($errors['visible'])): ?><span class="project-field-error"><?= admin_escapar($errors['visible']) ?></span><?php endif; ?>
        </div>
    </div>
    <p class="project-form-note">Catálogo informativo. Introduzca únicamente información oficial, en texto plano. No se adjuntan archivos.</p>
    <div class="project-form-actions"><button class="admin-button admin-button-primary" type="submit"><?= !empty($isEditing) ? 'Guardar cambios' : 'Registrar trámite' ?></button><a class="admin-button" href="index.php">Cancelar</a></div>
</form>
