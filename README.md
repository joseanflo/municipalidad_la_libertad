# Municipalidad de La Libertad

Sitio web oficial de la Municipalidad de La Libertad, Comayagua, Honduras.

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
invoca ni lo necesita para funcionar. Se conserva el validador PHP y sus límites
documentados en `admin/includes/document_repository.md`. Algunos PDF legítimos,
incluidos híbridos o catálogos comprimidos no admitidos, pueden ser rechazados.
No se activa qpdf ni se amplía ese validador sin una decisión expresa adicional;
una aceptación estructural tampoco demuestra ausencia de malware.
