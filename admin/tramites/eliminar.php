<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/common.php';
tramites_metodo(['POST']);
if (($user['rol'] ?? null) !== 'Administrador') { http_response_code(403); exit('No tienes permisos para eliminar trámites.'); }
tramites_csrf();
$id = tramites_id($_POST['id'] ?? null);
try { tramites_eliminar($pdo, $id, $user); }
catch (Throwable) { http_response_code(503); exit('No se pudo confirmar la eliminación ni su recuperación. Solicita revisión administrativa antes de reintentar.'); }
tramites_redirigir('El trámite fue eliminado correctamente.');
