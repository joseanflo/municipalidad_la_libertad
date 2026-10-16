<?php
declare(strict_types=1);
$adminBasePath='../';$GLOBALS['adminBasePath']=$adminBasePath;$activePage='mensajes';
require_once dirname(__DIR__,2).'/includes/auth.php';
require_once __DIR__.'/functions.php';
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
try{$pdo=obtener_conexion();$user=admin_exigir_usuario($pdo,$adminAuthHumanActivity??true);}
catch(Throwable){http_response_code(503);exit('Servicio temporalmente no disponible.');}
try{mensajes_exigir_rol($user);}catch(DomainException){http_response_code(403);exit('No tienes permisos para gestionar mensajes.');}
function mensajes_metodo(array $allowed):void{if(!in_array($_SERVER['REQUEST_METHOD']??'',$allowed,true)){header('Allow: '.implode(', ',$allowed));http_response_code(405);exit('Método no permitido.');}}
function mensajes_entero(mixed $raw,int $min=1):int{if(!is_string($raw)||!preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/',$raw)||($value=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>PHP_INT_MAX-1]]))===false){throw new InvalidArgumentException('Identificador o revisión no válidos.');}return $value;}
function mensajes_etiqueta(string $state):string{return ['nuevo'=>'Nuevo','en_seguimiento'=>'En seguimiento','atendido'=>'Atendido'][$state]??'Estado no reconocido';}
