# Recepción y almacenamiento de documentos PDF

## Política vigente — 20 de noviembre de 2026

Implementada por autorización de la usuaria. No incorpora bibliotecas ni qpdf.
La recepción comprueba subida HTTP real, nombre y extensión, Fileinfo, cabecera
PDF 1.0–1.7/2.0, cierre final y startxref dentro de una ventana final de 8192 bytes.
El offset debe estar dentro del archivo y apuntar a un inicio de tabla XRef u
objeto indirecto reconocible. La lectura está acotada a 25 MiB + 1 byte y el
archivo admitido a 25 MiB (26.214.400 bytes; aproximadamente 26,21 MB).
No hay descompresión ni recorrido de referencias u objetos.

Estas comprobaciones identifican el formato; **no validan la estructura completa,
el catálogo, las páginas, el cifrado, las acciones internas ni la ausencia de
malware**. Pueden admitir archivos dañados que conserven esas marcas y PDF cifrados.
Tampoco prometen admitir todos los PDF legítimos: cabecera, cierre y ventana final
siguen siendo restricciones explícitas. Se retiró el inspector parcial anterior,
que rechazaba variantes híbridas válidas. La evaluación de bibliotecas/backend
especializado es antecedente, no una integración activa.

Los documentos nuevos se guardan siempre ocultos, aun con visible=1 manipulado.
Reemplazar el PDF vuelve a ocultar el documento dentro de la actualización
transaccional, incluso si el archivo deduplica al mismo ID. Editar sin reemplazo
permite publicarlo expresamente tras su revisión. Ante fallo se conserva el estado
anterior; no se modificaron registros existentes para activar esta política.
Conservar oculto no constituye un análisis de seguridad ni una certificación humana.

## Diagnóstico de recepción

El resultado conserva error/upload/code y errores seguros sin contenido ni rutas:
pdf_upload_invalid, pdf_mime_invalid, pdf_read_failed y pdf_reception_invalid.
admin_documento_pdf_recepcion devuelve accepted/reason para comprobaciones básicas.
Los motivos internos no se presentan como diagnósticos estructurales concluyentes.
No se usa un parser ni un ejecutable externo como alternativa.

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

Incluyen recepción básica, límites de tamaño, errores de lectura, copia exacta,
hashes, deduplicación, referencias compartidas y fallos de persistencia/recuperación.
`tests/documents_edit_test.php` incluye las pruebas de repositorio y administración,
y verifica creación oculta, publicación explícita, reemplazo idéntico/distinto,
reocultación y descarga pública con ambos identificadores de rol sintéticos.
`tests/documents_permissions_test.php` comprueba rechazos de controladores y
`tests/documents_public_test.php` los filtros y descargas. Los dobles de subida
no certifican multipart real bajo Apache; SQLite no certifica bloqueos MariaDB.
No se utilizaron cuentas ni datos municipales para estas comprobaciones.
