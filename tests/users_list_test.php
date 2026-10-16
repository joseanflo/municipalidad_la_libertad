<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersListPDO extends PDO
{
    public int $queries=0;
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT);INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');CREATE TABLE usuarios(id INTEGER PRIMARY KEY,nombre TEXT,correo TEXT,rol_id INTEGER,estado TEXT,created_at TEXT,ultimo_acceso TEXT,password_hash TEXT,auth_version INTEGER)");}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{$this->queries++;return parent::prepare($sql,$options);}
}
$checks=0;function ul_check(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'OK '.$label.PHP_EOL;}
function ul_error(callable $fn,string $type=InvalidArgumentException::class):void{try{$fn();}catch(Throwable$e){ul_check($e instanceof $type&&!str_contains($e->getMessage(),'SQLSTATE'),'rechazo seguro');return;}throw new RuntimeException('Faltó rechazo');}
$p=new UsersListPDO();$s=$p->prepare('INSERT INTO usuarios VALUES(?,?,?,?,?,?,?,?,?)');
for($i=1;$i<=45;$i++)$s->execute([$i,$i===45?'100%_!':'Persona '.$i,'persona'.$i.'@example.invalid',$i===1?1:2,$i%2?'activo':'inactivo','2026-10-01 12:00:00',$i===3?'2026-10-02 10:00:00':null,'SECRET_HASH',99]);
$actor=['id'=>1,'rol'=>'Administrador'];$before=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll();$p->queries=0;
$list=usuarios_listar($p,[],$actor);ul_check($p->queries===2,'dos consultas sin N+1');
ul_check($list['total']===45&&$list['pages']===3&&count($list['items'])===20,'paginación de veinte');
ul_check($list['items'][0]['nombre']==='100%_!'&&$list['items'][1]['nombre']==='Persona 44','orden estable por fecha e ID');
ul_check(array_keys($list['items'][0])===['id','nombre','correo','rol','estado','created_at','ultimo_acceso'],'sin hashes ni versiones; ID solo para enlace de edición');
ul_check(count(usuarios_listar($p,['pagina'=>'3'],$actor)['items'])===5,'última página');
ul_check(usuarios_listar($p,['pagina'=>'9999999'],$actor)['page']===3,'página fuera del total ajustada');
foreach(['Persona 1','persona1@','100%_!']as$q)ul_check(usuarios_listar($p,['q'=>$q],$actor)['total']>0,'búsqueda nombre/correo/literales');
ul_check(usuarios_listar($p,['q'=>'100%_!'],$actor)['total']===1,'comodines tratados como texto');
ul_check(usuarios_listar($p,['q'=>"' OR 1=1 --"],$actor)['total']===0,'inyección SQL sin resultados');
ul_check(usuarios_listar($p,['q'=>'no existe'],$actor)['total']===0,'búsqueda vacía de resultados');
foreach([['pagina'=>'0'],['pagina'=>'-1'],['pagina'=>'1.5'],['pagina'=>[]],['pagina'=>1],['pagina'=>'99999999'],['q'=>[]],['q'=>str_repeat('á',201)],['q'=>"x\ny"],['q'=>"\xff"]]as$bad)ul_error(fn()=>usuarios_listar($p,$bad,$actor));
foreach([[],['id'=>2,'rol'=>'Editor'],['id'=>'1','rol'=>'Administrador'],['id'=>1,'rol'=>'Visitante']]as$denied){$n=$p->queries;ul_error(fn()=>usuarios_listar($p,[],$denied),DomainException::class);ul_check($p->queries===$n,'permiso antes de consultar');}
ul_check(usuarios_listar($p,['q'=>'persona3@'],$actor)['items'][0]['ultimo_acceso']==='2026-10-02 10:00:00','último acceso existente');
ul_check($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()===$before,'ningún campo fue modificado');
$url=usuarios_listado_url('á & dato',2);ul_check($url==='index.php?q=%C3%A1%20%26%20dato&pagina=2','URL interna conserva búsqueda');
$p->exec('DROP TABLE usuarios');ul_error(fn()=>usuarios_listar($p,[],$actor),RuntimeException::class);
ul_check(usuarios_ultimo_acceso_texto(null)==='Sin registro','sin registro conserva NULL');
ul_check(usuarios_ultimo_acceso_texto('2026-10-16 09:30:00')==='16/10/2026, 9:30 a. m.','formato Honduras mañana');
ul_check(usuarios_ultimo_acceso_texto('2026-10-16 21:30:00')==='16/10/2026, 9:30 p. m.','formato Honduras tarde');
ul_check(usuarios_ultimo_acceso_texto('2026-02-30 21:30:00')==='Fecha no disponible','fecha inválida no inventada');
echo 'TOTAL '.$checks.' comprobaciones'.PHP_EOL;
