<?php
declare(strict_types=1);
$adminAuthHumanActivity = false; // El sondeo automático no prolonga una sesión inactiva.
require_once __DIR__.'/includes/common.php';
mensajes_metodo(['GET']);
require_once dirname(__DIR__).'/includes/message_notifications.php';
header('Content-Type: application/json; charset=utf-8');
$count=admin_notificaciones_nuevos($pdo,$user);
if($count===null){http_response_code(503);echo json_encode(['error'=>'Conteo temporalmente no disponible.']);exit;}
echo json_encode(['nuevos'=>$count],JSON_THROW_ON_ERROR);
