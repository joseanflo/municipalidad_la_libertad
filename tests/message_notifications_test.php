<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/includes/message_notifications.php';
class NotificationsPDO extends PDO
{
    public int $queries=0;public bool $fail=false;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec('CREATE TABLE mensajes_contacto (estado TEXT)');$this->exec("INSERT INTO mensajes_contacto VALUES('nuevo'),('nuevo'),('en_seguimiento'),('atendido')");}
    public function prepare(string $q,array $o=[]):PDOStatement|false{$this->queries++;if($this->fail)throw new PDOException('SECRET SQL /private');return parent::prepare($q,$o);}
}
$count=0;function mn_check(bool $v,string $s):void{global$count;if(!$v)throw new RuntimeException($s);$count++;echo 'OK '.$s.PHP_EOL;}
$admin=['id'=>1,'rol'=>'Administrador'];$editor=['id'=>2,'rol'=>'Editor'];$p=new NotificationsPDO();
mn_check(admin_notificaciones_nuevos($p,$admin)===2,'solo estado nuevo');
mn_check(admin_notificaciones_nuevos($p,$editor)===2 && $p->queries===1,'un único conteo por conexión y petición');
foreach([[],['id'=>3,'rol'=>'Visitante'],['id'=>0,'rol'=>'Administrador']]as$u){try{admin_notificaciones_nuevos($p,$u);throw new RuntimeException('Permiso abierto');}catch(DomainException){mn_check($p->queries===1,'rol inválido sin consulta');}}
$next=new NotificationsPDO();$next->exec("UPDATE mensajes_contacto SET estado='atendido' WHERE estado='nuevo'");mn_check(admin_notificaciones_nuevos($next,$editor)===0,'nueva petición obtiene estado actualizado');
$bad=new NotificationsPDO();$bad->fail=true;mn_check(admin_notificaciones_nuevos($bad,$admin)===null,'fallo no equivale a cero');mn_check(admin_notificaciones_nuevos($bad,$admin)===null&&$bad->queries===1,'fallo sin consultas duplicadas');
$active=new NotificationsPDO();$active->beginTransaction();mn_check(admin_notificaciones_nuevos($active,$admin)===null&&$active->queries===0,'sin consultas dentro de transacción ajena');$active->rollBack();
mn_check(admin_notificaciones_resumen(0)==='No hay mensajes nuevos.','estado vacío discreto');mn_check(str_contains(admin_notificaciones_resumen(null),'no está disponible'),'error explícito');mn_check(str_contains(admin_notificaciones_resumen(1),'1 mensaje nuevo'),'singular');mn_check(str_contains(admin_notificaciones_resumen(2),'2 mensajes nuevos'),'plural');
echo 'TOTAL '.$count.' comprobaciones'.PHP_EOL;
