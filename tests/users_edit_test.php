<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersEditPDO extends PDO
{
    public bool $failCommit=false,$failRollback=false;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT);INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,nombre TEXT,correo TEXT UNIQUE,password_hash TEXT,estado TEXT,auth_version INTEGER DEFAULT 0,updated_at TEXT DEFAULT '2026-01-01');INSERT INTO usuarios VALUES(1,1,'TEMP ADMIN','admin@example.invalid','HASH1','activo',0,'2026-01-01'),(2,2,'TEMP EDITOR','editor@example.invalid','HASH2','activo',0,'2026-01-01'),(3,1,'TEMP OTRO ADMIN','otro@example.invalid','HASH3','activo',0,'2026-01-01')");}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);}
    public function commit():bool{if($this->failCommit)throw new RuntimeException('INTERNAL_COMMIT');return parent::commit();}
    public function rollBack():bool{if($this->failRollback)throw new RuntimeException('INTERNAL_ROLLBACK');return parent::rollBack();}
}
$checks=0;
function ue_check(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function ue_error(callable $fn,string $class=Throwable::class):void{try{$fn();}catch(Throwable$e){ue_check($e instanceof $class&&!str_contains($e->getMessage(),'SQLSTATE')&&!str_contains($e->getMessage(),'INTERNAL_'),'error seguro');return;}throw new RuntimeException('Falta rechazo');}
$p=new UsersEditPDO();$actor=['id'=>1,'rol'=>'Administrador','auth_version'=>0];
$data=['nombre'=>' TEMP EDITOR ','correo'=>' EDITOR@example.invalid ','rol'=>'Editor'];
$before=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll();
ue_check(!usuarios_editar($p,2,$data,'0',$actor)['changed'],'sin cambios normalizados');
ue_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$before,'sin cambios conserva todos los campos');
foreach([['nombre'=>'x'],['correo'=>'invalido'],['rol'=>'Visitante'],['rol'=>[]]]as$change)ue_error(fn()=>usuarios_editar($p,2,array_replace($data,$change),'0',$actor),InvalidArgumentException::class);
ue_error(fn()=>usuarios_editar($p,2,$data,'0',['id'=>2,'rol'=>'Editor']),DomainException::class);
ue_error(fn()=>usuarios_editar($p,1,['nombre'=>'TEMP ADMIN','correo'=>'admin@example.invalid','rol'=>'Editor'],'0',$actor),DomainException::class);
$p->exec('DELETE FROM usuarios WHERE id=3');
ue_error(fn()=>usuarios_editar($p,1,['nombre'=>'TEMP ADMIN','correo'=>'admin@example.invalid','rol'=>'Editor'],'0',$actor),DomainException::class);
$updated=array_replace($data,['nombre'=>'Nombre nuevo','correo'=>'nuevo@example.invalid','rol'=>'Administrador']);
$r=usuarios_editar($p,2,$updated,'0',$actor);ue_check($r['changed']&&$r['version']==='1','edición y revisión monotónica');
$row=$p->query('SELECT * FROM usuarios WHERE id=2')->fetch(PDO::FETCH_ASSOC);
ue_check($row['nombre']==='Nombre nuevo'&&$row['correo']==='nuevo@example.invalid'&&(int)$row['rol_id']===1,'campos persistidos');
ue_check($row['password_hash']==='HASH2'&&$row['estado']==='activo','contraseña y estado intactos');
ue_error(fn()=>usuarios_editar($p,2,$data,'0',$actor),UsuariosConflictoEdicion::class);
ue_check(!usuarios_editar($p,2,$updated,'1',$actor)['changed'],'mismo correo permitido');
usuarios_editar($p,2,array_replace($updated,['nombre'=>'TEMP EDITOR','correo'=>'editor@example.invalid','rol'=>'Editor']),'1',$actor);
ue_error(fn()=>usuarios_editar($p,2,$updated,'0',$actor),UsuariosConflictoEdicion::class);
ue_error(fn()=>usuarios_editar($p,2,$data,'2',array_replace($actor,['auth_version'=>1])),DomainException::class);
ue_error(fn()=>usuarios_editar($p,999,$data,'0',$actor),OutOfBoundsException::class);
$stable=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll();
$p->failCommit=true;ue_error(fn()=>usuarios_editar($p,2,$updated,'2',$actor));
ue_check(!$p->inTransaction()&&$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$stable,'commit fallido revertido');
$p->failRollback=true;ue_error(fn()=>usuarios_editar($p,2,$updated,'2',$actor));ue_check($p->inTransaction(),'recuperación incierta sin reintentos');
$p->failRollback=false;$p->rollBack();$p->failCommit=false;
ue_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$stable,'limpieza aislada');
foreach(['0','-1','1.5',[],null,'9999999999999999999999']as$bad)ue_error(fn()=>usuarios_id($bad),InvalidArgumentException::class);
echo 'TOTAL '.$checks.' comprobaciones de edición aprobadas'.PHP_EOL;
