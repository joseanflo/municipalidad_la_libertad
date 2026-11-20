# Municipalidad de La Libertad

Sitio web oficial de la Municipalidad de La Libertad, Comayagua, Honduras.

## Política autorizada de recepción PDF — 20 de noviembre de 2026

Aplicada al proyecto; pruebas de integración aisladas documentadas en el contrato PDF.
Sustituye el inspector estructural por identificación MIME, cabecera, cierre final
y referencia final acotada, sin descompresión. No garantiza integridad estructural,
ausencia de cifrado, acciones internas ni malware. Conserva roles, CSRF, subida HTTP,
25 MiB, almacenamiento privado, hashes y descarga controlada. Nuevos documentos
quedan ocultos y reemplazar el PDF oculta el documento incluso con visible=1 en POST.
La publicación explícita sigue disponible en Editar sin reemplazar archivo.
Los documentos existentes no se modifican. No incorpora bibliotecas ni qpdf.

## Privacidad y contenido externo — 20 de noviembre de 2026

Páginas públicas de Privacidad y Cookies, aviso junto a Contacto y preferencias
reversibles en el pie. Facebook y Maps no se incrustan hasta permitir cada servicio;
sin JS se ofrecen explicaciones y enlaces. La elección mínima se recuerda en
localStorage durante 30 días. No bloquea cookies necesarias ni controla jsDelivr
o visitas mediante enlaces externos. Retirar permisos no borra cookies ajenas.
Inventario, límites, pruebas y decisiones institucionales todavía pendientes:
[contrato de privacidad y contenido externo](includes/privacy.md).
Estos textos describen implementación; no certifican cumplimiento legal ni
establecen plazos institucionales de conservación.

La usuaria confirmó la aprobación institucional de los textos actuales de
Privacidad y Cookies, simplificados mediante el diff autorizado el 20/11/2026.
La aprobación no define plazos de conservación, responsables ni procedimientos
que no fueron proporcionados; tampoco constituye certificación de cumplimiento.
No se cambiaron controles, cookies ni duraciones.

## Arquitectura y continuidad

Este README es la **única referencia principal de continuidad** del repositorio.
Las reglas permanentes están en [AGENTS.md](AGENTS.md); los documentos de módulos
amplían contratos técnicos sin ser otras fuentes generales de continuidad.

Actualización documental: **22 de octubre de 2026**. Fuentes: historial disponible
de este chat, informe consolidado del 21 de octubre, documento anterior leído en
aquella sesión y solicitud actual de la usuaria. No se dispone de una exportación
completa de conversaciones ni de todos los adjuntos; lo ausente no se reconstruye.

### Evidencia y entorno

- **Observado ahora:** lectura puntual de Git, archivos y diff; no pruebas
  funcionales ni consultas HTTP, de datos, ACL o hosting.
- **Histórico de Codex:** resultados anteriores conservados con sus límites,
  sin repetirlos para esta actualización.
- **Decisión de la usuaria:** requisito del historial o de la solicitud actual,
  diferenciado de su implementación observada.
- **Propuesta pendiente:** no implica implementación ni autorización para ejecutarla.

Ruta local: `C:\xampp\htdocs\municipalidad_la_libertad`, Windows/XAMPP.
PHP, HTML/CSS, Bootstrap 5, JavaScript, Fetch API y PDO con MariaDB/MySQL.
PHP 8.2.12 y MariaDB 10.4.32 son versiones históricas, no comprobadas ahora.

| Ubicación | Responsabilidad |
| --- | --- |
| `index.php`, `pages/` | Inicio y páginas públicas. |
| `includes/` | Composición y servicios públicos de consulta, contacto, archivos y Facebook. |
| `admin/`, `admin/includes/` | Módulos privados, autenticación, repositorios, recuperación y estadísticas. |
| `assets/`, `admin/assets/` | Presentación y comportamiento de las interfaces. |
| `database/schema.sql`, `database/migrations/` | Instalación nueva y cambios por etapa; no ejecutar el esquema entero como actualización. |
| `uploads/` | Imágenes administrables; las cargas no se versionan. |
| `tests/` | Pruebas con distintos contratos y alcances; consultar antes de ejecutar. |
| `tools/` | Herramientas locales preexistentes, fuera del despliegue público. |

PDF, estado antispam/autenticación y logs utilizan almacenamiento privado fuera
de `htdocs`, por defecto bajo `C:\xampp\private\municipalidad_la_libertad`.
No se inspeccionaron sus contenidos en esta actualización.

### Contratos e informes existentes

- [Recepción y persistencia de Contacto](includes/contact_repository.md).
- [Bandeja, transiciones y notificaciones](admin/mensajes/README.md).
- [Usuarios y autenticación](admin/usuarios/README.md).
- [Trámites administrativos y públicos](admin/tramites/README.md).
- [Validación y almacenamiento PDF](admin/includes/document_repository.md).
- [Imágenes administrables, variantes GD y activación](admin/includes/image_repository.md).
- [Informe histórico del Inicio administrativo](tests/dashboard_implementation_report.md).
- [Informe histórico responsive y teclado administrativo](tests/admin_ui_review.md).

Actualización del dashboard del **13 de noviembre de 2026**: Proyectos, Programas,
Noticias manuales, Facebook y OMM presentan únicamente Total, Visibles y Ocultos.
Se retiró el desglose por estado almacenado porque no corresponde a acciones
gestionables actuales; no se modificaron datos, valores predeterminados ni reglas
de publicación. OMM aclara «Publicaciones de Facebook asignadas a OMM» y sigue
siendo un subconjunto, sin un total general que lo sume nuevamente. Documentos y
Trámites conservan sus métricas de visibilidad; Contacto y Usuarios mantienen sus
estados vigentes, con Usuarios exclusivo de Administrador. Se conserva cero válido
frente a «No disponible» ante fallo. El informe histórico enlazado no se reescribe;
sus desgloses anteriores describen aquella implementación. La prueba aislada
`tests/dashboard_test.php` verifica agregados, consultas y presentación por rol;
no equivale a un recorrido autenticado ni a revisión visual responsive.

Los estados de Git descritos en informes de implementación pertenecen a su fecha.
El contrato PDF conserva lenguaje de su etapa inicial sobre un controlador
«futuro»: `admin/documentos/` ya existe y fue reportado como implementado; esa
redacción no constituye un pendiente de crear el módulo.

### Decisiones y estado de módulos

Actualización puntual del **24 de octubre de 2026**, con información proporcionada
por la usuaria: Misión y Visión en Municipalidad; dirección, correo, horario y
ubicación de Contacto. El **26 de octubre de 2026** se incorporó el teléfono
`9971-5633`, con enlace `tel:+50499715633`, proporcionado por la usuaria, sin
verificación independiente ni autorización para utilizarlo como WhatsApp.
Google Maps utiliza el enlace y el iframe suministrados;
dirección y «Cómo llegar» permanecen disponibles aunque el mapa externo no cargue.
No se incorporan envíos por correo ni cambios al formulario de recepción.

Actualización puntual del **26 de octubre de 2026**: fotografía estática en
«Nuestra Municipalidad» y textos de orígenes, economía, tradiciones y geografía
en «Nuestra historia», proporcionados por la usuaria a partir de información
municipal. Se utiliza `assets/img/nuestra-municipalidad.webp`, sin administración
de esa imagen desde el panel. No se añadieron hechos ni se verificaron estas
afirmaciones históricas contra fuentes externas en esta intervención.
El JPEG original quedó íntegro en la carpeta existente
`C:\Users\HP VICTUS\Pictures\Municipalidad La Libertad - Originales de Inicio`,
con tamaño y SHA-256 verificados; no forma parte de los recursos públicos.

«Nuestra identidad» incorpora tres imágenes estáticas proporcionadas por la
usuaria: `identidad-adoquin.webp`, `identidad-cafe.webp` e
`identidad-iglesia.webp`, con carga diferida, presentadas mediante un carrusel
con avance cada 7 segundos y controles anterior, siguiente y Pausar/Reanudar.
Solo avanza con al menos un 60 % del carrusel visible y la pestaña activa;
cursor y pérdida de visibilidad pausan temporalmente. La interacción manual,
el foco o movimiento reducido suspenden el avance hasta Reanudar expresamente.
La transición de opacidad dura 180 ms y se omite con movimiento reducido.
Sin JavaScript quedan visibles las tres.
No es una galería administrable ni incorpora administración desde el panel.
Los nombres y textos alternativos describen lo observado, sin atribuirles una
procedencia oficial no confirmada. Sus originales se conservan en la carpeta
de Imágenes indicada arriba, con tamaño y SHA-256 comprobados.

El sitio ofrece información institucional, autoridades, proyectos, programas,
cultura, noticias, trámites, documentos, transparencia y contacto. La referencia
visual histórica de AM Comayagua orienta, no exige copiar una plantilla. El panel
gestiona módulos dinámicos; no toda sección estática tiene edición administrativa.

- **Institución y autoridades:** en `pages/alcalde.php`, actualización del
  **9 de noviembre de 2026** con nombres y fotografías proporcionados por la
  usuaria, sin verificación independiente. Una sola cuadrícula de perfiles
  circulares en `pages/alcalde.php#corporation-title` presenta, en este orden,
  Samuel Romero Cubas (Alcalde, `samuel-romero.webp`), Lesly Ester Reyes (Vicealcaldesa,
  `ester-reyes.webp`) y los ocho regidores. Se retiraron las composiciones
  separadas de Alcaldía y Vicealcaldía. Cargo y nombre aparecen centrados bajo
  cada retrato, sin enlaces ni efectos de acción. La lista vigente es:
  1. Primer regidor — José Delmis Suazo; `delmis-suazo.webp`.
  2. Segundo regidor — Karla Patricia Cruz; `karla-cruz.webp`.
  3. Tercer regidor — Yansi Elizabeth Colindres; `yansi-colindres.webp`.
  4. Cuarto regidor — Edwin Levy Donaire; `edwin-donayre.webp`.
  5. Quinto regidor — Bayron Hernández; `bayron-hernandez.webp`.
  6. Sexto regidor — Wilberto Romero Cubas; `wilberto-romero.webp`.
  7. Séptimo regidor — Cintia Valeska Machado; `cintia-machado.webp`.
  8. Octavo regidor — Luis Alonso Caballero; `luis-caballero.webp`.

  La usuaria confirmó las correspondencias de las tres fotografías anteriores;
  se conservan sus archivos aunque cambien el nombre completo y el cargo.
  Todas son imágenes estáticas en `assets/img/`, sin administración desde el
  panel. Los JPEG originales, incluidos `Yansi Colindres.jpeg`,
  `Edwin Donaire.jpeg`, `Wilberto Romero.jpeg`, `Cintia Machado.jpeg`,
  `Samuel Romero.jpeg` y `Delmis Suazo.jpeg`, quedaron íntegros
  en la carpeta de Imágenes indicada arriba, comprobados por tamaño y SHA-256.
  Los diez perfiles cuentan con fotografía; los nombres y las correspondencias de
  Samuel Romero y Delmis Suazo fueron proporcionados por la usuaria.
  No se incorporaron biografías, períodos ni contactos. La usuaria
  corrigió expresamente Bayron Hernández y Cintia Valeska Machado, y confirmó
  que `Edwin Donaire.jpeg` corresponde a Edwin Levy Donaire.
  «Autoridades» es un enlace directo, sin submenú; los destinos anteriores
  `#mayor-title`, `#vice-mayor-title` y `#vice-mayor-name` se conservan en los
  perfiles correspondientes. Los desplegables públicos restantes conservan los enlaces de categoría y apertura
  por teclado y por hover real de ratón, también en ventanas estrechas; táctil
  conserva el botón «Opciones», sin chevrones y con `aria-expanded`. El ancho y
  la capacidad de hover se consultan por separado y sus cambios restablecen los
  submenús sin duplicar manejadores. En distribución estrecha, solo una interacción
  de ratón con hover presenta el submenú superpuesto a la derecha de los nombres,
  sin cambiar la altura del listado. Cierra al salir del conjunto opción/submenú;
  no requiere salir del panel. Su posición se ajusta al área visible y permite
  desplazamiento interno si es necesario. Táctil y teclado conservan la presentación
  dentro del flujo y los controles «Opciones»; no se aplica el vuelo por capacidad
  del dispositivo solamente. No se añaden demoras ni se bloquea el scroll.
  Escape cierra sin reabrir al devolver el foco al enlace en escritorio o al botón
  en móvil. La barra indica página activa, hover o menú abierto; el foco de teclado
  utiliza un contorno diferenciado.

  Ajuste puntual del **14 de noviembre de 2026**: en anchos inferiores a 992 px,
  el relleno vertical del menú pertenece a su lista interior, no a la caja que
  anima Bootstrap. Así conserva la separación abierta y puede cerrar hasta cero,
  sin la meseta de 35,2 px observada anteriormente. Medido en Chromium integrado
  a 390 y 768 px, con cierre normal, submenú y aperturas repetidas; escritorio
  a 1280 px sin relleno añadido. JavaScript, duración y movimiento reducido no
  cambian. Las 52 pruebas aisladas de navegación aprobaron; no equivalen a una
  prueba de hover físico ni táctil. La confirmación en el celular real queda pendiente.
  Validación de esta corrección: pruebas aisladas de eventos y mediciones en
  navegador integrado; el recorrido libre de ratón en Chrome habitual y la prueba
  en hardware táctil siguen pendientes, sin presentarlos como aprobados.
- **Departamentos y Unidades:** apartado cancelado definitivamente por decisión
  de la usuaria; ya no constituye contenido pendiente. El bloque provisional,
  sus estilos exclusivos y el acceso del menú se retiraron, sin afectar Contacto
  ni componentes compartidos.
- **Turismo y Cultura:** sección sencilla en Inicio con imagen y texto; no página
  ni galería turística independiente. Las fotografías recientes se detallan abajo.
- **Proyectos:** destacado y siete elementos por página, con orden editorial y
  paginación conservados. Por decisión expresa de la usuaria del 12 de noviembre
  de 2026 se autoriza `pages/proyecto.php?id=...`: sustituye la decisión anterior
  de no tener detalles individuales y ambos desplegables del listado.
  Destacado y tarjetas muestran principal, resumen (o descripción como alternativa)
  y «Ver proyecto», sin consultar fotografías adicionales en el listado.
  El detalle presenta textos completos sin duplicarlos por diferencias de espacios,
  ubicación y fechas disponibles, principal y galería estática de adicionales en
  orden, con rutas seguras y sin repetir la principal. El regreso conserva página
  y sección mediante parámetros locales validados; sin contexto vuelve al listado.
  Proyectos ocultos, inexistentes e identificadores inválidos: 404; fallos de datos:
  503 sin detalles técnicos. No se modifican administración, imágenes ni Programas.
  La optimización compartida de nuevas subidas está preparada en un bloque separado:
  migración aplicada el 12 de noviembre, subida HTTP aislada aprobada (291
  comprobaciones) y verificación reducida bajo Apache aprobada (221). Activada
  con autorización para nuevas subidas en Apache habitual mediante `SetEnv
  MUNICIPAL_IMAGE_VARIANTS 1` local al proyecto; estado activo comprobado por HTTP.
  Ver desactivación, evidencia y límites de hosting en el contrato de imágenes.
  Las imágenes existentes no
  se convierten y conservan su peso. No es requisito para acceder al detalle.
  Validación de esta decisión: pruebas aisladas en
  `tests/projects_public_detail_test.php` y `tests/projects_public_content_test.php`;
  sustituyen las expectativas anteriores de desplegables. Incluyen 404/503,
  contexto de regreso, deduplicación de textos e imágenes y ausencia de consultas
  de galería en el listado. En navegador integrado se comprobaron los dos proyectos
  existentes, acceso desde destacado/tarjeta, regreso, foco y distribución a
  390/768/1280 px, sin escrituras municipales. Sin JavaScript: enlaces y contenido
  son HTML normal; no se deshabilitó JavaScript en esa revisión visual.
- **Programas:** implementado según informes; nueve por página, detalle e imágenes
  administrables en `admin/programas/`.
- **Noticias y Facebook:** implementación reportada con feed combinado de nueve
  elementos; noticias municipales con detalle/galería. Facebook se administra y
  asigna desde el panel, no se sincroniza automáticamente de forma completa.
  Inicio muestra hasta tres publicaciones; OMM, seis por página en
  `pages/programas.php#omm`, independiente de programas. Un registro admite varias
  asignaciones; su visualización depende también de Facebook.
- **Servicios:** Trámites y Documentos implementados según informes, con catálogos
  independientes. Trámites: búsqueda, nueve por página y detalle; Documentos:
  búsqueda, categoría, 24 por página y descarga controlada de PDF visibles.
- **Transparencia:** enlace al Portal Único del IAIP en `pages/transparencia.php`;
  no repositorio local que sustituya ese portal.
- **Contacto:** recepción en MariaDB; permisos, flujo definitivo y retorno al
  listado en el contrato de Mensajes enlazado arriba. No existen respuestas por
  correo implementadas. La solución antigua Gmail/SMTP/PHPMailer fue retirada
  según los informes y el contrato de recepción.
- **Usuarios:** módulo implementado según informes, exclusivo de Administrador
  para altas, edición, contraseña y estado; sin eliminación definitiva. Conservar
  protección del último Administrador, revocación y caducidad de sesiones.
- **Inicio administrativo:** agregados por rol; Usuarios solo para Administrador;
  fallos como «No disponible». Campanita exclusiva de Nuevos. OMM es un subconjunto
  de Facebook: no sumar sus totales como contenidos distintos.
- **WhatsApp:** botón flotante deseado, pendiente de número institucional confirmado
  y de implementación; no usar números personales o ajenos.

### Git y cambios locales al actualizar este documento

**Observado ahora:** rama `main`, HEAD
`2cbcc11060ffb6d704cdc4a5cb948f8c389581e4`, mensaje
`Ajusta navegación y cierre definitivo de mensajes de Contacto`.
La referencia **local** `origin/main` coincide. No se consultó el servidor remoto
ni se hizo fetch, staging, commit o push.

Remoto `origin` observado: <https://github.com/joseanflo/municipalidad_la_libertad.git>.
La usuaria identifica `2cbcc11` como último respaldo confirmado en el historial.
El informe anterior citaba `7791108`: queda superado como último estado local,
sin convertir `origin/main` local en prueba de sincronización actual con GitHub.

Cambios **preexistentes sin commit**, observados en el diff:

| Archivos | Alcance |
| --- | --- |
| `index.php`, `assets/css/styles.css` | Fotografías estáticas de café y Cultura; composición, títulos y texto. |
| `assets/js/main.js`, `assets/css/styles.css` | Animaciones repetibles, referencias de posición observadas y tratamiento de foco, fallos y movimiento reducido. |
| `admin/assets/css/admin.css` | Contenedores circulares del logo en navegación y login. |
| `admin/login.php` | Texto de acceso que pide correo electrónico y contraseña. |

Sin seguimiento preexistentes: `assets/img/territorio-e-identidad.webp`,
`assets/img/cultura-local.webp`, `tests/public_reveal_test.js`,
`tools/local/Prepare-M1HttpPhase1.ps1` y `tools/local/Test-M1MockAcl.ps1`.
No están incluidos en HEAD ni se afirma que estén respaldados remotamente o
probados en esta sesión. Esta intervención añade únicamente documentación,
que tampoco constituye por sí misma un respaldo remoto.

### Imágenes y animaciones recientes

**Observado ahora:** Inicio referencia WebP estáticos en `assets/img/`:
`territorio-e-identidad.webp` (199010 bytes, dimensiones declaradas 1600 × 1067)
y `cultura-local.webp` (347546 bytes, dimensiones declaradas 1600 × 1200).
Se leyeron referencias y tamaños; no se volvieron a validar visualmente calidad,
dimensiones internas, procedencia o derechos de uso.

**Reportado por la usuaria según informe previo:** fotografías optimizadas en
WebP, originales conservados fuera del proyecto. No se recuperó su ruta ni se
verificó esa conservación. No hay un procedimiento operativo de respaldo o
migración de imágenes definido por esta documentación.

Clasificación orientativa, no inventario exhaustivo: esas fotografías son fijas;
las cargas de proyectos, programas y noticias son administrables; embeds y recursos
de terceros son externos. El inventario previo a cambios se exige en AGENTS.

**Decisión vigente de animación:** repetir al salir y regresar, sin ocultar
tardíamente contenido ya visible ni producir parpadeos, conservando visibilidad
sin JavaScript y movimiento reducido. El diff contiene una implementación orientada
a ello y existe `tests/public_reveal_test.js`; no se ejecutó ni se certificó su
comportamiento en esta revisión documental.

### Validaciones históricas y límites

- **H1:** corregido en `3e8390810ec6c2f42703ad49b1ab439aa50923dd` en listados
  de Proyectos, Programas, Noticias y Facebook y creación de Facebook. Reportadas
  1670 comprobaciones de `tests/admin_legacy_rollback_test.php` y regresiones.
  Recuperación compartida en `admin/includes/edit_changes.php`.
- **Público:** reportadas correcciones de paginación, 503 ante fallo total,
  independencia de catálogos, navegación sin JavaScript/Bootstrap, contraste,
  gutters móviles y apartado activo de detalles. Referencias:
  `tests/public_modules_functional_test.cjs`, `tests/public_accessibility_test.cjs`,
  `tests/public_responsive_test.cjs`, `tests/public_final_adjustments_test.cjs`.
- **Administrador:** reportadas 28 rutas y 174 vistas a 390/768/1280 px, roles,
  foco y diálogos; ver informe enlazado. Inicio: 31 comprobaciones y agregados
  de lectura en MariaDB.
- **Contacto, commit 2cbcc11:** se leyó el código de transiciones y retorno;
  existen `tests/messages_admin_test.php`, `tests/messages_detail_test.php` y
  `tests/messages_http_test.py`. No se ejecutaron ahora.
- **M1/M2:** resultados y límites históricos específicos en las secciones inferiores.

Las vistas históricas usaron principalmente Edge/Windows y tamaños simulados;
no acreditan todos los dispositivos, lectores de pantalla o certificación WCAG.
SQLite aislado no verifica bloqueos InnoDB. Algunas suites MariaDB/HTTP utilizan
bases temporales propias: consultar su contrato. No ejecutar por defecto
`tests/tramites_mariadb_integration.php --run-hidden-fixtures`, que escribe fixtures
en la base configurada. Ninguna cifra histórica certifica cambios posteriores.

### Pendientes por dependencia

1. **Contenido y revisión editorial:** recibir/confirmar textos institucionales,
   autoridades completas, dependencias, contactos, fotografías y derechos, trámites,
   proyectos, programas, documentos y noticias autorizados. Revisar pruebas antes
   de producción. Ejemplos históricos: «Documento de prueba actualizado 2»,
   «PRUEBAS», «Noticia 2» y «Prueba 2»; no se consultó su visibilidad actual.
2. **Trabajo local reciente:** revisar/validar dentro de un bloque autorizado los
   cambios de Inicio, animaciones y logo; decidir versionado por separado.
3. **Decisiones institucionales:** número de WhatsApp, privacidad y conservación
   documental; no hay plazo formal proporcionado ni borrado automático.
4. **Propuesta no implementada:** responder por correo desde el panel y asignar
   Atendido automáticamente solo tras envío confirmado. Requiere definición y
   autorización, además de revisar el problema previo de correo cuyo error exacto
   no se recuperó. No sustituye el flujo manual implementado ni autoriza a
   reintroducir Gmail/SMTP/PHPMailer por suposición.
5. **Hosting disponible:** identidad, almacenamiento privado, handler PHP,
   errores/logs y rotación, HTTPS/cookies/proxy, límites de subida/descarga,
   protección HTTP y dependencias externas. Ver detalles en las secciones inferiores.
6. **Publicación:** verificar esquema y migraciones por entorno con respaldo
   restaurable, transferir archivos necesarios fuera de Git y comprobar flujos
   reales. Las migraciones locales reportadas de idempotencia, revisión de mensajes
   y `auth_version` no migraron el hosting. No reaplicar a ciegas. Cierre integrado
   después de esos trabajos, con autorización de despliegue.

La estrategia operativa de respaldo y restauración para producción de base,
subidas, PDF y permisos sigue por concretar; los respaldos puntuales históricos
no equivalen a un procedimiento completo implementado.

### Punto de continuidad

La prioridad actual es consolidar documentación, sin cambiar implementación.
La pausa y respaldo de `7791108` ya no describen el último commit local: la nueva
solicitud confirma continuidad posterior con `2cbcc11` y los cambios enumerados.
La próxima tarea funcional debe delimitarse con la usuaria, sin ejecutar por
defecto propuestas de correo, scripts M1 ni auditorías.

## Protección HTTP de archivos internos

El `.htaccess` de la raíz requiere Apache 2.4, `mod_rewrite`, `mod_authz_core`
y autorización para las directivas `FileInfo`, `AuthConfig` y `Options` mediante
`AllowOverride` (o su equivalente con `AllowOverrideList`). No requiere reiniciar
Apache cuando se permiten estas reglas locales.

Deniega componentes de ruta ocultos, las carpetas internas indicadas en la regla,
manifiestos de desarrollo, documentación y extensiones de configuración,
respaldos y scripts locales. También desactiva los listados de directorios.
Las restricciones son HTTP: no impiden que PHP incluya sus bibliotecas ni
modifican archivos, permisos NTFS o reglas existentes de `uploads`.

Antes de publicar, comprobar desde HTTP que `.git/HEAD`, `database/schema.sql`,
`tests/contact_http_test.py` y `config/database.php` devuelvan 403 o 404, y que
las páginas y recursos públicos continúen disponibles. No desplegar herramientas
locales, respaldos ni el repositorio `.git`, aunque existan estas denegaciones.

Nginx, IIS y alojamientos que ignoren `.htaccess` necesitan reglas equivalentes
en su servidor; no asumir que este archivo los protege. Las rutas ocultas se
bloquean también bajo `.well-known`: si el hosting necesita un desafío ACME,
deberá aprobarse una excepción limitada a ese recurso. Las extensiones de
archivos comprimidos están denegadas; cualquier futura descarga pública de ese
tipo requiere revisar expresamente la política.

## Errores PHP por proyecto (M2)

En XAMPP con `php_module`, el `.htaccess` aplica exclusivamente a este proyecto:
`display_errors=Off`, `display_startup_errors=Off`, `log_errors=On`,
`error_reporting=E_ALL` (32767 en PHP 8.2) y `zend.exception_ignore_args=On`.
No cambia el php.ini global, PHP CLI ni otros proyectos. El registro local es
`C:/xampp/private/municipalidad_la_libertad/php-errors/php-error.log`, fuera de
htdocs. Su directorio tiene DACL protegida: SYSTEM y Administradores con control
total y la cuenta de Apache con Modify, heredable por archivos nuevos. No se debe
publicar esa carpeta mediante Alias ni copiar logs o respaldos al repositorio.

`python tests/php_error_policy_test.py --local` verifica el handler real, errores
de advertencia/excepción/sintaxis ocultos y registrados, denegaciones HTTP y rutas
de regresión. Utiliza dos PHP sintéticos temporales, autorización aleatoria y
loopback; elimina ambos al terminar. No envía formularios ni usa la base de datos.

En el hosting hay que sustituir la ruta local del log, preparar sus permisos y
aplicar las opciones equivalentes antes de servir peticiones. Con PHP-FPM/CGI,
Nginx o IIS el bloque `IfModule php_module` no aplica: usar la configuración del
pool/servidor o el mecanismo por sitio permitido por el proveedor y verificarlo
mediante HTTP. Los errores de arranque del motor también requieren configuración
del servidor. Definir la rotación/retención operativa del log sin hacerlo público.

## Estado local de M1 y qpdf

Las DACL de Contacto y Documentos se corrigieron manualmente desde una sesión
Windows elevada, conservando únicamente Administradores, SYSTEM y la cuenta
autorizada de Apache. La verificación funcional posterior quedó aprobada: acceso
autorizado, herencia en archivos sintéticos, pruebas aisladas de Contacto y de
almacenamiento/descarga de Documentos, limpieza e integridad de los originales.
No se ejecutó una prueba con otra identidad Windows ni una nueva subida HTTP;
esas comprobaciones no se declaran aprobadas. `auth` y `attempts.json` ya estaban
restringidos y no se modificaron. No se versionan DACL, logs ni respaldos privados.
En otra instalación deben verificarse de nuevo la identidad y los permisos; la
escritura PHP mediante streams no corrige por sí misma las ACL del directorio
ni las de PDF existentes.

qpdf 12.4.2 está instalado como herramienta local de evaluación; el módulo no lo
invoca ni lo necesita para funcionar. La política vigente utiliza recepción básica en PHP, sin parser estructural, según
`admin/includes/document_repository.md`. Los documentos nuevos y los reemplazos
quedan ocultos hasta publicación explícita. No se detectan cifrado ni malware;
la recepción tampoco certifica integridad estructural. qpdf no está integrado.
