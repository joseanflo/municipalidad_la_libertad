-- Esquema inicial para la base de datos municipalidad_la_libertad.
-- Este archivo solo define la estructura y los roles base; no crea la base de datos.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(50) NOT NULL,
    descripcion VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_roles_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Roles administrativos del sistema';

CREATE TABLE IF NOT EXISTS usuarios (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rol_id BIGINT UNSIGNED NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    correo VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'activo',
    auth_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    ultimo_acceso DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_usuarios_correo (correo),
    KEY idx_usuarios_rol_estado (rol_id, estado),
    CONSTRAINT fk_usuarios_rol
        FOREIGN KEY (rol_id) REFERENCES roles (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Usuarios administrativos; password_hash almacena hashes de password_hash()';

CREATE TABLE IF NOT EXISTS proyectos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    autor_id BIGINT UNSIGNED NULL,
    titulo VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    resumen VARCHAR(500) NULL,
    descripcion LONGTEXT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'borrador',
    ubicacion VARCHAR(255) NULL,
    fecha_inicio DATE NULL,
    fecha_finalizacion DATE NULL,
    publicado_at DATETIME NULL,
    visible TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_proyectos_slug (slug),
    KEY idx_proyectos_listado (visible, estado, orden),
    KEY idx_proyectos_autor (autor_id),
    CONSTRAINT fk_proyectos_autor
        FOREIGN KEY (autor_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Proyectos municipales administrables';

CREATE TABLE IF NOT EXISTS programas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    autor_id BIGINT UNSIGNED NULL,
    titulo VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    resumen VARCHAR(500) NULL,
    descripcion LONGTEXT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'borrador',
    visible TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_programas_slug (slug),
    KEY idx_programas_listado (visible, estado, orden),
    KEY idx_programas_autor (autor_id),
    CONSTRAINT fk_programas_autor
        FOREIGN KEY (autor_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Programas municipales, incluida la OMM';

CREATE TABLE IF NOT EXISTS noticias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    autor_id BIGINT UNSIGNED NULL,
    titulo VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    resumen VARCHAR(500) NULL,
    contenido LONGTEXT NOT NULL,
    fecha_publicacion DATETIME NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'borrador',
    visible TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_noticias_slug (slug),
    KEY idx_noticias_publicacion (visible, estado, fecha_publicacion),
    KEY idx_noticias_autor (autor_id),
    CONSTRAINT fk_noticias_autor
        FOREIGN KEY (autor_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Noticias municipales';

CREATE TABLE IF NOT EXISTS archivos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id BIGINT UNSIGNED NULL,
    nombre_original VARCHAR(255) NOT NULL,
    nombre_almacenado VARCHAR(255) NOT NULL,
    ruta VARCHAR(500) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    tamano_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    hash_archivo CHAR(64) NULL,
    texto_alternativo VARCHAR(255) NULL,
    categoria VARCHAR(50) NOT NULL DEFAULT 'general',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_archivos_nombre_almacenado (nombre_almacenado),
    UNIQUE KEY uk_archivos_hash (hash_archivo),
    KEY idx_archivos_categoria (categoria),
    KEY idx_archivos_usuario (usuario_id),
    CONSTRAINT fk_archivos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Repositorio de archivos reutilizables; hash_archivo ayuda a evitar duplicados físicos';

-- Tablas puente: un mismo archivo puede reutilizarse en varios contenidos.
CREATE TABLE IF NOT EXISTS archivos_proyectos (
    archivo_id BIGINT UNSIGNED NOT NULL,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (archivo_id, proyecto_id),
    KEY idx_archivos_proyectos_proyecto (proyecto_id, orden),
    CONSTRAINT fk_archivos_proyectos_archivo
        FOREIGN KEY (archivo_id) REFERENCES archivos (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_archivos_proyectos_proyecto
        FOREIGN KEY (proyecto_id) REFERENCES proyectos (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivos_programas (
    archivo_id BIGINT UNSIGNED NOT NULL,
    programa_id BIGINT UNSIGNED NOT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (archivo_id, programa_id),
    KEY idx_archivos_programas_programa (programa_id, orden),
    CONSTRAINT fk_archivos_programas_archivo
        FOREIGN KEY (archivo_id) REFERENCES archivos (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_archivos_programas_programa
        FOREIGN KEY (programa_id) REFERENCES programas (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivos_noticias (
    archivo_id BIGINT UNSIGNED NOT NULL,
    noticia_id BIGINT UNSIGNED NOT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (archivo_id, noticia_id),
    KEY idx_archivos_noticias_noticia (noticia_id, orden),
    CONSTRAINT fk_archivos_noticias_archivo
        FOREIGN KEY (archivo_id) REFERENCES archivos (id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_archivos_noticias_noticia
        FOREIGN KEY (noticia_id) REFERENCES noticias (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tramites (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creador_id BIGINT UNSIGNED NULL,
    titulo VARCHAR(200) NOT NULL,
    resumen VARCHAR(500) NULL,
    descripcion TEXT NOT NULL,
    requisitos TEXT NULL,
    procedimiento TEXT NULL,
    oficina_responsable VARCHAR(255) NULL,
    horario_atencion VARCHAR(255) NULL,
    costo VARCHAR(255) NULL,
    plazo VARCHAR(255) NULL,
    visible TINYINT(1) NOT NULL DEFAULT 0,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tramites_listado (visible, orden, id),
    KEY idx_tramites_creador (creador_id),
    CONSTRAINT fk_tramites_creador
        FOREIGN KEY (creador_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Catalogo informativo de tramites municipales';

CREATE TABLE IF NOT EXISTS documentos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    archivo_id BIGINT UNSIGNED NOT NULL,
    creador_id BIGINT UNSIGNED NULL,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT NULL,
    categoria VARCHAR(100) NOT NULL,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_documentos_listado (visible, categoria, orden),
    KEY idx_documentos_archivo (archivo_id),
    KEY idx_documentos_creador (creador_id),
    CONSTRAINT fk_documentos_archivo
        FOREIGN KEY (archivo_id) REFERENCES archivos (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_documentos_creador
        FOREIGN KEY (creador_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Documentos y requisitos descargables';

CREATE TABLE IF NOT EXISTS publicaciones_facebook (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id BIGINT UNSIGNED NULL,
    url_publicacion VARCHAR(500) NOT NULL,
    titulo_descripcion VARCHAR(500) NULL,
    fecha_publicacion DATETIME NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'activa',
    visible TINYINT(1) NOT NULL DEFAULT 1,
    orden INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_publicaciones_facebook_url (url_publicacion),
    KEY idx_publicaciones_facebook_listado (visible, estado, orden),
    KEY idx_publicaciones_facebook_usuario (usuario_id),
    CONSTRAINT fk_publicaciones_facebook_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Referencias a publicaciones oficiales; no almacena credenciales ni tokens';

CREATE TABLE IF NOT EXISTS publicaciones_facebook_secciones (
    publicacion_facebook_id BIGINT UNSIGNED NOT NULL,
    seccion VARCHAR(50) NOT NULL,
    PRIMARY KEY (publicacion_facebook_id, seccion),
    KEY idx_facebook_secciones_seccion (seccion),
    CONSTRAINT fk_facebook_secciones_publicacion
        FOREIGN KEY (publicacion_facebook_id) REFERENCES publicaciones_facebook (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Ubicaciones del sitio donde se muestra una publicación de Facebook';

CREATE TABLE IF NOT EXISTS mensajes_contacto (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    envio_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    atendido_por BIGINT UNSIGNED NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    correo VARCHAR(190) NOT NULL,
    asunto VARCHAR(255) NOT NULL,
    mensaje TEXT NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'nuevo',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
    fecha_recepcion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendido_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mensajes_contacto_estado (estado, fecha_recepcion),
    UNIQUE KEY uq_mensajes_contacto_envio (envio_hash),
    KEY idx_mensajes_contacto_atendido_por (atendido_por),
    CONSTRAINT fk_mensajes_contacto_atendido_por
        FOREIGN KEY (atendido_por) REFERENCES usuarios (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Mensajes recibidos desde el formulario público de contacto';

-- Roles base; no se crean usuarios ni contraseñas.
INSERT INTO roles (nombre, descripcion)
VALUES
    ('Administrador', 'Acceso administrativo completo'),
    ('Editor', 'Gestion de contenidos publicados')
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    updated_at = CURRENT_TIMESTAMP;
