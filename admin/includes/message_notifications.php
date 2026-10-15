<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/includes/contact_repository.php';

function admin_notificaciones_permitidas(array $user): bool
{
    return is_int($user['id']??null) && $user['id']>0 && in_array($user['rol']??null,['Administrador','Editor'],true);
}

/** Caché solo de esta petición y conexión, nunca compartida entre solicitudes o usuarios. */
function admin_notificaciones_nuevos(PDO $pdo,array $user): ?int
{
    if(!admin_notificaciones_permitidas($user))throw new DomainException('Acceso no permitido.');
    static $cache=null;
    $cache??=new WeakMap();
    if(isset($cache[$pdo]))return $cache[$pdo]['count'];
    // No añadir lecturas a una transacción que pertenezca al controlador o sea incierta.
    try{$count=$pdo->inTransaction()?null:contacto_repositorio_contar($pdo,'nuevo');}
    catch(Throwable){$count=null;}
    $cache[$pdo]=['count'=>$count];
    return $count;
}

function admin_notificaciones_resumen(?int $count): string
{
    if($count===null)return 'El conteo de mensajes nuevos no está disponible temporalmente.';
    if($count===0)return 'No hay mensajes nuevos.';
    return $count===1?'Hay 1 mensaje nuevo pendiente de revisión.':'Hay '.$count.' mensajes nuevos pendientes de revisión.';
}
