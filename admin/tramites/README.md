# Trámites municipales — administración y catálogo público

El módulo administra un catálogo informativo en la tabla `tramites` y lo publica en la sección existente de `pages/servicios.php#tramites`, con una única plantilla de detalle en `pages/tramite.php`. No incorpora cargas, PDFs, pagos, solicitudes ciudadanas ni relaciones con Documentos.

## Permisos

Administrador y Editor: listar, crear, editar, cambiar visibilidad y orden. Solo Administrador: eliminación definitiva mediante POST con CSRF. El controlador y el servicio verifican el permiso de eliminación. Los servicios de escritura también rechazan roles ajenos.

## Datos y seguridad

Título y descripción obligatorios. Resumen y demás campos informativos opcionales: vacíos se normalizan a NULL, sin valores inventados ni inferir gratuidad o plazos. Nuevos trámites ocultos por defecto; el operador puede decidir hacerlos visibles. Texto plano UTF-8 escapado en todas las presentaciones. Límites: título 200, resumen 500, descripción/requisitos/procedimiento 10000 y los demás campos 255 caracteres. Orden entero entre 0 y 2147483647. Visibilidad 0/1. El creador se obtiene de la sesión autenticada y no del formulario.

Se reutilizan PDO, autenticación, CSRF, estilos y guardia de cambios sin guardar del panel. Solo nombres de columnas de lista cerrada forman parte del SQL; los valores se parametrizan. Listado de 20 elementos, orden estable por orden ascendente e ID descendente.

La edición bloquea la fila con FOR UPDATE dentro de su transacción y compara campos normalizados antes de actualizar; guardar sin cambios no ejecuta UPDATE ni modifica updated_at. Cada operación controla begin/commit y utiliza el helper existente de rollback seguro. Una recuperación incierta no provoca reintentos, escrituras de compensación ni exposición de errores internos.

## Base de datos

La definición se incorpora a database/schema.sql siguiendo las convenciones existentes. En la instalación local se ejecutó únicamente CREATE TABLE tramites, previa comprobación de ausencia y compatibilidad de la clave foránea. No ejecutar todo el esquema como una actualización automática ni insertar datos de ejemplo. La tabla queda vacía hasta que el personal registre información oficial.

## Catálogo público

`includes/tramites_public.php` consulta exclusivamente registros visibles mediante PDO y consultas preparadas. El catálogo conserva las tarjetas institucionales y muestra título y resumen; cuando el resumen está vacío genera un extracto de la descripción sin HTML. Orden: `orden ASC, id DESC`, con nueve trámites por página.

El buscador GET utiliza `tramite_q` para título y resumen, con caracteres especiales de LIKE tratados literalmente, y `tramite_pagina` para paginación. Los enlaces conservan la búsqueda y la sección `#tramites`; los parámetros `q`, `categoria` y `pagina` de Documentos se mantienen independientes. Se muestran estados vacíos, sin resultados y de error controlado.

El detalle recibe un ID validado y muestra descripción, requisitos, procedimiento y campos opcionales únicamente cuando tienen contenido. Los textos se escapan y se conservan los saltos de línea sin admitir HTML arbitrario. Un trámite oculto, inexistente o con ID inválido devuelve 404; los fallos de consulta devuelven 503 sin detalles internos. Incluye regreso a Servicios. Los estilos adicionales están acotados a Trámites y el diseño es adaptable.

## Pruebas

- php tests/tramites_admin_test.php
- php tests/tramites_controllers_test.php
- php tests/tramites_public_test.php
- php tests/tramites_public_pages_test.php

Usan SQLite exclusivamente en memoria y actores sintéticos. El adaptador de pruebas retira FOR UPDATE por incompatibilidad de SQLite; no verifica bloqueos/concurrencia reales de InnoDB. Los controladores reales se ejecutan con bootstrap de autenticación aislado y CSRF/escape reales, sin MariaDB ni sesiones reales.

La prueba integral adicional se realizó con MariaDB y los controladores reales en una base temporal separada y un servidor exclusivo de 127.0.0.1: creación oculta, publicación, búsqueda, detalle, paginación, ocultación y eliminación. Se eliminaron los registros y la base temporal. Se revisó el catálogo y el detalle a 390, 768 y 1280 px; posteriormente se corrigió el gutter móvil del bloque introductorio de Servicios.

`tests/tramites_mariadb_integration.php` es una prueba distinta y optativa: requiere CLI y el argumento `--run-hidden-fixtures`. Crea registros temporales ocultos en la base configurada, verifica servicios reales y limpia únicamente los registros que identifica como propios. No ejecutarla automáticamente ni contra datos reales sin autorización y una estrategia de limpieza comprobada; no sustituye una prueba pública aislada ni verifica concurrencia de InnoDB.

Para revisión manual, ingresar con una cuenta autorizada a admin/tramites/index.php y comprobar los trámites publicados en Servicios. No crear registros de prueba en la base real sin autorización adicional.
