<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersCreatePDO extends PDO
{
    public bool $failCommit=false;
    public bool $failRollback=false;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT);INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,nombre TEXT,correo TEXT UNIQUE,password_hash TEXT,estado TEXT,auth_version INTEGER DEFAULT 0);INSERT INTO usuarios VALUES(1,1,'TEMP ADMIN','admin@example.invalid','sintetico','activo',0)");}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
    public function commit():bool{if($this->failCommit)throw new RuntimeException('INTERNAL_COMMIT');return parent::commit();}
    public function rollBack():bool{if($this->failRollback)throw new RuntimeException('INTERNAL_ROLLBACK');return parent::rollBack();}
}
$checks=0;
function uc_check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function uc_error(callable $fn):void{try{$fn();}catch(Throwable $e){uc_check(!str_contains($e->getMessage(),'SQLSTATE')&&!str_contains($e->getMessage(),'INTERNAL_'),'error seguro');return;}throw new RuntimeException('Falta rechazo');}
$p=new UsersCreatePDO();$actor=['id'=>1,'rol'=>'Administrador','auth_version'=>0];
$input=['nombre'=>'  Cuenta sintética  ','correo'=>' NUEVA@example.invalid ','rol'=>'Editor','contrasena'=>'Contraseña temporal 2026','confirmacion'=>'Contraseña temporal 2026'];
usuarios_crear($p,$input,$actor);
$row=$p->query('SELECT * FROM usuarios WHERE id=2')->fetch(PDO::FETCH_ASSOC);
uc_check($row['nombre']==='Cuenta sintética'&&$row['correo']==='nueva@example.invalid','normalización');
uc_check($row['estado']==='activo'&&(int)$row['auth_version']===0,'estado y versión inicial');
uc_check(password_verify($input['contrasena'],$row['password_hash'])&&$row['password_hash']!==$input['contrasena'],'hash protegido');
uc_check(!$p->inTransaction(),'commit finalizado');
$before=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll();
uc_error(fn()=>usuarios_crear($p,$input,$actor));
foreach([['rol'=>'Visitante'],['nombre'=>'x'],['correo'=>'no-correo'],['contrasena'=>'corta'],['confirmacion'=>'diferente'],['contrasena'=>str_repeat('á',37)]]as$change)uc_error(fn()=>usuarios_crear($p,array_replace($input,$change),$actor));
uc_error(fn()=>usuarios_crear($p,$input,['id'=>2,'rol'=>'Editor','auth_version'=>0]));
uc_error(fn()=>usuarios_crear($p,array_replace($input,['correo'=>'otra@example.invalid']),array_replace($actor,['auth_version'=>1])));
uc_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$before,'rechazos no escriben');
$p->failCommit=true;
uc_error(fn()=>usuarios_crear($p,array_replace($input,['correo'=>'fallo@example.invalid']),$actor));
uc_check(!$p->inTransaction()&&$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$before,'fallo commit revertido');
$p->failRollback=true;
uc_error(fn()=>usuarios_crear($p,array_replace($input,['correo'=>'incierto@example.invalid']),$actor));
uc_check($p->inTransaction(),'recuperación incierta no reintenta');
$p->failRollback=false;$p->rollBack();$p->failCommit=false;
uc_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$before,'limpieza aislada');
usuarios_crear($p,array_replace($input,['correo'=>'otroadmin@example.invalid','rol'=>'Administrador']),$actor);
uc_check($p->query('SELECT rol_id FROM usuarios WHERE id=3')->fetchColumn()===1,'alta Administrador');
echo 'TOTAL '.$checks.' comprobaciones de creación aprobadas'.PHP_EOL;
