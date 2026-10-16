<?php
declare(strict_types=1);
$adminBasePath='../';$GLOBALS['adminBasePath']=$adminBasePath;$activePage='usuarios';
require_once dirname(__DIR__,2).'/includes/auth.php';
require_once __DIR__.'/functions.php';
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
try{$pdo=obtener_conexion();$user=admin_exigir_usuario($pdo);}
catch(Throwable){http_response_code(503);exit('Servicio temporalmente no disponible.');}
try{usuarios_exigir_administrador($user);}
catch(DomainException){http_response_code(403);exit('No tienes permisos para consultar usuarios.');}
