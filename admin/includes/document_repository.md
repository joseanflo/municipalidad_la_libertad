# Infraestructura PDF (sin controladores públicos ni CRUD)

`document_repository.php` recibe el array original de `$_FILES` mediante
`admin_documento_validar_subida()` o `admin_documento_almacenar()`; este último
vuelve a validar, no confía en descriptores preparados por un cliente.

Solo PDF, máximo **25 MiB (26.214.400 bytes; aproximadamente 26,21 MB)**. Se verifican subida HTTP,
extensión, Fileinfo, cabecera PDF, cierre y `startxref`. El catálogo `/Root` debe
existir en las referencias cruzadas con su generación correcta, señalar un objeto
directo y declarar `/Type /Catalog` en su diccionario. Las cadenas, comentarios y
diccionarios anidados no se tratan como campos estructurales de primer nivel.

Se admiten tablas XRef tradicionales y streams XRef con longitud directa y cierres
completos, sin filtro o con FlateDecode. Se admiten predictores PNG 10–15 en
referencias cruzadas con Colors=1, BitsPerComponent=8 y Columns igual al ancho
de la fila XRef. Los tags 0–4 de cada fila determinan el filtro, independientemente
del valor PNG de Predictor. DecodeParms puede ser un diccionario directo o un
array de un único diccionario/null. Se verifican sus entradas
binarias según `/W` y `/Index`. Las actualizaciones incrementales se siguen mediante
`/Prev`, respetando las entradas de la revisión más reciente y el Root heredado.
Hay límites de 32 revisiones, 100000 referencias/Size, 16 niveles de metadatos y
salida descomprimida limitada a (ancho de fila + 1) × filas, como máximo 1,3 MB.
El decodificador PNG recorre como máximo 100000 filas de hasta 12 bytes. Las
lecturas del PDF también tienen un límite explícito de 25 MiB + 1 byte.

No es un parser PDF completo, antivirus, sanitizador ni detector de JavaScript,
adjuntos o acciones internas. Se rechazan de forma cerrada PDF cifrados, tablas
híbridas `/XRefStm`, catálogos comprimidos en ObjStm, longitudes indirectas de XRef,
predictores TIFF, otras profundidades/componentes PNG, otros filtros y cadenas
literales con paréntesis anidados. También se admite CR como fin de línea de stream.
Otros objetos comprimidos no se interpretan. Verificar esos formatos y toda la
semántica del documento requiere evaluar un parser especializado en otra etapa,
con autorización antes de agregar dependencias; no ampliar este inspector como
un parser completo improvisado.

## Diagnóstico de validación

El resultado mantiene `error` y `upload` y añade `code` sin rutas ni datos del PDF:
`pdf_mime_invalid`, `pdf_read_failed`, `pdf_structure_invalid` o
`pdf_structure_unsupported`; los otros errores de recepción usan `pdf_upload_invalid`.
`admin_documento_pdf_estructura_valida()` admite un segundo parámetro opcional por
referencia con el motivo. En éxito ambos códigos son null. No se registran contenidos
ni trazas automáticamente. Un controlador puede registrar solo el código en una
etapa posterior, sin cambiar el almacenamiento ni publicar detalles internos.

`pdf_structure_invalid` significa que no se superaron las comprobaciones, no que
todo PDF rechazado sea necesariamente malformado: el lector acotado aún puede no
reconocer una variante válida. `pdf_structure_unsupported` identifica restricciones
explícitas (por ejemplo ObjStm del catálogo, cifrado, híbridos o filtros no admitidos).
La causa del PDF escaneado original sigue sin confirmarse: no se examinó ese archivo.

Los predictores por fila siguen la referencia de Adobe, apartado de predicción
LZW/Flate: https://opensource.adobe.com/dc-acrobat-sdk-docs/pdfstandards/pdfreference1.5_v6.pdf

## Almacenamiento

En XAMPP el valor por defecto es
`C:/xampp/private/municipalidad_la_libertad/documentos`, fuera de `htdocs`.
La carpeta se crea al almacenar, con modo 0700; los PDF usan 0600 en sistemas POSIX.
En Windows deben asegurarse ACL apropiadas para la cuenta que ejecuta PHP.
`chmod(0600)` no configura una DACL NTFS restringida ni sustituye ese requisito.
El destino se crea exclusivamente con `fopen('x+b')` y permanece abierto mientras
se copian los bytes del temporal HTTP validado, sin moverlo ni sustituir el destino.
Así no se importa la DACL del temporal; el archivo nuevo depende de la herencia
correcta del directorio privado. Esto no corrige los permisos de archivos existentes
ni los de PDF reutilizados por deduplicación.
La copia usa bloques de hasta 64 KiB, controla escrituras parciales, fin de archivo,
vaciado y cierres, y verifica tamaño y SHA-256 antes de insertar el registro.
La lectura de comprobación también está acotada al tamaño validado más un byte.
El temporal HTTP permanece para la limpieza automática de PHP al terminar la petición.
No se configura Apache ni se crea la carpeta durante la instalación de estos helpers.

`DOCUMENT_STORAGE_DIR` puede indicar una ruta absoluta configurada por el operador,
nunca tomada de parámetros HTTP. Se rechazan rutas públicas, traversal y enlaces
simbólicos en los antecesores. No configurar Alias ni otros sitios virtuales que
publiquen esa carpeta. En otro alojamiento verificar DocumentRoot, permisos y
`open_basedir` antes de usarlo. Un cambio de ubicación requiere trasladar los PDF
existentes de forma controlada; la base guarda rutas lógicas estables:
`privados/documentos/<32 caracteres hexadecimales>.pdf`.

Los helpers de imágenes permanecen intactos y no reconocen estas rutas privadas.
No existe función que produzca una URL pública para estos PDF.

## Contrato transaccional para la siguiente etapa

El controlador futuro debe autenticar, comprobar rol/CSRF e iniciar la transacción.
Crear una lista `$storedPaths = []` **por transacción** y pasarla por referencia
a `admin_documento_almacenar()`. Asociar el ID devuelto a `documentos` y confirmar
la transacción únicamente cuando toda la operación esté completa.

- Un hash ya registrado solo se reutiliza si la ruta privada, MIME, tamaño y hash
  físico coinciden. Una colisión de la restricción única provoca fallo y recuperación;
  no se crean copias ni se ignora el conflicto.
- Ante un fallo al copiar o insertar, el helper intenta rollback de la transacción
  completa y limpieza de archivos nuevos, y lanza un error seguro. Si la recuperación
  falla, lo comunica; no afirmar que quedó revertido completamente.
- Si falla después la asociación, el controlador debe llamar a
  `admin_documentos_recuperar_operacion($pdo, $storedPaths)` mientras la transacción
  siga activa y comprobar su resultado. Si ya terminó o el commit es incierto,
  devuelve `false` y conserva los archivos.
  Con una transacción activa, rollback exitoso y lista vacía devuelve `true` sin
  resolver ni crear el directorio privado. Un rollback fallido sigue devolviendo `false`.
- Eliminar asociaciones solo con autorización. Dentro de la misma transacción,
  `admin_documento_preparar_limpieza()` bloquea el archivo y reutiliza
  `admin_archivos_tiene_referencias()`, que comprueba los cuatro módulos.
- El PDF físico se conserva hasta el commit. Tras confirmarlo, llamar a
  `admin_documento_finalizar_limpieza()` y comprobar el resultado. Este vuelve a
  consultar si la ruta/nombre están registrados antes de borrar. Si se hace rollback,
  no llamar a finalizar: no se movió el PDF y no hace falta restaurar una cuarentena.
- La limpieza PDF nunca admite las rutas ni extensiones de imágenes.

Esta retirada diferida evita duplicar la cuarentena de imágenes y sus restauraciones.
Un fallo físico después del commit puede dejar un PDF sin registro: informar para
revisión administrativa, no tratarlo como eliminación completa. Una interrupción
del proceso entre filesystem y BD también puede requerir conciliación; no existe
atomicidad automática entre ambos.

## Pruebas aisladas

`C:/xampp/php/php.exe tests/document_repository_test.php`

Usan SQLite en memoria, archivos temporales y dobles de las primitivas de subida
HTTP y fallos de streams. Nunca conectan con MariaDB real. El archivo de pruebas solo
funciona en CLI y elimina sus temporales en `finally`. No se cambian ACL durante
estas pruebas; la herencia NTFS real debe comprobarse aparte con Apache aislado y
archivos sintéticos, previa autorización.

Incluyen Root inexistente, campos falsos dentro de cadenas, XRef stream incompleto,
longitud incompatible, XRef tradicional/directo/Flate, actualización incremental,
recuperación vacía sin carpeta, una excepción real de rollback en SQLite y referencias
compartidas de los cuatro módulos. Los bloqueos/concurrencia de MariaDB no están
probados por esta suite: el adaptador en memoria retira `FOR UPDATE`.
