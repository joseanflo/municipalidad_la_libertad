-- MariaDB 10.4.32. Verificar base, SHOW CREATE TABLE y respaldo privado restaurable.
-- No reaplicar si auth_version ya existe: comparar antes su definición.
-- DDL implica commit; no envolver este ALTER en una transacción de aplicación.
-- Conserva cuentas y credenciales. Inicializa la versión de cuentas existentes en cero.
ALTER TABLE usuarios
    ADD COLUMN auth_version BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER estado;
