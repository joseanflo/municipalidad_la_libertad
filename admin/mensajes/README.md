# Bandeja privada de Contacto

Administrador y Editor pueden consultar y cambiar estados. Solo Administrador puede eliminar individualmente mediante confirmación y POST. Disponen de indicadores internos de mensajes nuevos en menú y cabecera y de un resumen en el inicio. No existen respuestas ni adjuntos. Usuarios permanece como módulo pendiente. El formulario público no cambia.

Listado de 20 elementos por página, orden `fecha_recepcion DESC, id DESC`. Búsqueda literal por nombre, correo o asunto; `%`, `_` y `!` no se interpretan como comodines. Filtros por estado y fechas inclusivas, con validación estricta del calendario y del orden del rango. Hasta se convierte a un límite exclusivo del día siguiente para no aplicar funciones a la columna. Se reutilizan los índices existentes; una búsqueda con coincidencia parcial puede requerir recorrido de filas. Revisar EXPLAIN y volumen antes de añadir índices o búsqueda especializada.

Los controladores cargan autenticación central y exigen Administrador/Editor. Todas las operaciones de servicio también comprueban el rol. La modificación solo acepta POST, acción cerrada `estado`, CSRF e ID/revisión válidos. Lecturas privadas sin caché, sin indexación ni Referer. El cuerpo del mensaje y la clave de idempotencia no forman parte de las URLs; los filtros GET sí pueden contener nombres o correos buscados, por lo que se deben restringir también los registros de acceso del hosting. No ofrecer estos servicios mediante endpoints públicos. Los textos del ciudadano se escapan; el cuerpo conserva saltos con nl2br después del escape. Las lecturas no modifican registros.

## Estados y concurrencia

Solo `nuevo`, `en_seguimiento`, `atendido`. Pasar a Atendido asigna el usuario autenticado y CURRENT_TIMESTAMP. Al salir de Atendido hacia cualquiera de los otros estados se ponen ambos campos en NULL. Marcar de nuevo el mismo estado no hace UPDATE ni cambia responsable, fecha o revisión. Esto representa la atención actual; no se inventa un historial. Un historial y la conservación documental requieren una etapa posterior.

La concurrencia usa `revision BIGINT UNSIGNED DEFAULT 0`, migración aditiva `database/migrations/20261015_mensajes_revision.sql`, que requiere respaldo restaurable y revisión previa. No depende de la precisión de segundos de updated_at: incluso una secuencia Nuevo → Seguimiento → Nuevo invalida formularios anteriores. La transacción bloquea el registro con FOR UPDATE, compara la revisión recibida y ejecuta UPDATE condicional incrementando revisión. Un conflicto confirmado devuelve HTTP 409 y muestra el detalle actualizado. No se sobrescribe silenciosamente ni se repite automáticamente una escritura. Errores de commit/rollback inciertos se rechazan con 503 y sin más consultas. No usar una transacción ajena.

La migración no altera contenido, estado, atención ni relaciones existentes; los registros anteriores parten de revisión 0. No ejecutar schema.sql como actualización, ni reaplicar ALTER sin verificar el esquema. Las altas públicas omiten revision y conservan su valor predeterminado. El despliegue necesita esta migración antes de habilitar el detalle/gestión.

Se aplicó localmente el 15 de octubre de 2026 en MariaDB 10.4.32 de XAMPP, previa verificación del destino local y respaldo SQL privado restaurado en una base temporal. SHA-256 del respaldo: `05c23e381e93fbcef5bf3ba09034ecbe17a20684a317dc10459db6b12b860b88`. Antes y después había 0 mensajes; las columnas anteriores, sus datos y las otras tablas permanecieron intactos. La copia y su comprobante se conservan fuera de Git y Apache. La base de restauración fue eliminada. Verificar y migrar separadamente cada hosting, sin asumir que la aplicación local cambia otro entorno.

## Pruebas

`php tests/messages_admin_test.php`: SQLite en memoria; filtros, paginación, estados, roles, concurrencia, no-op y fallos de recuperación. El adaptador retira FOR UPDATE por incompatibilidad con SQLite.

`python tests/messages_http_test.py --isolated`: optativa; crea una base MariaDB aleatoria y cuentas/mensajes sintéticos, ejecuta controladores con autenticación y CSRF reales, y elimina base, sesiones y archivos al finalizar. No escribe registros en la base municipal. Requiere permisos de creación/eliminación de bases. Sin argumento se omite. `--preview` mantiene brevemente el servidor 127.0.0.1 para revisión responsive, con caducidad y limpieza automática. No usar sus credenciales sintéticas fuera de esa prueba.

## Conservación y pendientes

La Municipalidad autorizó la eliminación individual manual, exclusiva de Administrador. Su utilización debe ajustarse a las reglas institucionales de conservación aplicables; todavía no se proporcionó un plazo formal. No se inventan plazos ni se implementa borrado automático o masivo.

Desde el detalle, «Eliminar mensaje» abre una confirmación privada. GET nunca elimina: «Cancelar» vuelve al detalle sin escrituras. «Sí, eliminar mensaje» envía ID, revisión y CSRF por POST. El controlador y el servicio comprueban nuevamente Administrador. El servicio bloquea la fila y ejecuta DELETE condicionado por ID y revisión dentro de una transacción propia; un formulario obsoleto o una repetición devuelve 409, sin éxito engañoso. Solo un commit confirmado permite la redirección 303 al listado con aviso de éxito. Los indicadores se recalculan al cargar las páginas y mediante el sondeo existente.

No se encontró una infraestructura de auditoría persistente reutilizable. Esta etapa no agrega tablas, historial ni logs con contenido personal. Un futuro registro de auditoría, si se exige, requerirá definir autorización, retención y metadatos mínimos antes de implementarlo. Al borrar el mensaje también desaparece su hash de idempotencia; los formularios confirmados conservan su protección de sesión hasta su vencimiento, pero un reintento pendiente que nunca recibió confirmación no puede reconocerse en base tras la eliminación. No hay recuperación mediante la interfaz.

No se añaden dependencias de correo ni cambios funcionales en otros módulos. En hosting: HTTPS, permisos mínimos de base, copias protegidas y política de privacidad/conservación antes de operación institucional.

## Indicadores y actualización

`admin/includes/message_notifications.php` comparte un COUNT por estado `nuevo` entre menú, cabecera e inicio, con la conexión PDO autenticada existente y caché WeakMap limitada a la petición. Usa el índice existente por estado/fecha y no recupera contenido personal. Cuando el listado ya cuenta exclusivamente nuevos sin otros filtros, la cabecera reutiliza ese total. No hay tabla de notificaciones ni lectura por usuario: es el número global de mensajes en estado Nuevo; abrir un mensaje no lo reduce.

El acceso general «Mensajes de contacto» del menú abre todos los estados, sin filtros. El detalle conserva búsqueda, estado, fechas y página al guardar y volver. Si se eligió explícitamente un estado, un mensaje que deja de cumplirlo no aparece en esa vista filtrada, pero continúa en la bandeja general y puede buscarse allí. Cambiar el estado nunca elimina ni archiva el registro.

La campanita y el enlace del resumen dirigen a `mensajes/index.php?estado=nuevo` usando el prefijo administrativo existente. Con cero no se muestra badge y el inicio informa discretamente que no hay mensajes nuevos. Un error se representa como conteo no disponible, nunca como cero. Los roles ajenos no reciben indicadores.

El endpoint `admin/mensajes/notificaciones.php` reutiliza el bootstrap autenticado del módulo, exige Administrador/Editor y GET, no permite escrituras y devuelve únicamente JSON `{"nuevos":N}`. Mantiene no-store/private, noindex y no-referrer. Sin sesión válida se aplica la redirección interna de autenticación existente; los roles no permitidos reciben 403. Un fallo de consulta devuelve 503 sin detalles. No hay CORS abierto ni acceso anónimo.

`admin/assets/js/message_notifications.js` actualiza cada 60 segundos con fetch same-origin/no-store. La primera carga usa el conteo del servidor sin repetir la consulta inmediatamente. Pausa y cancela la petición al ocultar la pestaña o salir de la página; reanuda al volver, con un único request activo y timeout de 10 segundos. Las redirecciones de sesión y 401/403 detienen el sondeo. Los errores transitorios se vuelven a comprobar en el intervalo normal, sin repetir escrituras. Se actualizan textos y atributos seguros sin innerHTML. Sin JavaScript, los indicadores siguen funcionando al cargar cada página.

Pruebas: `php tests/message_notifications_test.php` comprueba roles, conteo, caché y errores. `node tests/message_notifications_test.js` verifica intervalos, visibilidad, timeout, no solapamiento, respuestas inválidas y sesión vencida. La integración HTTP aislada del módulo verifica indicadores para ambos roles, JSON sin datos personales, cambios de estado, cero y fallos SQL. La revisión visual cubre 390, 768 y 1280 px; no se modifican formulario público, esquema ni reglas de conservación.
