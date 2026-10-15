# Contacto — primera etapa, transporte simulado

## Alcance y funcionamiento acordado

El formulario no consulta MariaDB ni guarda mensajes. La tabla `mensajes_contacto` permanece intacta. No se implementan bandeja, notificaciones ni respuestas en el panel administrativo.

En la futura etapa SMTP autorizada, el sitio enviará el mensaje a `libalalcaldiamunicipal@gmail.com`. El personal municipal lo revisará y responderá desde Gmail. El remitente `From` previsto es esa misma cuenta institucional; `Reply-To` contiene únicamente la dirección validada del ciudadano, junto con su nombre. El destinatario es fijo y no puede elegirse mediante el formulario.

**Estado actual:** el único transporte permitido es `simulated`, también predeterminado. Seleccionar `smtp` u otro valor produce un error controlado. Ninguna credencial encontrada en el entorno habilita correo real. La ruta de procesamiento no llama a `send()`, `mail()`, sockets ni cURL. La confirmación indica expresamente que es una prueba y que no se envió ningún correo real.

## Dependencias instaladas

Se verificaron Composer **2.10.3**, PHPMailer **7.1.1**, `vendor/autoload.php` y compatibilidad con **PHP 8.2.12**. `composer.json` declara la dependencia y `composer.lock` fija la versión instalada. El adaptador construye el objeto PHPMailer con destinatario y Reply-To, pero no lo conecta ni lo envía. Las pruebas de simulación funcionan sin utilizar SMTP.

### Instalación en otro equipo o hosting

Desde la raíz del proyecto, utilizando el PHP y Composer del entorno de destino:

```text
php -v
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-plugins --no-scripts
composer validate --no-check-publish
composer check-platform-reqs --no-dev
```

- Instalar desde el `composer.lock` versionado para reproducir las versiones aprobadas; no sustituir `install` por `update` durante el despliegue.
- No usar `--ignore-platform-reqs`. Deben satisfacerse PHP y las extensiones indicadas por Composer, incluido OpenSSL.
- `composer install` descarga dependencias: requiere Composer y conectividad. Si el hosting no ofrece Composer, preparar `vendor/` en un entorno compatible y transferirlo como artefacto de despliegue, sin incorporarlo a Git.
- Verificar también PHP bajo Apache o el servidor del hosting: la configuración de CLI puede ser diferente.
- Si la política de red lo permite, ejecutar `composer audit --locked --no-dev` antes del despliegue. Esta comprobación consulta avisos de seguridad; la validación local del lock no sustituye ese análisis.
- Estos comandos no configuran Gmail ni habilitan SMTP. Mantener el transporte simulado hasta una nueva autorización y la implementación de la siguiente etapa.

### Advertencia de licencia

Composer informa que el proyecto no declara `license` en `composer.json`. El manifiesto y su lock son válidos; `validate --strict` considera la advertencia motivo de salida no exitosa. No se asignó una licencia, ni siquiera `proprietary`, porque corresponde a la Municipalidad decidir las condiciones de uso y distribución. La licencia de PHPMailer es independiente de la del sitio y debe conservarse con la dependencia.

## Configuración y privacidad

- `CONTACT_MAIL_TRANSPORT`: solamente `simulated`.
- `CONTACT_STATE_DIR`: ruta absoluta privada, fuera del proyecto y de `DocumentRoot`. Por defecto se utiliza `private/municipalidad_la_libertad/contacto` junto a `htdocs`. Apache necesita escritura; en Windows deben verificarse ACL restringidas al operador y a la cuenta del servicio. No conceder permisos globales.
- No se leen contraseñas ni archivos privados de configuración en esta etapa. Las futuras credenciales deberán suministrarse mediante el entorno del servicio o configuración privada fuera de `htdocs` y del repositorio. No introducirlas en Git, en el chat, en el formulario ni en ejemplos de documentación.
- `.gitignore` excluye `/vendor/`, `.env`, `.env.*`, `*.local` y `*.log`. No se debe asumir que esas reglas protegen cualquier nombre arbitrario de archivo: un futuro archivo de secretos debe permanecer fuera del repositorio y del directorio público. Ignorar un archivo tampoco impide que Apache lo sirva ni retira archivos previamente rastreados.
- Se versionan `composer.json` y `composer.lock`; no `vendor/`, credenciales ni estado privado.

El estado antispam guarda hashes HMAC, una clave aleatoria local, contadores, expiraciones e identificadores. No guarda mensajes, correos, nombres ni IP en claro. El directorio se crea con modo 0700 donde el sistema lo admite; sus permisos protegen también el archivo. No publicarlo ni versionarlo. La limpieza de entradas vencidas ocurre durante solicitudes posteriores; el estado tiene límites de tamaño y cantidad de entradas. Los errores de lectura o escritura bloquean el procesamiento. No borrar el estado mientras haya tráfico: reiniciaría contadores.

## Validaciones y controles existentes

- Solo GET y POST; otros métodos reciben 405. El envío utiliza POST, sin adjuntos y con límite de petición de 32 KiB.
- Nombre de 2 a 150 caracteres, correo hasta 190, asunto de 3 a 200 y mensaje de 10 a 5000 caracteres UTF-8. Se rechazan arrays, valores inválidos y caracteres de control. En nombre, correo y asunto también se rechazan saltos de línea para impedir manipulación de cabeceras. El correo se valida en el servidor.
- CSRF aleatorio con comparación segura, vigencia de una hora, campo señuelo vacío y espera mínima inicial de 3 segundos.
- Sesión pública independiente del administrador, con cookie HttpOnly y SameSite=Lax; Secure cuando la petición es HTTPS. Conserva únicamente token y aviso, sin contenido del mensaje.
- Cada GET renueva el token: otra pestaña puede invalidar un formulario anterior. El contenido no se conserva después de redirigir, incluso ante error; es necesario volver a introducirlo.
- Límites iniciales: 3 intentos validados por sesión cada 15 minutos, 5 por IP cada hora y 50 globales cada hora. Los rechazos del transporte también consumen cupo.
- Se utiliza `REMOTE_ADDR`, sin confiar en `X-Forwarded-For`. Revisar el comportamiento detrás de proxies y con oficinas que comparten IP antes del despliegue.
- El estado se bloquea antes de reservar token y cupos. Un token consumido no se reintenta automáticamente, aunque el transporte falle. El identificador impide repetir la misma solicitud; no pretende impedir que un ciudadano redacte un nuevo mensaje válido dentro de las cuotas.
- Confirmación solo tras aceptación del transporte. Los fallos se muestran mediante mensajes controlados, sin trazas ni detalles internos. Se utiliza POST/Redirect/GET con respuesta 303 y destino interno fijo, para que actualizar no reenvíe el formulario.

CSRF, señuelo y cuotas no garantizan eliminar todo el spam. La cuota global acota el procesamiento; las restricciones pueden necesitar ajustes según el uso real. Corrupción del estado o fallo de disco requieren revisión operativa y provocan rechazo seguro.

## Pruebas automatizadas sin correo

Desde la raíz:

```text
php tests/contact_form_test.php
python tests/contact_http_test.py
```

La suite PHP contiene 105 comprobaciones de validación, CSRF, antispam, cuotas, duplicados, destinatario fijo, aceptación y errores. La suite HTTP utiliza Python estándar, PHP CLI y un servidor local temporal: comprueba POST/303/GET, cookies, límites y cuatro reservas concurrentes con un mismo identificador. Ambas usan estado aislado y eliminan sus temporales; no conectan a SMTP ni MariaDB.

El adaptador PHPMailer se puede inspeccionar sin enviar: construirlo a partir de datos sintéticos validados y comprobar `getToAddresses()` y `getReplyToAddresses()`. No llamar a `send()` ni `smtpConnect()`. La comprobación confirma las cabeceras preparadas, no una entrega ni una respuesta real desde Gmail.

## Prueba manual simulada

Preparar un `CONTACT_STATE_DIR` privado con permisos de Apache. Abrir Contacto, comprobar el aviso de simulación, completar datos sintéticos, esperar al menos 3 segundos y enviar. Debe responder 303 a `contacto.php#contact-form-title` y luego indicar que no se envió correo real. Actualizar no reenvía. Un POST anterior no vuelve a aceptarse.

Probar campos inválidos, señuelo, token incorrecto y cuotas en fixtures aislados; no agotar los contadores del sitio para probar. Verificar los avisos y el formulario en móvil, tableta y escritorio sin alterar el diseño institucional.

## Pendiente para una etapa posterior autorizada

No se ha configurado Gmail. Faltan la autorización explícita para habilitar SMTP, la configuración privada, las comprobaciones de Apache/TLS y conectividad, el manejo específico de resultados SMTP inciertos y una prueba autorizada de entrega y Reply-To desde Gmail. La aceptación SMTP no garantizará lectura ni ubicación en la bandeja principal; no se realizarán reintentos automáticos ante resultados inciertos.
