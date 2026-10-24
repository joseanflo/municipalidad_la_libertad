# Seguridad de Administración de Usuarios

Existe un listado privado de solo lectura en `admin/usuarios/index.php`, exclusivo de Administrador. Existe creación segura en `admin/usuarios/crear.php`, exclusiva de Administrador. La edición de nombre, correo y rol está disponible en `admin/usuarios/editar.php`, también exclusiva de Administrador. El cambio de contraseña está disponible en `admin/usuarios/contrasena.php`, exclusivamente para Administrador. La activación y desactivación requieren confirmación en `admin/usuarios/estado.php`. No hay pantallas ni endpoints para eliminar usuarios. El menú muestra Usuarios únicamente a Administrador. Se reutiliza la autenticación existente, con los componentes de seguridad descritos aquí. No se crean cuentas municipales ni se cambian contraseñas, roles o estados reales.

## Validadores y guardia transaccional

`includes/validation.php` permite exclusivamente Administrador/Editor y activo/inactivo. Nombre UTF-8 de 2 a 150 caracteres, sin controles y con espacios de borde normalizados. Correo válido de hasta 190 bytes, recortado y en minúsculas, consistente con la unicidad existente. Las futuras escrituras deben manejar también duplicados concurrentes mediante el índice único.

Contraseñas NUEVAS: al menos 12 caracteres Unicode, máximo 72 bytes para evitar truncamiento de bcrypt en PHP 8.2, sin controles ni solo espacios. No se recortan ni modifican. `usuarios_password_hash()` usa PASSWORD_DEFAULT y `usuarios_password_verificar()` usa password_verify sin imponer el mínimo nuevo a contraseñas antiguas. No guardar contraseñas en sesión, texto plano, logs ni excepciones.

`usuarios_bloquear_cambio()` exige transacción activa y vuelve a consultar al actor Administrador activo. Bloquea primero la fila existente del rol Administrador y utiliza lecturas actuales FOR UPDATE. Impide reducir el último Administrador activo y la autodesactivación, degradación o eliminación propias. La guardia no escribe datos.

Todas las futuras operaciones de cuentas, incluidas altas, deben tomar primero el mismo bloqueo y mantenerlo hasta el commit/rollback de su propia transacción. No usar una instantánea antigua para contar Administradores. Hacer hashing antes de tomar bloqueos; no mantenerlos durante red o interacción humana. Ante error, reutilizar admin_edicion_revertir; una recuperación incierta impide más consultas/escrituras y reintentos automáticos. Este contrato no es una restricción contra SQL directo u otros programas que lo ignoren. La eliminación definitiva de cuentas sigue fuera de alcance.

## Revocación y migración

Se prepararon `database/migrations/20261016_usuarios_auth_version.sql` y la columna correspondiente en `database/schema.sql`: `auth_version BIGINT UNSIGNED NOT NULL DEFAULT 0`. La migración municipal fue aplicada con autorización en la etapa anterior y el Administrador confirmó el acceso normal. El listado no aplica migraciones. El esquema es para instalaciones nuevas; no ejecutarlo como actualización.

La integración en login/auth exige esa columna: sin migrar, el acceso falla de forma controlada, sin una alternativa que omita la validación. Aplicar en una ventana autorizada, verificando primero base correcta, versión, ausencia/definición de columna y respaldo actualizado restaurable. El ALTER realiza commit implícito y puede bloquear la tabla. No envolver en transacción, no reaplicar a ciegas. Todas las sesiones antiguas sin metadatos nuevos deberán autenticarse de nuevo. Coordinar el despliegue de código y migración en hosting.

El login guarda ID, versión, inicio y última actividad. Cada acceso privado comprueba cuenta activa, rol vigente y coincidencia de versión, sin actualizar automáticamente una versión antigua. `usuarios_incrementar_auth_version()` es un helper interno: invocarlo después de la guardia, en la MISMA transacción que cambie contraseña o desactive una cuenta. También se recomienda revocar al cambiar rol. No usar updated_at como versión ni reiniciar la versión al reactivar. Al alcanzar el límite seguro del contador se rechaza la operación, sin desbordamiento. El formulario de alta inicializa auth_version en 0; la edición de datos incrementa la revisión; el cambio de contraseña también incrementa la revisión; el cambio de estado también incrementa la revisión.

La revocación se aplica en la próxima petición protegida; no cancela una petición ya admitida y en curso. Si falla la base, el acceso es rechazado sin filtrar SQL. No hay almacén nuevo de sesiones ni dependencias externas.

## Caducidad

El cierre voluntario compartido exige confirmación para Administrador y Editor.
El diálogo reutiliza el estilo del panel, enfoca Cancelar y permite Escape sin
cerrar sesión. Sin JavaScript, el primer POST con CSRF presenta una confirmación
en servidor; solo el POST confirmado destruye la sesión. El login consume una
única vez «Has cerrado sesión correctamente», guardado en una sesión anónima
nueva después del cierre. Caducidad y revocación no generan ese aviso.

`php tests/logout_confirmation_test.php` utiliza la fixture CLI con SQLite en
memoria y sesiones temporales para ambos roles, CSRF, confirmación sin JavaScript,
sesiones vencidas, aviso de una presentación y rechazo del acceso anónimo.
`node tests/logout_confirmation_test.js` comprueba el diálogo y envíos repetidos
con un DOM simulado. No sustituyen una prueba de navegador para cada rol.

30 minutos de inactividad y 12 horas absolutas, comprobadas en servidor con límites exactos. Las marcas futuras, incoherentes, ausentes o una versión distinta invalidan la sesión. Las peticiones normales autenticadas renuevan actividad; no se afirma detectar físicamente al usuario. El endpoint fijo de notificaciones pasa actividadHumana=false desde código servidor, no desde parámetros manipulables: valida y puede expirar la sesión, pero no renueva actividad. Se conservan cookies protegidas, CSRF, regeneración de ID al login y logout por POST. No se depende de session.gc_maxlifetime.

## Intentos de login

`admin/includes/login_security.php` aplica ventanas de 15 minutos: máximo 8 intentos pendientes/fallidos por pareja IP/correo y 40 por IP. Una reserva aleatoria se registra antes de consultar/verificar credenciales bajo flock exclusivo, evitando carreras. Los fallos, incluidos los de infraestructura, conservan su reserva hasta vencer. Un éxito devuelve solo su propia reserva; no borra fallos ajenos. No hay bloqueo permanente, límite global por correo ni bloqueo compartido con Contacto. Al agotarse una pareja, el mismo correo puede autenticarse desde otra IP; un límite IP puede afectar redes compartidas, por lo que debe revisarse operativamente. No confiar en X-Forwarded-For sin proxies autorizados.

El mensaje público es siempre genérico. Se limita correo a 190 bytes y contraseña recibida a 4096 bytes; esto no impone retrospectivamente el mínimo nuevo a cuentas existentes. Un hash ficticio público reduce diferencias de trabajo para correos inexistentes, sin garantizar tiempos idénticos.

El estado privado contiene HMAC de IP y pareja, identificadores aleatorios y expiraciones; nunca correo/IP en claro, contraseñas ni datos de Contacto. Su clave también permanece privada. Directorio configurable mediante AUTH_STATE_DIR, siempre absoluto, fuera del proyecto y DOCUMENT_ROOT y sin enlaces. Por defecto, en XAMPP es `C:/xampp/private/municipalidad_la_libertad/auth`. No crear .env ni credenciales dentro del repositorio. En Windows se necesitan ACL restringidas al usuario del servicio y administradores; chmod/0700 no sustituye ACL. Verificar propietario y permisos antes de operar en un hosting.

Archivo acotado a 4 MB y 10000 reservas con limpieza de vencidas. Corrupción, falta de permisos, capacidad agotada o fallo de escritura rechazan el acceso; no se reinicia silenciosamente el contador. Esta indisponibilidad de almacenamiento es distinta de un bloqueo por cuenta. Se requiere mantenimiento del almacenamiento. Las sesiones y el limitador deben compartirse o diseñarse centralizadamente antes de usar varios servidores; no desplegar limitadores locales independientes detrás de balanceo.

## Respaldo privado verificado — 16 de octubre de 2026

Se respaldó usuarios fuera de Apache y Git, en la carpeta privada local ya existente, con ACL explícita para el operador, SYSTEM y Administradores. Archivo `usuarios_antes_auth_version_20261016_144903_7ee3460d.sql`, con comprobante SHA-256 independiente: `02ba74b8c02fe5dd962be57ae327c8878a1ff464276eeefd0c7f66ab08925b20`.

Se verificó el archivo y se restauró en una base temporal propia: estructura y todos los valores coincidieron, sin mostrar hashes o credenciales. La base de restauración fue eliminada. La cuenta municipal y su estructura permanecieron iguales. El respaldo contiene información sensible: no versionarlo, publicarlo ni reutilizarlo como fixture. Antes de migrar, repetir/comprobar vigencia del respaldo si hubo cambios; no restaurarlo sobre cuentas nuevas sin autorización.

## Pruebas

- `php tests/users_security_test.php`: SQLite en memoria, reglas, validaciones, guardia y versión transaccional; retira FOR UPDATE solo en el adaptador.
- `php tests/users_security_mariadb_test.php --isolated`: clona estructuras sin datos reales, conserva un legado sintético al migrar, compara con el esquema nuevo y prueba dos conexiones concurrentes. Elimina su base y comprueba integridad municipal.
- `php tests/auth_security_test.php`: caducidad exacta, versiones, reservas concurrentes, recuperación temporal, estado corrupto y protección del directorio; temporales propios eliminados.
- `php tests/auth_redirect_test.php`: sesiones válidas, antiguas, revocadas y caducadas y rutas administrativas, con SQLite y funciones extraídas para observar redirecciones.
- `python tests/messages_http_test.py --isolated`: login/logout HTTP real, cuentas sintéticas, roles, cambios de versión/contraseña, desactivación, caducidad, sondeo sin actividad y límite temporal. Migra solo su copia de usuarios y usa directorio AUTH_STATE_DIR temporal propio; limpia base, sesiones y archivos. No escribe cuentas municipales.

Pendientes: revisión del despliegue/ACL/proxy/múltiples instancias, reglas de auditoría/conservación y cualquier operación futura de cuentas. La eliminación definitiva permanece fuera de alcance. Las pruebas de alta se ejecutan exclusivamente en bases aisladas; no se crean cuentas municipales en esta etapa.

## Listado de Usuarios

El controlador GET reutiliza auth.php, comprueba Administrador y usa consultas preparadas. El servicio vuelve a comprobar el rol. Lista nombre, correo, rol, estado, creación y último acceso; no muestra hashes ni versiones. El ID se selecciona únicamente para construir el enlace privado de edición. Ultimo_acceso NULL se presenta como «Sin registro», sin reconstruir accesos históricos. El login válido registra este DATETIME en America/Tegucigalpa después de validar credenciales, estado, versión y regeneración de sesión; la escritura condicionada comprueba nuevamente estado, hash y versión. Si falla, no se confirma la sesión. No modifica updated_at ni la zona global. Visitas y sondeos no registran accesos. El listado presenta día/mes/año y hora de 12 horas con a. m./p. m.

Búsqueda literal por nombre/correo (q, máximo 200 caracteres) con escape de %, _ y !; página positiva validada (pagina), 20 filas por página y orden created_at DESC, id DESC. Dos consultas por listado, sin N+1. Conserva búsqueda al paginar, limita páginas fuera del total y muestra estado vacío. POST/DELETE se rechazan; no hay operaciones de escritura, por lo que no se añade un token CSRF a la búsqueda GET. El acceso privado mantiene no-store, no-referrer y noindex. Los estilos nuevos se limitan a usuarios-module, reutilizando la tabla/formulario institucional y tarjetas móviles.

Pruebas: `php tests/users_list_test.php` usa SQLite en memoria. `python tests/users_http_test.py --isolated` prueba controladores/autenticación reales con 25 cuentas exclusivamente sintéticas en su base temporal, confirma que el listado no escribe, prueba altas sintéticas y limpia cuentas, sesiones y archivos. --preview permite revisión responsive temporal. No modifica cuentas municipales ni aplica migraciones.

## Creación de cuentas

El botón Crear usuario abre un formulario privado con nombre, correo, rol, contraseña y confirmación. Solo Administrador puede abrirlo o enviarlo. Reutiliza validadores, CSRF y estilos existentes. Nuevas cuentas activas, auth_version 0 y ultimo_acceso NULL. No acepta estado desde POST. Las contraseñas nunca se guardan en sesión ni se devuelven en el formulario; los errores conservan únicamente nombre, correo y rol.

El servicio calcula password_hash antes de bloquear, abre su propia transacción y reutiliza usuarios_bloquear_cambio sobre el actor Administrador activo para adquirir el mutex común. Vuelve a comprobar auth_version bajo bloqueo. El índice único de correo es la garantía frente a duplicados concurrentes; solo después de rollback confirmado se informa un correo duplicado. Un fallo de commit o recuperación incierta no genera éxito ni reintentos automáticos.

Cada formulario utiliza un identificador aleatorio de un solo uso en sesión. Se consume y persiste bajo bloqueo de sesión antes de insertar, evitando doble clic y repetición del POST. Se comparte un intento pendiente entre pestañas de una misma sesión; un formulario ya usado recibe 409 y exige revisar el listado. No se conservan contraseñas para reintentar. Tras commit se aplica POST/Redirect/GET y un aviso de éxito de un solo uso. La búsqueda del listado sigue siendo GET y sin escrituras.

Pruebas: php tests/users_create_test.php (SQLite en memoria; adaptador elimina FOR UPDATE, fallos de commit/rollback y validaciones). python tests/users_http_test.py --isolated prueba creación de ambos roles, login, CSRF, duplicados normalizados y dos procesos PDO concurrentes con el mismo correo en MariaDB. El modo --preview permite nuevos logins visuales y comprueba que no cambian otros campos de las cuentas sintéticas. Todas las bases y archivos temporales se limpian; la base municipal se verifica sin escrituras.

## Edición de nombre, correo y rol

Cada fila ofrece Editar. El formulario precarga exclusivamente esos tres campos, conserva el estado real y no consulta ni muestra hashes. GET y POST exigen Administrador; CSRF y un intento aleatorio vinculado al ID y revisión se verifican en servidor. Cada intento de sesión expira a los 30 minutos y se consume antes de guardar; se conservan como máximo 20 formularios pendientes para permitir pestañas simultáneas.

El servicio reutiliza el mutex del rol Administrador y la guardia transaccional. Comprueba de nuevo el actor activo, su rol y su auth_version antes de editar. No permite autodegradación ni reducir el último Administrador activo. El correo actual es válido; el índice único rechaza correos de otras cuentas, incluso ante concurrencia. Los errores de rollback/commit no generan éxito ni reintentos.

Se usa auth_version como revisión monotónica de edición, sin columnas nuevas. Cada cambio real de nombre, correo o rol incrementa esa versión dentro de la misma transacción. Esto detecta conflictos incluso dentro del mismo segundo o al volver A-B-A a valores anteriores. Un formulario obsoleto recibe 409 y debe recargar; no se renueva silenciosamente su revisión tras un error de validación. No se aceptan versiones arbitrarias desde POST. El listado no expone la versión.

Consecuencia deliberada: los cambios reales de datos revocan las sesiones anteriores de la cuenta afectada, también al cambiar nombre o correo. En una edición propia autorizada se conserva únicamente la sesión que efectuó el cambio, actualizando su versión después del commit confirmado; las demás sesiones deben volver a iniciar sesión. Las peticiones ya admitidas no se cancelan. No se actualiza automáticamente una sesión antigua en la autenticación común.

Guardar datos normalizados idénticos ejecuta solo lecturas y commit: no hace UPDATE, no altera updated_at ni auth_version y muestra «No se detectaron cambios.». Una edición válida aplica POST/Redirect/GET con aviso de éxito. Nunca modifica estado, contraseña ni último acceso.

Pruebas: tests/users_edit_test.php usa SQLite en memoria con adaptador FOR UPDATE, cubre no-op, conflictos A-B-A, guardias y fallos de recuperación. tests/users_http_test.py --isolated prueba controladores reales, CSRF, ambos roles, correo duplicado, sesiones revocadas y dos procesos PDO concurrentes. Las pruebas nunca escriben cuentas municipales.

## Cambio de contraseña

La acción Cambiar contraseña abre un formulario privado separado de la edición de datos. Solo Administrador puede consultar y enviar. Para otra cuenta exige contraseña nueva y confirmación. Para la propia exige además la contraseña actual, verificada mediante usuarios_password_verificar sin aplicar retrospectivamente la política de contraseñas nuevas. Las nuevas reutilizan la política de 12 caracteres mínimos, 72 bytes máximos y rechazo de controles. Nunca se rellenan campos de contraseña al devolver errores ni se conservan secretos en sesión, URLs o avisos.

El servicio calcula el hash antes de adquirir el mutex común y reutiliza la guardia transaccional para comprobar nuevamente identidad, rol Administrador y estado activo del actor. Comprueba auth_version del actor y la revisión de la cuenta objetivo. En un cambio propio vuelve a comparar bajo bloqueo el hash previamente verificado, evitando utilizar credenciales desactualizadas. La actualización escribe únicamente password_hash y, mediante el helper existente, incrementa auth_version en la misma transacción; updated_at se actualiza por la regla existente de MariaDB. No cambia nombre, correo, rol, estado ni último acceso.

CSRF e intentos aleatorios de sesión, vinculados al ID y revisión, impiden repetición de POST. Expiran a los 30 minutos y se mantienen hasta 20 formularios pendientes. Se consume el intento antes de escribir; errores de validación generan un formulario vacío con la revisión original. Formularios obsoletos reciben 409 y exigen recarga. Ante commit/rollback incierto no se confirma éxito ni se reintenta automáticamente.

Cambiar otra cuenta conserva la sesión del Administrador y revoca las anteriores del usuario afectado en su próxima petición protegida. Cambiar la propia destruye la sesión actual y revoca las demás; redirige al login y exige la contraseña nueva. Una sesión anónima nueva transporta exclusivamente un aviso fijo de confirmación de un solo uso. admin/login.php consume ese aviso sin modificar las validaciones de acceso. No se acepta un parámetro de URL que simule éxito. Las peticiones admitidas antes de revocar no se cancelan retroactivamente.

Pruebas: php tests/users_password_test.php usa SQLite en memoria para política, contraseña actual, campos preservados, revisiones y fallos de commit/rollback. python tests/users_http_test.py --isolated comprueba el flujo real HTTP, sesiones, CSRF, duplicados de formulario, conflictos y dos procesos PDO concurrentes con la misma revisión. Las bases sintéticas y sus archivos se eliminan; la base municipal se consulta para verificar su integridad, sin cambiar credenciales reales.

## Activación y desactivación

El listado muestra Activar o Desactivar según el estado actual. GET abre únicamente una confirmación: explica la pérdida de acceso al desactivar o la recuperación del acceso con credenciales vigentes al activar. Cancelar vuelve al listado sin cambios. Solo POST con confirmación explícita, CSRF e intento de un solo uso ejecuta el servicio. El intento se vincula al ID, estado solicitado y revisión, expira a los 30 minutos y se conserva un máximo de 20 formularios pendientes. Una acción manipulada o sin confirmación se rechaza; no se convierte silenciosamente en la acción contraria.

usuarios_cambiar_estado reutiliza usuarios_estado, autenticación y la guardia con el mutex del rol Administrador. Revalida el actor activo y su versión dentro de la transacción. Rechaza autodesactivación, último Administrador activo, cuentas inexistentes y formularios obsoletos. El mutex serializa también operaciones simultáneas entre Administradores. Una cuenta no se elimina y se conservan nombre, correo, rol, hash, creación y último acceso. updated_at refleja el cambio real mediante su regla existente en MariaDB.

Un cambio real de estado incrementa auth_version tanto al desactivar como al reactivar: las sesiones antiguas nunca recuperan acceso y se exige nuevo login. Una petición protegida ya admitida no se cancela retroactivamente; las siguientes comprueban estado y versión. Las cuentas inactivas no pueden iniciar sesión. Una petición sin cambio real no hace UPDATE. Los errores de commit o rollback incierto no generan confirmación ni reintentos automáticos.

## Fechas del listado

Creación reutiliza exactamente usuarios_ultimo_acceso_texto, la función existente para Último acceso: día/mes/año, coma, hora de 12 horas y a. m./p. m. Mantiene Sin registro para NULL. Los DATETIME son valores civiles sin offset: se interpretan con America/Tegucigalpa sin desplazarlos ni corregir supuestos históricos. En la instalación municipal se verificó MariaDB SYSTEM, America/Guatemala, UTC-06:00, coincidente con Honduras. No se cambia configuración global ni valores almacenados. En un futuro hosting se debe mantener explícita y documentada la convención de almacenamiento antes de importar datos; no convertir fechas históricas automáticamente.

El listado reutiliza sus tarjetas móviles también en tabletas hasta 900 px para mantener legibles las tres acciones por cuenta. Los estilos quedan restringidos a Usuarios; las tablas de otros módulos no cambian.

Pruebas: tests/users_state_test.php cubre estados, preservación de datos, no-op, guardias, fechas y recuperación en SQLite temporal en memoria. tests/users_http_test.py --isolated prueba confirmaciones, roles, CSRF, manipulación, reintentos, login inactivo/reactivado, revocación tras reactivar, fechas y dos procesos PDO sobre una revisión. tests/users_security_mariadb_test.php --isolated comprueba además que dos Administradores, únicos activos de su base sintética, no puedan desactivarse mutuamente. Todas las bases y archivos de prueba se eliminan; no se modifican cuentas municipales.
