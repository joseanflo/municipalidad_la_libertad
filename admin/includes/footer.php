            </main>
            <footer class="admin-footer">
                <span>Alcaldía Municipal de La Libertad</span>
                <span>Comayagua, Honduras</span>
            </footer>
        </div>
    </div>
    <script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/admin.js" defer></script>
    <script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/unsaved_changes.js" defer></script>
    <?php if(!empty($adminMessageNotificationsEnabled)): ?><script src="<?= admin_escapar((string) ($adminBasePath ?? '')) ?>assets/js/message_notifications.js" defer></script><?php endif; ?>
</body>
</html>
