-- MariaDB 10.4.32. Ejecutar solo tras comprobar SHOW CREATE TABLE mensajes_contacto
-- y disponer de copia de seguridad. No ejecutar database/schema.sql como migración.
-- Si la columna o índice ya existen, revisar su definición antes de continuar.
-- Un único ALTER; no borra ni actualiza mensajes. Los existentes conservan NULL.
-- DDL realiza commit implícito: no envolver en una transacción de aplicación.
ALTER TABLE mensajes_contacto
    ADD COLUMN envio_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER id,
    ADD UNIQUE KEY uq_mensajes_contacto_envio (envio_hash);
