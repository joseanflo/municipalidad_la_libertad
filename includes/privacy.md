# Privacidad y contenido externo — 20 de noviembre de 2026

## Inventario comprobado en código y configuración local

- Contacto: nombre, correo, asunto y mensaje en `mensajes_contacto`, más estado y
  metadatos de recepción/atención. Bandeja autenticada para Administrador y Editor;
  eliminación individual solo Administrador. Sin adjuntos ni envío de correo.
- Estado antispam privado: identificadores HMAC derivados de IP/sesión, cuotas y
  claves técnicas. Los contadores vencen a los 15/60 minutos y los tokens a las dos
  horas; se depuran al procesar nuevas reservas, no mediante una tarea periódica.
  No son plazos de conservación institucional de mensajes, logs o respaldos.
- Cookies `municipal_contacto` y `MUNI_ADMIN_SESSID`: sesión, Path=/, sin Domain
  explícito, HttpOnly, SameSite=Lax, Secure según HTTPS. Contacto: formulario válido
  una hora. Administración: 30 minutos sin actividad humana, máximo 12 horas.
- Apache local configura acceso combinado: IP, petición, fecha, Referer y navegador.
  No se leyeron mensajes ni registros de acceso privados para esta implementación.
- Recursos automáticos ajenos al mecanismo: Bootstrap y Bootstrap Icons desde
  jsDelivr (incluidas sus fuentes). No se cambiaron sus URLs ni la configuración.
- Embeds opcionales: Facebook en Inicio, Noticias y OMM/Programas; Google Maps en
  Contacto. No hay SDK Facebook ni preconnect/dns-prefetch hacia esos proveedores.
- Enlaces, no embeds: redes Facebook/TikTok del pie, enlaces a publicaciones,
  Cómo llegar, teléfono y correo. La elección no controla visitar esos destinos.

## Implementación

`external_content.php` produce un reemplazo y un template sin atributo src.
El destino está en data-external-src, inerte; solo se crea y se asigna el src del
iframe tras permitir el servicio. Servidor y JS limitan esquema, host y ruta.
No hay dependencias nuevas ni consulta a un proveedor para pedir autorización.
Facebook conserva ampliación y ajuste de ancho; se calcula el ancho antes de
asignar el primer src y no se reasigna si no cambió. Un cambio real de anchura
puede recargar el plugin, como antes. No se promete que el proveedor responda.

La elección separa Facebook y Maps. Se guarda en localStorage, clave
`municipal.external-content.v1`, con solo facebook/maps booleanos y expires.
Validez: 30 días desde la última elección. Lecturas inválidas/caducadas bloquean.
El valor caducado puede permanecer almacenado hasta nueva elección o limpieza
del navegador, pero ya no autoriza cargas. Durante una página abierta se programa
el vencimiento; también se comprueba al volver a ella. Si no hay almacenamiento,
solo vale en memoria de esa página y se comunica. Se sincronizan cambios entre
pestañas del mismo origen; otro origen/IP/navegador tiene preferencias propias.

Al rechazar se retiran los iframes y observadores/control de ampliación asociados.
No se promete borrar cookies de terceros ni deshacer conexiones previas. Los
controles están junto al reemplazo y permanentemente disponibles mediante el
details «Preferencias de contenido externo» del pie. Sin JS quedan explicaciones
y enlaces externos; no se cargan los embeds ni aparecen controles inoperantes.
No se exige un consentimiento obligatorio para enviar Contacto o iniciar sesión.

Las páginas Privacidad/Cookies describen hechos técnicos, no certifican cumplimiento
legal. El aviso de uso es informativo y breve; no se incorporan términos comerciales.

## Validación

`node tests/external_content_test.cjs`: Edge headless con perfiles desechables,
HTML sintético del renderizador PHP real, e interceptación de Facebook/Google.
Verifica cero solicitudes antes de autorizar, rechazo, aceptación sin duplicación,
retirada, persistencia, caducidad, sincronización entre pestañas y almacenamiento
bloqueado. Cubre Enter/Espacio y controles nativos; sin JS conserva alternativas.
GET de Inicio, Noticias, Programas, Contacto, Privacidad, Cookies y login; no envía
formularios ni credenciales. Mide desbordamiento a 390/768/1280. La interceptación
demuestra cuándo el navegador intenta cargar; no certifica disponibilidad ni
comportamiento de las cookies del proveedor real. OMM usa el renderizador compartido.
Contacto/auth conservan sus pruebas aisladas; no se inicia sesión con cuentas reales.

Resultados ejecutados el 20/11/2026: 41 comprobaciones del recorrido de navegador;
24 comprobaciones visuales/geométricas adicionales a 390, 768 y 1280 px; 14 del
renderizador PHP (destinos permitidos, ausencia de src, escape y alternativas).
Se inspeccionaron capturas móviles, de tableta y escritorio: se corrigió la
separación de las páginas nuevas respecto al encabezado fijo. Proveedores simulados
en las capturas autorizadas; no se revisó contenido real dentro del iframe.
Contacto: 108 comprobaciones aisladas, con persistencia simulada. Auth: 48
comprobaciones aisladas de política/sesión y límites. PHP lint, JS syntax y diff
check aprobados. Sin mensaje real ni intento autenticado en este bloque.
Sin prueba de hardware táctil real o de lector de pantalla. Los archivos PDF
pendientes anteriores se conservaron; README recibió solo continuidad adicional.

## Decisiones institucionales pendientes

Responsable/canal formal de privacidad; bases y finalidades institucionales
aprobadas; procedimiento para solicitudes sobre datos; plazos de mensajes, logs
y respaldos; política de destinatarios y proveedores. La usuaria confirmó el
20/11/2026 la aprobación institucional de los textos actuales de Privacidad y
Cookies, simplificados mediante el diff autorizado. Esta aprobación no define
los plazos, responsables ni procedimientos no proporcionados ni certifica
cumplimiento legal. Verificar hosting/HTTPS y registros reales
en producción. Decidir si los recursos de jsDelivr deben servirse localmente en
un alcance posterior: no están bloqueados por esta elección. No se inventaron
esas decisiones ni se modificaron datos o reglas de conservación.
