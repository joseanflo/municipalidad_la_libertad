-- MariaDB 10.4.32. Comprobar esquema y respaldo restaurable antes de aplicar.
-- No reaplicar si ya existe revision. No modifica contenido, estados ni atención.
-- El ALTER implica commit y puede bloquear brevemente la tabla.
ALTER TABLE mensajes_contacto
    ADD COLUMN revision BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER estado;
