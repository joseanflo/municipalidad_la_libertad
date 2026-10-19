# Cierre responsive y teclado del administrador — 19 de octubre de 2026

Resultado: APROBADO para el alcance de distribución y navegación por teclado probado en Edge (Windows). No constituye certificación integral WCAG ni prueba con lector de pantalla.

## Pantallas y componentes

Se inventariaron 28 rutas con interfaz:

- Inicio y login.
- Proyectos, Programas y Noticias: listado, creación y edición, incluida la gestión de imágenes dentro de edición.
- Publicaciones de Facebook: listado, creación y edición, con selección de ubicaciones incluida OMM. No hay interfaz independiente de OMM.
- Documentos y Trámites: listado, creación y edición; confirmaciones existentes de eliminación.
- Mensajes: listado con búsqueda, estados, fechas y paginación, detalle y confirmación de eliminación.
- Usuarios: listado, creación, edición, contraseña propia/de terceros y confirmación de activación/desactivación.

Los archivos `_formulario.php` son componentes de estas rutas. `imagenes.php`, logout, notificaciones y los controladores POST de eliminación sin vista no son pantallas adicionales. Se comprobaron sus controles de entrada, sin ejecutar operaciones reales.

## Método y aislamiento

`admin_ui_fixture.php` es exclusivo de CLI. Copia los PHP administrativos y sus dependencias a una carpeta temporal propia, verifica SHA-256 y reemplaza únicamente en la copia el proveedor de conexión por SQLite en memoria. Obtiene las columnas de schema.sql, sin ejecutar ese esquema en MariaDB. La adaptación SQL retira FOR UPDATE y registra funciones de presentación para SQLite; no se utiliza como prueba de concurrencia o integridad MariaDB.

Las cuentas y sesiones son sintéticas; se reutilizan las funciones reales de autenticación y autorización sobre las filas en memoria. Las sesiones y las imágenes PNG sintéticas se eliminan al terminar cada renderizado, verificando la limpieza. Los documentos tienen solo metadatos ficticios: no se crean, abren ni descargan PDF ni se accede a almacenamiento privado. No se carga config/database.php municipal ni sus credenciales.

`admin_ui_test.cjs` presenta el HTML en Edge e intercepta todas las peticiones. Sirve exclusivamente los assets locales necesarios; ninguna petición llega al backend. Toda solicitud no GET se intercepta y responde con un marcador sintético. El escenario de errores de validación se procesa exclusivamente en CLI y SQLite con datos inválidos. No se ejecutaron acciones sobre cuentas, mensajes o registros municipales.

## Resultados

- 174 vistas renderizadas a 390, 768 y 1280 px: sin desbordamiento horizontal de página ni controles de formulario fuera de límites. Las tablas anchas mantienen el desplazamiento interno existente; no se oculta contenido para simular el resultado.
- Se incluyen cuatro estados vacíos/búsqueda sin resultados, contraseña propia, activación de cuenta inactiva, errores de validación y confirmación por teclado.
- Seis rutas exclusivas de Administrador devuelven 403 a Editor: las cinco de Usuarios y eliminación de Mensajes.
- Tab y Shift+Tab, ciclo de tabulación de escritorio, indicadores de foco, etiquetas de campos, acceso a controles, apertura del menú con Enter/Espacio, salida con Tab y cierre con Escape: aprobados. En móvil/tableta se utiliza una secuencia representativa de tabulación en cada vista y se comprueba el menú compartido.
- 114 comprobaciones de confirmaciones y diálogos: confirmaciones nativas canceladas, modal de documentos, aviso de cambios sin guardar y retorno de foco. El modal nativo de confirmación lo gestiona el navegador; su cancelación se automatiza mediante la API del navegador. Escape y el ciclo de foco se ejercitan directamente en los diálogos HTML.
- Tres confirmaciones con Espacio generan exactamente una solicitud interceptada por tamaño; no llegan al controlador de eliminación.
- Inspección visual de capturas representativas: Inicio escritorio, edición de Proyecto móvil y creación de Usuario tableta; sin problemas adicionales.
- `node tests/document_delete_test.js`, `node tests/unsaved_changes_test.js` y `node tests/message_notifications_test.js`: aprobadas.
- PHP lint del renderizador, sintaxis JavaScript de los archivos involucrados y `git diff --check`: aprobados. Git solo advierte sobre normalización futura LF/CRLF en archivos pendientes anteriores, sin errores de espacios.

## Corrección realizada

Se reprodujo un problema en `admin/assets/js/admin.js`: al abrir el menú móvil, el foco permanecía en el botón situado después del menú en el DOM y el siguiente Tab saltaba los enlaces laterales. Ahora se enfoca el primer enlace al abrir, se devuelve el foco al botón al cerrar mediante la cubierta o Escape y se cierra el menú cuando el foco sale hacia el contenido. El menú sigue siendo no modal y no atrapa el foco. No se modificaron CSS, formularios, permisos ni operaciones administrativas.

## Repetición y límites

Desde la raíz: `node tests/admin_ui_test.cjs`. Requiere PHP con PDO SQLite, Edge y el Playwright del runtime local indicado en el archivo. `ADMIN_UI_REPORT` permite guardar evidencia JSON y capturas fuera del repositorio; `ADMIN_UI_RESUME=1` continúa un informe sin fallos para no repetir casos ya completados. La reanudación solo debe utilizarse durante la misma revisión, sin cambios de producción entre bloques. `ADMIN_UI_FILTER` limita rutas durante el diagnóstico.

No se repitió la auditoría funcional, las escrituras de integración ni las pruebas de recuperación H1. No se probó con teléfonos físicos, otros motores de navegador o lectores de pantalla. No se modificaron la página pública, la base municipal, ACL, configuración del servidor ni M1/M2. La revisión responsive y de teclado puede cerrarse para el entorno probado; esos límites no equivalen a defectos confirmados.
