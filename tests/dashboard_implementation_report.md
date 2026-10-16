# Integración del Inicio administrativo — 16 de octubre de 2026

## Archivos de esta implementación

- `admin/index.php`: sustituye el resumen limitado a Proyectos y Programas por los cuatro grupos autorizados. Reutiliza el conteo de Nuevos para el encabezado mediante el mecanismo existente `adminMessageKnownCount`.
- `admin/includes/dashboard.php` (nuevo): catálogo de módulos autorizado por rol y consultas agregadas de lectura; captura fallas por bloque.
- `admin/includes/dashboard_summary.php` (nuevo): presentación de indicadores y enlaces, sin datos personales.
- `admin/assets/css/admin.css`: seis reglas adicionales limitadas al resumen; conserva colores, tipografías y componentes institucionales.
- `tests/dashboard_test.php` (nuevo): pruebas con SQLite en memoria y generación opcional de vistas ficticias.
- `tests/dashboard_layout_test.cjs` (nuevo): verificación de distribución y menú con Playwright y Edge.
- Este informe.

## Indicadores

| Grupo | Bloque | Indicadores |
| --- | --- | --- |
| Contenido institucional | Proyectos, Programas, Noticias | Total, Visibles, Ocultos y cantidades por cada estado almacenado |
| Contenido institucional | Documentos | Total, Visibles, Ocultos |
| Facebook y OMM | Publicaciones de Facebook | Total, Visibles, Ocultos y cantidades por estado almacenado |
| Facebook y OMM | Publicaciones en OMM | Los mismos indicadores, restringidos a la ubicación `omm` |
| Atención ciudadana | Trámites municipales | Total, Visibles, Ocultos |
| Atención ciudadana | Contacto | Total, Nuevos, En seguimiento, Atendidos |
| Usuarios | Administración de Usuarios | Total, Activos, Inactivos; solo Administrador |

Los estados de contenido se obtienen con `GROUP BY estado`: no se supone que un registro visible esté publicado. Los estados no presentes no se inventan. Contacto y Usuarios mantienen sus indicadores definidos incluso cuando su cantidad es cero. Cada falla presenta «No disponible» en su bloque, sin sustituirla por cero ni revelar errores SQL.

OMM es un subconjunto de Facebook, no un módulo ni una tabla independiente. `EXISTS` evita duplicar publicaciones asignadas a varias ubicaciones. Su enlace conduce al módulo existente de publicaciones, que no dispone de un listado independiente para OMM. No deben sumarse ambos totales.

Se realizan ocho consultas agregadas para Editor y nueve para Administrador. No se cargan listas ni campos personales para calcular estadísticas. Se reutilizan la conexión, la comprobación existente de roles y el mecanismo del encabezado para aprovechar el conteo de Nuevos; no se introduce otro conteo de notificaciones cuando el agregado funciona. La campanita y su actualización continúan dedicadas exclusivamente a Nuevos.

## Pruebas y resultados

- `php tests/dashboard_test.php --preview`: 31 comprobaciones aprobadas con datos ficticios en memoria. Cubre estados, visibilidad independiente, OMM sin duplicados, tabla vacía, fallo aislado, permisos, ausencia de consultas a Usuarios para Editor, enlaces a archivos existentes y separación de estadísticas y notificaciones.
- Consultas MariaDB de solo lectura: los nueve bloques del Administrador y los ocho del Editor se ejecutaron correctamente. Se verificaron estados reales: `borrador` en Proyectos, Programas y Noticias; `activa` en Facebook; `atendido` en Contacto; `activo` en Usuarios. Las estadísticas consultadas no contienen información personal.
- `node tests/dashboard_layout_test.cjs`: aprobadas doce combinaciones de rol y ancho (320, 375, 620, 768, 1024 y 1440 px), sin desbordamiento horizontal de página ni tarjetas. Apertura y cierre del menú móvil comprobados. Inspección visual de capturas de escritorio y móvil aprobada, incluyendo el bloque de error.
- Navegación: se comprobaron los destinos de los enlaces del resumen y su visibilidad según rol. No se realizaron acciones de edición en módulos reales ni inicio de sesión real, para evitar actualizar registros de acceso.
- `php tests/message_notifications_test.php`: trece comprobaciones aprobadas.
- `node tests/message_notifications_test.js`: regresión de notificaciones aprobada.
- Sintaxis PHP de los archivos nuevos y modificados: correcta. `git diff --check`: sin errores de espacios.

## Preservación y observaciones

No se editaron los ocho archivos que ya estaban pendientes: `admin/assets/js/message_notifications.js`, `admin/includes/sidebar.php`, `admin/mensajes/README.md`, `admin/mensajes/includes/functions.php`, `admin/mensajes/index.php`, `admin/mensajes/ver.php`, `tests/message_notifications_test.js` y `tests/messages_http_test.py`. Siguen pendientes en Git.

No se ejecutaron migraciones, cambios de esquema, escrituras sobre registros reales, commit ni push. Las escrituras de datos de prueba se limitaron a SQLite en memoria. Las vistas HTML y capturas temporales se retiraron al finalizar.

Para repetir la prueba visual, ejecutar primero `php tests/dashboard_test.php --preview` y luego `node tests/dashboard_layout_test.cjs`. Requiere Playwright del runtime local y Edge instalado (o el canal definido en `DASHBOARD_BROWSER`). Estas pruebas usan plantillas reales con datos ficticios, no una sesión administrativa autenticada de extremo a extremo. Las restricciones de los controladores existentes no se modificaron.
