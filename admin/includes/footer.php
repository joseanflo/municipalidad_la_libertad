            </main>
            <footer class="admin-footer">
                <span>Alcaldía Municipal de La Libertad</span>
                <span>Comayagua, Honduras</span>
            </footer>
        </div>
    </div>
    <dialog class="admin-unsaved-dialog" id="admin-logout-dialog" aria-labelledby="admin-logout-title" aria-describedby="admin-logout-message">
        <h2 id="admin-logout-title">Cerrar sesión</h2>
        <p id="admin-logout-message">¿Deseas cerrar tu sesión?</p>
        <div class="project-form-actions">
            <button class="admin-button" type="button" data-logout-cancel autofocus>Cancelar</button>
            <button class="admin-button admin-button-primary" type="button" data-logout-submit>Cerrar sesión</button>
        </div>
    </dialog>
    <script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/admin.js" defer></script>
    <script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/unsaved_changes.js" defer></script>
    <script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/logout_confirmation.js" defer></script>
    <?php if(!empty($adminMessageNotificationsEnabled)): ?><script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/message_notifications.js" defer></script><?php endif; ?>
</body>
</html>
