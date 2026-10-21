<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/mensajes/includes/functions.php';
class MessagesPDO extends PDO
{
    public int $updates=0;public int $queries=0;public string $fault='';
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$this->exec('CREATE TABLE usuarios(id INTEGER PRIMARY KEY,nombre TEXT)');$this->exec("INSERT INTO usuarios VALUES(1,'Administrador sintetico'),(2,'Editor sintetico')");$this->exec('CREATE TABLE mensajes_contacto(id INTEGER PRIMARY KEY AUTOINCREMENT,nombre_completo TEXT,correo TEXT,asunto TEXT,mensaje TEXT,estado TEXT DEFAULT "nuevo",revision INTEGER DEFAULT 0,atendido_por INTEGER NULL,atendido_at TEXT NULL,fecha_recepcion TEXT,updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{$this->queries++;if($this->fault==='read')throw new PDOException('SECRET SQL');if(str_starts_with($sql,'UPDATE')||str_starts_with($sql,'DELETE')){$this->updates++;if(str_starts_with($this->fault,'operation'))throw new PDOException('SECRET UPDATE');}return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);}
    public function commit():bool{if($this->fault==='commit_false')return false;if($this->fault==='commit_throw')throw new PDOException('SECRET COMMIT');if($this->fault==='commit_uncertain'){parent::commit();throw new PDOException('SECRET LOST');}return parent::commit();}
    public function rollBack():bool{if($this->fault==='operation_rollback')throw new PDOException('SECRET ROLLBACK');return parent::rollBack();}
}
$count=0;function ma_check(bool $ok,string $label):void{global$count;if(!$ok)throw new RuntimeException($label);$count++;echo 'OK '.$label.PHP_EOL;}
function ma_error(callable $fn,string $class=Throwable::class):void{try{$fn();}catch(Throwable$e){ma_check($e instanceof $class&&!str_contains($e->getMessage(),'SECRET'),'rechazo seguro '.$class);return;}throw new RuntimeException('Faltó rechazo');}
$admin=['id'=>1,'rol'=>'Administrador'];$editor=['id'=>2,'rol'=>'Editor'];$p=new MessagesPDO();
$s=$p->prepare('INSERT INTO mensajes_contacto(nombre_completo,correo,asunto,mensaje,fecha_recepcion)VALUES(?,?,?,?,?)');
for($i=1;$i<=45;$i++)$s->execute(['Persona '.$i,'persona'.$i.'@example.invalid','Grupo '.$i,"Contenido\nPrueba",'2026-10-01 12:00:00']);
$s->execute(['100%_!','literal@example.invalid','Especial',"<script>alert(1)</script>\nSegunda línea",'2026-10-02 23:59:59']);
$default=mensajes_filtros([]);$p->queries=0;$catalog=mensajes_listar($p,$default,$admin);
ma_check(count($catalog['items'])===20&&$catalog['pages']===3&&$catalog['items'][0]['id']===46&&$catalog['items'][1]['id']===45,'20 por página, fecha e ID descendentes');ma_check($p->queries===2,'sin N+1');
ma_check(count(mensajes_listar($p,mensajes_filtros(['pagina'=>'3']),$editor)['items'])===6,'última página y acceso Editor');
foreach(['Persona 1','persona1@','Grupo 1','100%_!']as$q)ma_check(mensajes_listar($p,mensajes_filtros(['q'=>$q]),$admin)['total']>0,'búsqueda '.$q);
ma_check(mensajes_listar($p,mensajes_filtros(['q'=>'100%_!']),$editor)['total']===1,'comodines literales');
ma_check(mensajes_listar($p,mensajes_filtros(['q'=>"' OR 1=1 --"]),$admin)['total']===0,'SQL parametrizado');
ma_check(mensajes_listar($p,mensajes_filtros(['desde'=>'2026-10-02','hasta'=>'2026-10-02']),$admin)['total']===1,'rango incluye último segundo');
ma_check(mensajes_listar($p,mensajes_filtros(['estado'=>'atendido']),$admin)['total']===0,'filtro estado');
foreach([['desde'=>'2026-02-30'],['hasta'=>'2025-02-29'],['desde'=>'0000-01-01'],['hasta'=>'9999-12-31'],['desde'=>'2026-11-01','hasta'=>'2026-10-01'],['pagina'=>[]],['q'=>[]],['estado'=>'eliminado']]as$bad)ma_error(fn()=>mensajes_filtros($bad),InvalidArgumentException::class);
ma_check(mensajes_filtros(['desde'=>'2024-02-29'])['desde']==='2024-02-29','año bisiesto válido');
foreach([[],['id'=>1,'rol'=>'Visitante'],['id'=>1,'rol'=>'Administrador falso']]as$bad){ma_error(fn()=>mensajes_listar($p,$default,$bad),DomainException::class);ma_error(fn()=>mensajes_obtener($p,1,$bad),DomainException::class);ma_error(fn()=>mensajes_cambiar_estado($p,1,'atendido',0,$bad),DomainException::class);}
$row=mensajes_obtener($p,1,$admin);ma_check($row['estado']==='nuevo'&&$row['revision']===0,'lectura no cambia estado');
ma_check(!mensajes_cambiar_estado($p,1,'nuevo',0,$editor)&&$p->updates===0,'sin cambios no ejecuta UPDATE');
ma_check(mensajes_cambiar_estado($p,1,'en_seguimiento',0,$editor),'Editor gestiona');
ma_error(fn()=>mensajes_cambiar_estado($p,1,'atendido',0,$admin),DomainException::class);
ma_check(mensajes_cambiar_estado($p,1,'atendido',1,$editor),'Editor marca atendido');
$row=mensajes_obtener($p,1,$admin);ma_check($row['atendido_por']===2&&$row['atendido_at']!==null&&$row['revision']===2,'responsable autenticado y fecha');
ma_check(!mensajes_cambiar_estado($p,1,'atendido',2,$admin)&&mensajes_obtener($p,1,$admin)['atendido_por']===2,'mismo estado conserva responsable');
ma_error(fn()=>mensajes_cambiar_estado($p,1,'en_seguimiento',2,$admin),DomainException::class);
ma_error(fn()=>mensajes_cambiar_estado($p,1,'nuevo',2,$admin),DomainException::class);
ma_error(fn()=>mensajes_cambiar_estado($p,1,'en_seguimiento',1,$editor),DomainException::class);ma_check(mensajes_obtener($p,1,$admin)===$row,'cierre conserva responsable fechas y revisión ante peticiones obsoletas o manipuladas');
ma_error(fn()=>mensajes_cambiar_estado($p,1,'eliminado',4,$admin),InvalidArgumentException::class);
ma_error(fn()=>mensajes_cambiar_estado($p,999,'atendido',0,$admin),OutOfBoundsException::class);
$p->beginTransaction();ma_error(fn()=>mensajes_cambiar_estado($p,1,'atendido',4,$admin),RuntimeException::class);ma_check($p->inTransaction(),'respeta transacción ajena');$p->rollBack();
foreach(['read','operation','operation_rollback','commit_false','commit_throw','commit_uncertain']as$fault){$p->fault=$fault;$queries=$p->queries;ma_error(fn()=>mensajes_cambiar_estado($p,2,'atendido',0,$admin),RuntimeException::class);if($fault==='operation_rollback')ma_check($p->queries===$queries+2,'sin lectura posterior a rollback fallido');$p->fault='';if($p->inTransaction())$p->rollBack();}
$url=mensajes_url(mensajes_filtros(['q'=>'texto & dato','estado'=>'nuevo','desde'=>'2026-10-01']),2);ma_check(str_contains($url,'pagina=2')&&str_contains($url,'estado=nuevo')&&str_starts_with($url,'index.php?'),'paginación conserva filtros y destino interno');
// Eliminación individual: permiso en servicio, revisión y recuperación segura.
foreach([$editor,[],['id'=>3,'rol'=>'Visitante']]as$denied){$q=$p->queries;ma_error(fn()=>mensajes_eliminar($p,3,0,$denied),DomainException::class);ma_check($p->queries===$q,'permiso de eliminación antes de SQL');}
ma_error(fn()=>mensajes_eliminar($p,0,0,$admin),InvalidArgumentException::class);
ma_error(fn()=>mensajes_eliminar($p,3,-1,$admin),InvalidArgumentException::class);
mensajes_cambiar_estado($p,3,'en_seguimiento',0,$editor);
ma_error(fn()=>mensajes_eliminar($p,3,0,$admin),DomainException::class);
ma_check(mensajes_obtener($p,3,$admin)!==null,'revisión obsoleta conserva mensaje');
mensajes_eliminar($p,3,1,$admin);ma_check(mensajes_obtener($p,3,$admin)===null,'Administrador elimina con revisión actual');
ma_error(fn()=>mensajes_eliminar($p,3,1,$admin),OutOfBoundsException::class);
$p->beginTransaction();ma_error(fn()=>mensajes_eliminar($p,4,0,$admin),RuntimeException::class);ma_check($p->inTransaction(),'eliminar respeta transacción ajena');$p->rollBack();
foreach(['read','operation','operation_rollback','commit_false','commit_throw','commit_uncertain']as$fault){
 $x=new MessagesPDO();$x->exec("INSERT INTO mensajes_contacto(id,nombre_completo)VALUES(1,'Temporal')");$x->fault=$fault;
 ma_error(fn()=>mensajes_eliminar($x,1,0,$admin),RuntimeException::class);
 ma_check($x->queries===($fault==='read'?1:2),'sin consultas posteriores a fallo de eliminación');
 $x->fault='';if($x->inTransaction())$x->rollBack();
 ma_check(($x->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn()==1)===($fault!=='commit_uncertain'),'eliminación fallida recuperada o commit incierto sin falso éxito');
}

// Matriz completa con ambos roles, sin conexiones ni escrituras municipales.
foreach([$admin,$editor]as$actor)foreach(['nuevo','en_seguimiento','atendido']as$from)foreach(['nuevo','en_seguimiento','atendido']as$to){
 $x=new MessagesPDO();$seed=$x->prepare('INSERT INTO mensajes_contacto(id,estado,revision,atendido_por,atendido_at)VALUES(1,?,7,?,?)');$seed->execute([$from,$from==='atendido'?1:null,$from==='atendido'?'2026-10-01 12:00:00':null]);
 $before=mensajes_obtener($x,1,$actor);$allowed=$from===$to||$from==='nuevo'||($from==='en_seguimiento'&&$to==='atendido');
 ma_check(in_array($to,mensajes_estados_permitidos($from),true)===$allowed,'opciones coinciden con transición '.$from.' -> '.$to);
 if(!$allowed){ma_error(fn()=>mensajes_cambiar_estado($x,1,$to,7,$actor),DomainException::class);ma_check(mensajes_obtener($x,1,$actor)===$before&&$x->updates===0,'transición manipulada no escribe');}
 else{$changed=mensajes_cambiar_estado($x,1,$to,7,$actor);$after=mensajes_obtener($x,1,$actor);ma_check($changed===($from!==$to)&&$after['estado']===$to,'transición permitida '.$actor['rol']);
 if(!$changed)ma_check($before===$after&&$x->updates===0,'no-op conserva fechas responsable y revisión');
 else ma_check($after['revision']===8&&$after['atendido_por']===($to==='atendido'?$actor['id']:null)&&($after['atendido_at']!==null)===($to==='atendido'),'atención y revisión coherentes');}
 ma_check((int)$x->query("SELECT COUNT(*) FROM mensajes_contacto WHERE estado='nuevo'")->fetchColumn()===($allowed?$to==='nuevo':$from==='nuevo')*1,'solo Nuevo cuenta como nuevo');
}
echo 'TOTAL '.$count.' comprobaciones'.PHP_EOL;
