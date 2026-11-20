# Contacto — persistencia y recepción pública

`contact_repository.php` es un servicio interno independiente de sesiones, HTTP, autenticación y correo. Recibe una conexión PDO de `obtener_conexion()`; no abre conexiones por sí mismo. El formulario público lo invoca desde `contact_form.php` después de validar la solicitud y reservar la cuota antispam. La bandeja privada en `admin/mensajes` reutiliza sus reglas de estado y recuperación; su servicio administrativo exige roles antes de consultar o gestionar mensajes. Este repositorio público no incorpora eliminación, notificaciones ni respuestas.

## Esquema y migración

Se reutiliza `mensajes_contacto`, con sus campos y relación a usuarios existentes. `database/schema.sql` añade únicamente `envio_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL` y el índice único `uq_mensajes_contacto_envio`. La columna nullable permite conservar mensajes anteriores y varios NULL.

La migración `database/migrations/20261015_contacto_idempotencia.sql` está preparada para MariaDB 10.4.32, pero no se aplica automáticamente. Antes de autorizar su ejecución: copia de seguridad, comprobar base seleccionada, SHOW CREATE TABLE, permisos y ausencia de la columna/índice. Si ya existen, comparar sus definiciones; no omitir errores ni reaplicar a ciegas. Es un único ALTER aditivo, sin borrar ni actualizar contenido. El DDL implica commit y puede bloquear la tabla; planificar su ejecución. No ejecutar todo schema.sql como actualización.

La etapa inicial no modificó la base municipal. Sin la migración, una inserción falla de forma controlada y no confirma recepción.

### Aplicación local verificada — 15 de octubre de 2026

Se aplicó exclusivamente esta migración en `municipalidad_la_libertad`, mediante el servidor local de XAMPP `127.0.0.1:3307`, MariaDB 10.4.32. Antes se confirmó la ausencia de columna e índice. Se creó un respaldo SQL de la tabla (2755 bytes) en una carpeta privada fuera del repositorio y de las rutas de Apache, con ACL limitada al usuario local, SYSTEM y Administradores. Su SHA-256 es `a7189f27aaa008eaa3b620bcb666888b32ab00189a21e94ea68ecda736a23140`; el archivo y su comprobante se conservan localmente, sin versionarlos.

El respaldo se restauró en una base temporal: DDL y datos coincidieron, y el ALTER se probó allí antes de aplicarlo localmente. Se eliminó esa base temporal. Después del ALTER se verificaron columnas e índices anteriores intactos, la nueva columna nullable con collation ascii_bin y el índice único, además del conteo y contenido anteriores (0 mensajes antes y después). Las definiciones y conteos de las otras 13 tablas permanecieron iguales. Las consultas del repositorio funcionaron y MariaDB continuó respondiendo. No se conectó el formulario ni se insertaron mensajes en la base municipal.

SHA-256 de la migración aplicada: `ded43252c89b1cb933ce59df32c045cf94f4da5daacbadc3ec8479cc7eb27821`. En hosting habrá que verificar nuevamente conexión, versión, esquema, permisos y respaldo/restauración antes de ejecutar el ALTER; no asumir que esta aplicación local migró otros entornos. No reaplicarla si columna e índice ya existen. No restaurar el respaldo sobre una tabla con mensajes nuevos sin un procedimiento aprobado de recuperación.

## Contrato del servicio

- `contacto_repositorio_clave()`: crea un identificador aleatorio de 256 bits. El controlador público lo emite y conserva del lado servidor para el mismo envío y sus reintentos. No derivarlo del contenido ni de la dirección de correo; no usarlo como autorización pública.
- `contacto_repositorio_insertar($pdo, $datos, $clave)`: reutiliza `contacto_validar()` desde `contact_validation.php`. Conserva límites existentes (nombre 150, correo 190, asunto 200 y mensaje 5000), normalización y rechazo de caracteres de control. Campos de gestión manipulados se rechazan. Inserta siempre `nuevo`; atención queda NULL.
- Retorna `['id'=>..., 'creado'=>true]` solo tras commit confirmado, o `creado=false` si el mismo envío ya está persistido y sus campos normalizados coinciden exactamente. Contenido idéntico con otra clave es un envío distinto. Clave reutilizada con otros datos provoca error y no modifica el original.
- Índice único y manejo específico del error MariaDB 1062 resuelven carreras: tras rollback confirmado se relee por hash y se compara; no hay reintento automático de escritura. Otros errores, incluido commit incierto, provocan excepción segura, nunca confirmación de recepción. Un reintento posterior con la misma clave puede recuperar un registro confirmado cuya respuesta se perdió.
- No acepta una transacción ajena. Si rollback falla, no hace consultas ni compensaciones posteriores. No incluye SQL, contenido, trazas ni claves en mensajes de error.
- `contacto_repositorio_obtener($pdo,$id)`: consulta interna por ID, sin devolver el hash. Los controladores deben autenticar y autorizar antes de invocarla. No ofrecer consulta pública por ID o clave.
- `contacto_repositorio_contar($pdo,$estado)`: conteo indexado por estado, reutilizado por los indicadores internos del panel.
- `contacto_repositorio_estado()`: lista cerrada `nuevo`, `en_seguimiento`, `atendido`. Las transiciones pertenecen al servicio administrativo autenticado.

Contacto recibe los mensajes exclusivamente en MariaDB y se gestiona mediante la bandeja administrativa. Se retiraron el adaptador, la configuración y la documentación del antiguo envío por correo, junto con sus manifiestos y dependencias locales. El proyecto no requiere Composer ni PHPMailer para funcionar; no hay transporte de correo ni modo de envío simulado. Las exclusiones preventivas de dependencias, credenciales y archivos privados se mantienen en `.gitignore`.

## Flujo público y reintentos

El primer GET emite CSRF y una clave de envío independiente, ambos aleatorios y vinculados a la sesión pública. La clave permanece exclusivamente del lado servidor; solo el CSRF forma parte del HTML. Se conservan espera mínima de 3 segundos, vigencia de una hora, honeypot, validaciones, rechazo de adjuntos, límite de petición y cookies protegidas. GET no consulta mensajes. La conexión PDO se abre únicamente tras validar y reservar una cuota de persistencia.

Cada intento de persistencia, aunque falle, reserva cuota por IP/sesión/global mediante un identificador aleatorio distinto. Una reserva no confirma recepción. Si falla la base, la sesión conserva la clave original; un POST posterior con el mismo formulario puede reintentar, sujeto a cuotas, sin duplicar una inserción cuya respuesta se perdió. No hay reintentos automáticos. El visitante debe reintroducir los datos tras el PRG si necesita reintentar; no se almacenan datos del formulario en sesión ni en el estado antispam.

Solo después de un resultado de persistencia confirmado se registra en sesión la confirmación y una huella HMAC de los datos normalizados. Un doble clic con el mismo formulario devuelve esa confirmación previa sin otra operación de base ni consumo de cuota. El mismo formulario confirmado con datos diferentes se rechaza. Tras la confirmación, el siguiente GET genera un formulario nuevo: contenido idéntico con una clave nueva representa otra consulta legítima. Se conservan hasta cinco formularios confirmados recientes, con su vigencia original de una hora, para admitir POST tardíos tras la redirección sin duplicados. Su metadata no contiene nombres, correos ni mensajes.

Se mantiene el bloqueo de sesión durante el procesamiento para serializar envíos de una misma sesión; el índice único protege también concurrencia en MariaDB. Los errores de persistencia nunca generan confirmación. Todas las respuestas POST usan redirección 303 a un destino interno fijo. No se devuelven IDs, claves, hashes del repositorio ni contenido recibido. Los parámetros GET no permiten consultar mensajes. La bandeja administrativa exige autenticación y permisos de Administrador o Editor.

La recuperación está limitada por la vigencia del formulario y la conservación de su sesión; una sesión perdida no permite recuperar públicamente un mensaje. No interpretar una nueva consulta como reintento del formulario anterior ni usar coincidencia de contenido para deduplicar. Las cuotas siguen requiriendo revisión operativa y almacenamiento compartido si se despliega en varias instancias.

## Pruebas

`php tests/contact_repository_test.php`: SQLite en memoria y fallos simulados, sin MariaDB ni archivos personales. Cubre inserción, deduplicación por envío, validación, lectura, estados, transacciones y errores de rollback/commit.

`php tests/contact_form_test.php`: procesamiento con persistencia de prueba inyectada, sin MariaDB ni correo; cubre validación, CSRF, antispam, cuotas, confirmaciones, reintentos y commit incierto. `python tests/contact_http_test.py --isolated`: prueba el formulario HTTP real contra una base MariaDB aleatoria propia, nunca contra mensajes municipales. Cubre doble clic, reenvío tras PRG, errores SQL, recuperación, cuotas y ausencia de consulta pública; elimina base, sesiones, estado y helper al finalizar. Sin argumento se omite. Necesita permisos de creación y eliminación de bases temporales.

`php tests/contact_repository_mariadb_test.php --isolated`: optativa; requiere autorización y permisos para crear/eliminar una base temporal. Clona únicamente definiciones de roles, usuarios y mensajes, prueba la migración con un legado sintético y persistencia concurrente real, y elimina la base aleatoria propia en finally. No escribe mensajes ni aplica migraciones en la base municipal. Sin argumento se omite; por HTTP devuelve 404.

Pendientes: migraciones en otros entornos cuando corresponda, reglas formales de conservación documental, definición institucional de privacidad y pruebas operativas. La información técnica publicada y el control de embeds están documentados en [privacy.md](privacy.md); no sustituyen esas decisiones. La retención del hash acompaña al mensaje: desaparece con la eliminación individual administrativa autorizada, sin una tabla adicional de tombstones. La bandeja, su migración de revisión, eliminación exclusiva de Administrador e indicadores internos están documentados en `admin/mensajes/README.md`; no hay envío de respuestas ni borrado automático.
