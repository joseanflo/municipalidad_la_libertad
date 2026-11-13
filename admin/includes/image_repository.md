# Imágenes administrables: originales y variantes GD

Estado del 12 de noviembre de 2026: migración aplicada, pruebas HTTP aisladas
aprobadas también bajo Apache y **activado para nuevas subidas en Apache habitual**.
Este contrato no afecta PDF, `assets/img` ni recursos externos de Facebook/OMM.

## Requisitos y activación

- PHP 8.2, PDO, Fileinfo, EXIF y GD con lectura JPEG/PNG/WebP y WebP sin pérdida.
- El PHP efectivo de Apache se comprobó mediante un endpoint temporal restringido
  a loopback y token: `apache2handler`, `C:\xampp\php\php.ini`, GD deshabilitado,
  EXIF disponible, 512 MB, 120 segundos, subida/petición 40 MB, 20 archivos.
- Posteriormente se autorizó habilitar `extension=gd` en ese archivo compartido.
  Se conservó y verificó un respaldo externo al repositorio. CLI carga los tres
  formatos. La usuaria reinició Apache y se verificó posteriormente por HTTP GD
  con JPEG/PNG/WebP y EXIF. Ese resultado previo no se repitió en la continuación.
- Respaldar de forma restaurable MariaDB y **todo** `uploads/` antes de autorizar
  `database/migrations/20261112_archivo_variantes.sql` en la base habitual. La
  migración se comprobó en una base MariaDB sintética eliminada al terminar.
  No ejecutar `schema.sql` como actualización. Una instalación nueva también debe
  aplicar explícitamente la migración antes de habilitar variantes.
- Activación mediante configuración autorizada del proceso PHP: la variable
  `MUNICIPAL_IMAGE_VARIANTS=1`. No hay parámetro HTTP de activación. Ausente o con
  otro valor: no genera ni consulta variantes; conserva el comportamiento anterior.
- Antes de activar: comprobar GD de Apache, esquema, permisos del almacenamiento,
  respaldo/restauración y subida HTTP en entorno aislado. Ver evidencia siguiente.

### Evidencia de aplicación y continuación del 12 de noviembre

- Respaldo previo restaurado y verificado antes de migrar, conservado sin sustituir:
  `C:\ProgramData\Municipalidad-Respaldo-20261112-PreVariantes-5c5a6b6f0ef04d169d035baf59003076`.
  En la continuación se verificaron sus 226 archivos e integridad del sello.
- La ejecución interrumpida dejó `migration-result.json` con `APPLIED`. La
  continuación no reaplicó SQL: comprobó las 11 columnas, tres índices únicos,
  FK con UPDATE CASCADE/DELETE RESTRICT, motor y cotejamiento. La tabla habitual
  de variantes permanece vacía. Las 14 tablas anteriores y archivos originales
  coinciden con el respaldo pre-migración.
- Evidencia privada externa al repositorio:
  `C:\ProgramData\Municipalidad-ImageVariants-20261112-66e743b727e2497ab4636ab85d4e3c3b`.
  `http-result.json`: 291 comprobaciones aprobadas, multipart real y sesiones
  nativas en PHP CLI-server. Proyectos, Programas y Noticias manuales: subida,
  publicación, variantes servidas por HTTP, SHA-256/tamaño de originales y
  variantes, reutilización, sustitución, principal y orden. Un PNG sintético
  truncado verificó rechazo de decodificación sin éxito falso, cambios de datos
  ni residuos. No se usaron registros habituales ni recursos de Facebook.
- Aislamiento: base sin datos habituales, cuenta limitada a esa base y rechazo
  de acceso a la habitual, almacenamiento/sesiones/temporales exclusivos,
  `open_basedir`, loopback y token por petición. Limpieza verificada de servidor,
  base, cuenta y archivos propios. Se conservan informes de intentos incompletos;
  esos intentos no se cuentan como pruebas HTTP aprobadas.
- Límite: estas subidas se ejecutaron con el servidor integrado de PHP, no con
  Apache ni mediante navegación visual. No certifican configuración del hosting,
  concurrencia de usuarios ni toda la frontera de aislamiento de Windows.
- Comprobación final del PHP habitual por HTTP: `apache2handler`, base habitual,
  optimización desactivada y cero variantes. Endpoint temporal retirado.
  Era el estado anterior a la autorización de activación posterior; no convierte
  imágenes existentes ni sustituye una autorización separada para tratarlas.

### Verificación Apache y activación autorizada

- Se conservó la batería previa de 291 comprobaciones y se ejecutó una prueba
  reducida con Apache propio en `127.0.0.1:18765`, configuración exclusiva y el
  mismo PHP/INI de XAMPP: `apache-result.json`, 221 comprobaciones aprobadas.
  No se reinició ni modificó la configuración global del Apache habitual.
- El montaje inicial por `.htaccess` no pudo aislar `upload_tmp_dir` (configuración
  PHP de sistema); se detuvo antes de insertar contenido o subir archivos y se
  limpió. La instancia propia resolvió esto con `php_admin_value`, sin relajar
  la comprobación. Sus sesiones, temporales y almacenamiento eran exclusivos;
  base vacía y cuenta sin acceso a la habitual, loopback y token por petición.
- Se usaron controladores reales y multipart nativo en Proyectos, Programas y
  Noticias manuales: originales íntegros, variantes registradas y servidas por
  HTTP, referencias/principal/orden y reutilización compartida. Un PNG inválido
  rechazado confirmó ausencia de éxito falso, cambios persistentes y huérfanos.
  No fue una prueba visual de navegador ni una prueba de concurrencia.
- Se detuvo únicamente el Apache propio y se eliminaron sus bases, cuentas,
  sesiones y archivos sintéticos. Se conservaron informes y respaldo previo,
  verificado nuevamente: 226 archivos, sello y marcador de restauración válidos.
  Esquema completo revalidado, sin reaplicar migración; tablas y archivos previos
  inalterados frente al respaldo.
- Activación local actual: `.htaccess` raíz contiene
  `SetEnv MUNICIPAL_IMAGE_VARIANTS 1`, limitada a este proyecto. No necesita una
  configuración privada adicional ni cambios de `php.ini`. Los endpoints
  temporales se retiraron. `activation-result.json` confirma por HTTP el PHP
  habitual `apache2handler`, estado activo, GD JPEG/PNG/WebP, EXIF, requisitos
  del procesador y perfiles 480/960/1600. Tabla habitual de variantes: cero filas;
  no se subió contenido de prueba allí ni se convirtieron imágenes existentes.
- El primer control posterior falló por la extracción de perfiles del auxiliar:
  se restableció el estado desactivado. El auxiliar corregido verificó primero
  el estado desactivado y después la activación exitosa. No se revirtieron datos.

### Desactivación y hosting

Para desactivar, retirar únicamente `SetEnv MUNICIPAL_IMAGE_VARIANTS 1` del
`.htaccess` del proyecto (o establecer el valor `0`). Verificar mediante una
comprobación local protegida que `archivos_variantes_activas()` devuelve `false`.
No borrar originales, variantes ni filas, ni revertir la migración. Los originales
siguen disponibles y la presentación vuelve a utilizarlos. Se guardó una copia
exacta del `.htaccess` anterior en la carpeta de evidencia; no restaurarla completa
si después hubiera otros cambios de configuración.

En el hosting se debe autorizar expresamente la activación y comprobar el PHP
efectivo, GD/EXIF/Fileinfo/PDO, recursos, esquema, respaldo restaurable y escritura
del almacenamiento. Apache requiere `mod_env` y permiso de override `FileInfo`
para esta directiva. Si se usa FPM u otro servidor, configurar la variable en su
pool/proceso según el proveedor y verificarla por HTTP: no se presume que un
`.htaccess` local sea suficiente. No activar a partir de parámetros HTTP.
Facebook/OMM, PDF e imágenes estáticas quedan fuera. El tratamiento de imágenes
ya existentes continúa aplazado y requiere autorización separada.

## Procesamiento y originales

Se conserva el original byte por byte, su SHA-256, nombre aleatorio y fila de
`archivos`. No se traslada a carpetas personales ni se modifica su accesibilidad
pública actual. Principal, orden y referencias siguen en las tablas existentes.

Solo `admin_archivos_almacenar_nuevo()` procesa archivos nuevos. Proyectos,
Programas y Noticias comparten esa frontera. Un hash ya registrado se reutiliza
con sus variantes existentes; si es antiguo y carece de ellas, **no se convierte**
al volver a asociarlo. Los archivos existentes requieren un lote autorizado aparte.

Perfiles v1: hasta 480 px (tarjetas/galerías), 960 px (tarjetas densas/detalles) y
1600 px (destacados/detalles), conservando proporción y sin ampliar. Una fuente
pequeña produce como máximo una anchura, sin duplicar perfiles con igual tamaño.
Son dimensiones técnicas, no límites al número de fotos por contenido.

Se corrige EXIF 1–8 en JPEG. No se deduce que todo JPEG sea una fotografía:
la salida WebP es **sin pérdida adicional** para todos los formatos, preservando
los píxeles resultantes del remuestreo y la transparencia. Así no se aplica
compresión con pérdida indiscriminadamente a gráficos o texto. Si un resultado
no reduce bytes se descarta, salvo que sea necesario para corregir orientación.
Por ello puede no haber variantes útiles de una fuente ya eficiente. Los
originales y el contenido anterior siguen disponibles; no se promete una reducción
de peso determinada ni calidad editorial para cualquier imagen.

PNG animado (acTL) y WebP animado (chunks/flag de animación) no se aplanan. Con
optimización activa se rechaza la **nueva subida** con explicación; no se cambian
archivos animados existentes. GIF/SVG no se incorporan a los formatos admitidos.

Se conservan HTTP upload real, máximo 5 MiB, Fileinfo, dimensiones y hash. Además
se valida decodificación GD real y resultado completo. El presupuesto conservador
reserva 24 bytes por píxel de origen más 16 MiB sobre memoria PHP ya usada; límite
de entrada 40 millones de píxeles y 32768 por lado, y límite WebP 16383 por lado de
salida. El presupuesto temporal se comprueba entre perfiles (mitad del límite PHP,
o 30 s en CLI sin límite); no interrumpe una llamada nativa GD a mitad. No es una
cuota de CPU de sistema operativo. Buffers y streams se liberan secuencialmente.

## Persistencia y presentación

Cada variante tiene nombre aleatorio de 32 hexadecimales y extensión `.webp`, en
el mismo directorio administrado que el original. Así hereda sus protecciones
existentes, sin directorios nuevos ni cambios de ACL. `archivo_variantes` registra
original, versión, perfil, ruta, dimensiones, MIME, tamaño y SHA-256. Las rutas se
validan con la misma lista de directorios y rechazo de enlaces del repositorio.

Antes de mover una nueva subida activa se exige GD, transacción y tabla disponible.
Las rutas creadas se registran antes de escribir; resultados inválidos o fallos
impiden confirmar asociaciones. El registro de variantes verifica archivos y hash.
La restricción única (archivo, versión, perfil) impide duplicados persistentes.
La deduplicación de originales conserva su índice SHA-256 único. Un conflicto
concurrente puede requerir reintento por el administrador; no se promete que dos
intentos simultáneos nunca repitan trabajo transitorio de CPU.

El resolutor compartido elige una variante apropiada y aporta dimensiones,
`srcset` y `sizes` a los consumidores existentes. No cambia galerías, recortes,
navegación ni paginación y no genera archivos en visitas públicas. Comprueba
ubicación, presencia, dimensiones, MIME y tamaño, con caché por petición. Los
hashes completos se verifican al registrar y deben verificarse en respaldos;
no se recalculan todos en cada visita. Los fallos con activación habilitada se
registran explícitamente en el log y la presentación conserva la fuente validada.
Una tabla ausente nunca rompe las páginas públicas; las subidas activas sí fallan
antes de mover datos. No se presenta esa degradación como optimización exitosa.

## Sustitución, recuperación y retirada

La sustitución mantiene la asociación antigua hasta poder confirmar la operación.
El repositorio comprueba referencias en Proyectos, Programas, Noticias y Documentos.
Sin referencias, prepara original y variantes con nombres `.cleanup-*`, retira
metadatos en la misma transacción y solo elimina físicamente después del commit.
Un rollback confirmado recupera el conjunto. Si la confirmación es incierta se
conservan los archivos. Una limpieza parcial devuelve fallo e intenta todos los
elementos, sin declarar éxito. Si falta el original y existen variantes, detiene
la retirada y conserva el conjunto para revisión.

La FK de variantes usa RESTRICT: si se desactiva la bandera mientras hay variantes,
no permite borrar silenciosamente el original dejando derivados huérfanos. La
operación fallará y deberá revisarse. No desactivar a ciegas para ocultar errores.

## Respaldo, restauración y hosting

Git no respalda subidas ni base. Conservar una instantánea coordinada de MariaDB
(incluida `archivo_variantes`), todo `uploads/`, versión del código/perfiles y
configuración de activación, con inventario de tamaños/SHA-256. Probar restauración
en destino aislado, fuentes y variantes, antes de activar en producción.

Reversión antes de activar: dejar bandera ausente, no ejecutar la migración. Una
vez existan variantes: pausar escrituras y restaurar una instantánea coordinada o
preparar una reversión específica; **no** borrar tabla o derivados indiscriminadamente.
La reversión de GD usa el respaldo externo verificado del `php.ini`, solo si no se
han agregado otros cambios válidos. No se ofrece un restaurador automático global.
Hosting no elegido: verificar allí extensiones, memoria/tiempo, permisos, espacio,
protección HTTP y respaldo/restauración. La prueba local no certifica ese entorno.

## Evidencia y límites

- `tests/image_optimizer_test.php`: snapshot de código, SQLite en memoria y fuentes
  sintéticas exclusivas; CLI con GD y sin GD. Comprueba formatos, EXIF, transparencia,
  memoria, corrupción, reutilización, referencias, rollback y fallos de limpieza.
- `tests/image_variants_mariadb_test.php --run-isolated`: crea y elimina una base
  sintética con comprobación de propiedad. Ejecuta la migración real y prueba
  unicidad concurrente de perfiles, rollback y FK restrictiva. No realiza subidas
  HTTP simultáneas ni certifica todo el flujo de controladores.
- Se compararon visualmente muestras sintéticas; no documentos o fotos municipales.
- Una primera corrida de limpieza detectó rutas temporales virtualizadas y se
  detuvo. Se corrigió el test para un directorio sintético exclusivo bajo `tests/`
  con validación canónica; sus corridas posteriores limpiaron correctamente. La
  ruta virtual de aquella primera corrida dejó de ser accesible al terminar el
  proceso; no se intentó una limpieza indiscriminada fuera del proyecto.

La optimización está **activa localmente para nuevas subidas de Proyectos,
Programas y Noticias manuales**, con respaldo restaurable, migración aplicada,
requisitos de GD/EXIF y pruebas HTTP aisladas también bajo Apache documentados
arriba. Las imágenes existentes no se convirtieron y su tratamiento sigue aplazado;
Facebook/OMM queda fuera del procesamiento. Permanecen pendientes las comprobaciones
específicas del futuro hosting: PHP efectivo, extensiones, recursos, permisos,
protección HTTP y respaldo/restauración. La validación local no certifica ese
entorno. No hay conversión masiva ni migración de imágenes existentes implementada
o autorizada.
