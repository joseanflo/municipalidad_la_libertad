<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersPasswordPDO extends PDO
{
    public bool $failCommit=false,$failRollback=false;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT);INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,nombre TEXT,correo TEXT,password_hash TEXT,estado TEXT,auth_version INTEGER DEFAULT 0,updated_at TEXT DEFAULT '2026-01-01')");$s=$this->prepare('INSERT INTO usuarios(id,rol_id,nombre,correo,password_hash,estado) VALUES(?,?,?,?,?,?)');foreach([1,2,3]as$id)$s->execute([$id,$id===1?1:2,'TEMP '.$id,'temp'.$id.'@example.invalid',password_hash('legacy',PASSWORD_DEFAULT),$id===3?'inactivo':'activo']);}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);}
    public function commit():bool{if($this->failCommit)throw new RuntimeException('INTERNAL_COMMIT');return parent::commit();}
    public function rollBack():bool{if($this->failRollback)throw new RuntimeException('INTERNAL_ROLLBACK');return parent::rollBack();}
}
$checks=0;
function up_check(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function up_error(callable $fn,string $class=Throwable::class):void{try{$fn();}catch(Throwable$e){up_check($e instanceof $class&&!str_contains($e->getMessage(),'SQLSTATE')&&!str_contains($e->getMessage(),'INTERNAL_')&&!str_contains($e->getMessage(),'Clave nueva'),'error seguro');return;}throw new RuntimeException('Falta rechazo');}
$p=new UsersPasswordPDO();$actor=['id'=>1,'rol'=>'Administrador','auth_version'=>0];
$data=['contrasena'=>'Clave nueva segura 2026','confirmacion'=>'Clave nueva segura 2026'];
$before=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach(['short',str_repeat('a',73),str_repeat('á',37),"Clave nueva\nsegura",str_repeat(' ',12),[],null]as$bad)up_error(fn()=>usuarios_cambiar_contrasena($p,2,['contrasena'=>$bad,'confirmacion'=>$bad],'0',$actor),InvalidArgumentException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,2,array_replace($data,['confirmacion'=>'distinta']),'0',$actor),InvalidArgumentException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,1,$data,'0',$actor),InvalidArgumentException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,1,array_replace($data,['actual'=>'incorrecta']),'0',$actor),InvalidArgumentException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'0',['id'=>2,'rol'=>'Editor','auth_version'=>0]),DomainException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,3,$data,'0',['id'=>2,'rol'=>'Administrador','auth_version'=>0]),DomainException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'0',array_replace($actor,['auth_version'=>1])),DomainException::class);
up_error(fn()=>usuarios_cambiar_contrasena($p,999,$data,'0',$actor),OutOfBoundsException::class);
up_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$before,'rechazos sin escrituras');
$p->exec("UPDATE usuarios SET estado='inactivo' WHERE id=1");
up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'0',$actor),DomainException::class);
$p->exec("UPDATE usuarios SET estado='activo' WHERE id=1");
usuarios_cambiar_contrasena($p,2,$data,'0',$actor);
$after=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
up_check(password_verify($data['contrasena'],$after[1]['password_hash'])&&!password_verify('legacy',$after[1]['password_hash']),'hash nuevo y contraseña anterior revocada');
up_check((int)$after[1]['auth_version']===1,'versión incrementada');
up_check($after[0]===$before[0]&&$after[2]===$before[2],'otras cuentas intactas');
foreach(['nombre','correo','rol_id','estado','updated_at']as$field)up_check($after[1][$field]===$before[1][$field],'campos ajenos intactos en adaptador');
up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'0',$actor),UsuariosConflictoEdicion::class);
$p->failCommit=true;up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'1',$actor));
up_check(!$p->inTransaction()&&$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$after,'commit fallido revertido');
$p->failRollback=true;up_error(fn()=>usuarios_cambiar_contrasena($p,2,$data,'1',$actor));up_check($p->inTransaction(),'recuperación incierta no reintenta');
$p->failRollback=false;$p->rollBack();$p->failCommit=false;
usuarios_cambiar_contrasena($p,1,array_replace($data,['actual'=>'legacy']),'0',$actor);
$own=$p->query('SELECT password_hash,auth_version FROM usuarios WHERE id=1')->fetch(PDO::FETCH_ASSOC);
up_check(password_verify($data['contrasena'],$own['password_hash'])&&(int)$own['auth_version']===1,'cambio propio con contraseña actual antigua válida');
$actor['auth_version']=1;
foreach([str_repeat('a',12),str_repeat('a',72),str_repeat('á',36)]as$password){$s=$p->query('SELECT auth_version FROM usuarios WHERE id=2');$rev=(string)$s->fetchColumn();usuarios_cambiar_contrasena($p,2,['contrasena'=>$password,'confirmacion'=>$password],$rev,$actor);up_check(password_verify($password,$p->query('SELECT password_hash FROM usuarios WHERE id=2')->fetchColumn()),'límite válido');}
echo 'TOTAL '.$checks.' comprobaciones de contraseña aprobadas'.PHP_EOL;
