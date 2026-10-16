<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersStatePDO extends PDO
{
    public bool $failCommit=false,$failRollback=false;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT);INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,nombre TEXT,correo TEXT,password_hash TEXT,estado TEXT,auth_version INTEGER DEFAULT 0,created_at TEXT,ultimo_acceso TEXT,updated_at TEXT);INSERT INTO usuarios VALUES(1,1,'TEMP ADMIN','admin@example.invalid','HASH1','activo',0,'2026-01-01 12:00:00',NULL,'2026-01-01'),(2,2,'TEMP EDITOR','editor@example.invalid','HASH2','activo',0,'2026-01-01 12:00:00','2026-01-02 13:00:00','2026-01-01'),(3,1,'TEMP OTRO ADMIN','otro@example.invalid','HASH3','activo',0,'2026-01-01 12:00:00',NULL,'2026-01-01')");}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);}
    public function commit():bool{if($this->failCommit)throw new RuntimeException('INTERNAL_COMMIT');return parent::commit();}
    public function rollBack():bool{if($this->failRollback)throw new RuntimeException('INTERNAL_ROLLBACK');return parent::rollBack();}
}
$checks=0;function ust_check(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function ust_error(callable $fn,string $class=Throwable::class):void{try{$fn();}catch(Throwable$e){ust_check($e instanceof $class&&!str_contains($e->getMessage(),'SQLSTATE')&&!str_contains($e->getMessage(),'INTERNAL_'),'rechazo seguro');return;}throw new RuntimeException('Falta rechazo');}
$p=new UsersStatePDO();$actor=['id'=>1,'rol'=>'Administrador','auth_version'=>0];$before=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach([null,[],1,'ACTIVO','bloqueado','activo ']as$bad)ust_error(fn()=>usuarios_cambiar_estado($p,2,$bad,'0',$actor),InvalidArgumentException::class);
ust_error(fn()=>usuarios_cambiar_estado($p,2,'inactivo','0',['id'=>2,'rol'=>'Editor','auth_version'=>0]),DomainException::class);
ust_error(fn()=>usuarios_cambiar_estado($p,3,'inactivo','0',['id'=>2,'rol'=>'Administrador','auth_version'=>0]),DomainException::class);
ust_error(fn()=>usuarios_cambiar_estado($p,1,'inactivo','0',$actor),DomainException::class);
ust_error(fn()=>usuarios_cambiar_estado($p,999,'activo','0',$actor),OutOfBoundsException::class);
ust_error(fn()=>usuarios_cambiar_estado($p,2,'inactivo','0',array_replace($actor,['auth_version'=>1])),DomainException::class);
ust_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$before,'rechazos no escriben');
ust_check(!usuarios_cambiar_estado($p,2,'activo','0',$actor),'sin cambios');
ust_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$before,'no-op conserva filas y fechas');
ust_check(usuarios_cambiar_estado($p,2,'inactivo','0',$actor),'desactivación Editor');
$row=$p->query('SELECT * FROM usuarios WHERE id=2')->fetch(PDO::FETCH_ASSOC);ust_check($row['estado']==='inactivo'&&(int)$row['auth_version']===1,'revocación');
foreach(['rol_id','nombre','correo','password_hash','created_at','ultimo_acceso']as$key)ust_check($row[$key]===$before[1][$key],'datos conservados');
ust_error(fn()=>usuarios_cambiar_estado($p,2,'activo','0',$actor),UsuariosConflictoEdicion::class);
ust_check(usuarios_cambiar_estado($p,2,'activo','1',$actor),'reactivación Editor');ust_check((int)$p->query('SELECT auth_version FROM usuarios WHERE id=2')->fetchColumn()===2,'no reutiliza sesión vieja');
ust_error(fn()=>usuarios_cambiar_estado($p,2,'inactivo','0',$actor),UsuariosConflictoEdicion::class);
ust_check(usuarios_cambiar_estado($p,3,'inactivo','0',$actor),'desactivación otro Admin');
ust_error(fn()=>usuarios_cambiar_estado($p,1,'inactivo','0',$actor),DomainException::class);
ust_check(usuarios_cambiar_estado($p,3,'activo','1',$actor),'reactivación otro Admin');
$stable=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$p->failCommit=true;ust_error(fn()=>usuarios_cambiar_estado($p,2,'inactivo','2',$actor));ust_check(!$p->inTransaction()&&$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$stable,'commit fallido revertido');
$p->failRollback=true;ust_error(fn()=>usuarios_cambiar_estado($p,2,'inactivo','2',$actor));ust_check($p->inTransaction(),'recuperación incierta sin reintento');$p->failRollback=false;$p->rollBack();
ust_check(usuarios_ultimo_acceso_texto('2026-09-25 14:02:53')==='25/09/2026, 2:02 p. m.','fecha creación reutiliza formato local');
ust_check(usuarios_ultimo_acceso_texto(null)==='Sin registro','NULL conservado');
echo 'TOTAL '.$checks.' comprobaciones de estado y fechas aprobadas'.PHP_EOL;
