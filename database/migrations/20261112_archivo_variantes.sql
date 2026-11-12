-- PREPARADA, NO APLICADA. MariaDB/MySQL: require verified backup and explicit approval.
-- DDL implies commit. Do not run schema.sql on the existing installation.
CREATE TABLE archivo_variantes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    archivo_id BIGINT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    perfil SMALLINT UNSIGNED NOT NULL,
    ruta VARCHAR(500) NOT NULL,
    nombre_almacenado VARCHAR(255) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    ancho INT UNSIGNED NOT NULL,
    alto INT UNSIGNED NOT NULL,
    tamano_bytes BIGINT UNSIGNED NOT NULL,
    hash_archivo CHAR(64) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_variante_perfil (archivo_id, version, perfil),
    UNIQUE KEY uk_variante_nombre (nombre_almacenado),
    CONSTRAINT fk_variante_original FOREIGN KEY (archivo_id) REFERENCES archivos(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
