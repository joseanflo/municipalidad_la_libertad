# Instrucciones permanentes

Lee primero [README.md](README.md), referencia principal de arquitectura y continuidad,
y después los contratos de los módulos afectados enlazados allí.

- Conserva PHP, JavaScript, Fetch API, MariaDB/MySQL y la estructura y componentes
  existentes. Diseña cambios modulares, mantenibles y preparados para crecer sin
  complejidad innecesaria ni cifras de capacidad inventadas.
- Mantén diseño responsivo, accesibilidad, visibilidad sin JavaScript y movimiento
  reducido. No rediseñes componentes aprobados sin un alcance autorizado.
- No inventes información oficial ni presentes contenido provisional como confirmado.
- Trabaja por bloques delimitados; reutiliza diagnósticos y pruebas apropiadas,
  evitando auditorías repetitivas salvo regresión o necesidad concreta.
- Distingue observaciones actuales, resultados históricos de Codex, decisiones de
  la usuaria y propuestas pendientes. No afirmes disponer del historial completo.
- No hagas commit, push, despliegues ni operaciones destructivas sin autorización
  expresa para la operación correspondiente. Respeta permisos y restricciones de
  herramientas; estas instrucciones no autorizan a eludirlos.
- Conserva cambios locales ajenos y scripts preexistentes de `tools/`; no los
  ejecutes, elimines ni incorpores a Git automáticamente.
- Antes de modificar la gestión de imágenes, inventaría recursos, usos, referencias
  y clasificación: fijas, administrables o externas. Comprueba dependencias antes
  de mover o eliminar. No presentes respaldos o migraciones aún no definidos como
  procedimientos implementados.
- GitHub no sustituye respaldos de base de datos, archivos subidos, documentos
  privados ni permisos. No publiques credenciales, mensajes ciudadanos o datos privados.
- Reserva comprobaciones específicas de hosting para el entorno real; no reabras
  automáticamente M1 y M2 locales. Consulta su evidencia y límites en README.
- Documenta pruebas apropiadas para cada cambio y sus límites. No ejecutes pruebas
  que escriban en datos habituales sin autorización. SQLite aislado no certifica
  concurrencia real de MariaDB.

Mantén aquí solo reglas permanentes; el estado y las decisiones pertenecen a README,
y los detalles de cada módulo a su documento técnico existente.
