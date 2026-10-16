<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Ejecuta el código de los controladores, con PDO/SQLite y frontera física simulada.
// No carga la conexión municipal ni escribe imágenes en el repositorio real.
$runner = <<<'PHP'
namespace LegacyRecoveryTest;
use PDO; use PDOStatement; use PDOException; use RuntimeException; use Throwable;
$root=$argv[1];$module=$argv[2];$action=$argv[3];$fault=$argv[4];$role=$argv[5];
require $root.'/admin/includes/edit_changes.php';
class LegacyPDO extends PDO {
    public bool $failed=false,$statusFailed=false;
    public int $rollbacks=0,$commits=0,$writes=0,$afterFailure=0,$begins=0;
    public function __construct(public string $fault) {
        parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    }
    public function beginTransaction():bool {
        $this->begins++;
        if($this->fault==='begin_false'){ $this->failed=true;return false; }
        if($this->fault==='begin_exception'){ $this->failed=true;throw new RuntimeException('INTERNAL begin'); }
        return parent::beginTransaction();
    }
    public function inTransaction():bool {
        if($this->statusFailed||($this->failed&&$this->fault==='operation_status_exception'))throw new RuntimeException('INTERNAL status');
        return parent::inTransaction();
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if(preg_match('/^(UPDATE|DELETE|INSERT) /',$sql)) {
            $this->writes++;
            if($this->failed)$this->afterFailure++;
            if(str_starts_with($this->fault,'operation_')||$this->fault==='duplicate') {
                $this->failed=true;
                if($this->fault==='operation_without_transaction')parent::rollBack();
                $e=new PDOException('INTERNAL SQL /private/path');
                if($this->fault==='duplicate')$e->errorInfo=['23000',1062,'uk_publicaciones_facebook_url'];
                throw $e;
            }
        }
        return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);
    }
    public function commit():bool {
        $this->commits++;
        if(str_starts_with($this->fault,'commit_')) {
            $this->failed=true;
            if($this->fault==='commit_false')return false;
            if($this->fault==='commit_without_transaction')parent::commit();
            throw new RuntimeException('INTERNAL commit');
        }
        return parent::commit();
    }
    public function rollBack():bool {
        $this->rollbacks++;
        if(in_array($this->fault,['operation_rollback_exception','commit_rollback_exception','missing_rollback_exception'],true))throw new RuntimeException('INTERNAL rollback');
        if($this->fault==='operation_rollback_false')return false;
        if($this->fault==='operation_still_active')return true;
        $ok=parent::rollBack();
        if($this->fault==='operation_status_after')$this->statusFailed=true;
        return $ok;
    }
    public function snapshot(string $table):array {
        return parent::query('SELECT id,visible FROM '.$table.' ORDER BY id')->fetchAll();
    }
}
$pdo=new LegacyPDO($fault);
$pdo->exec('CREATE TABLE '.$module.' (id INTEGER PRIMARY KEY,visible INTEGER,usuario_id INTEGER,url_publicacion TEXT,titulo_descripcion TEXT,orden INTEGER)');
$pdo->exec('INSERT INTO '.$module.' (id,visible) VALUES(1,1)');
$pdo->exec('CREATE TABLE publicaciones_facebook_secciones(publicacion_facebook_id INTEGER,seccion TEXT)');
foreach(['proyectos'=>'proyecto_id','programas'=>'programa_id','noticias'=>'noticia_id'] as $m=>$owner){
    $pdo->exec('CREATE TABLE archivos_'.$m.' ('.$owner.' INTEGER,archivo_id INTEGER)');
    $pdo->exec('INSERT INTO archivos_'.$m.' VALUES(1,10),(1,20)');
}
$events=[];$redirectMessage=null;$user=['id'=>1,'rol'=>$role];
function admin_validar_csrf(mixed $token):bool{return $token==='valid';}
function audit_redirect(string $text):never{$GLOBALS['redirectMessage']=$text;http_response_code(303);exit;}
function admin_archivos_preparar_limpieza(PDO $p,int $id):array {
    $GLOBALS['events'][]='stage:'.$id;
    if($id===20&&in_array($GLOBALS['fault'],['cleanup_operation','restore_false','restore_exception'],true)) {
        $p->failed=true;throw new RuntimeException('INTERNAL staging');
    }
    return ['estado'=>'eliminado','id'=>$id];
}
function admin_archivos_finalizar_limpieza(array $c,bool $restore=false):bool {
    $GLOBALS['events'][]=($restore?'restore:':'delete:').$c['id'];
    if($restore&&$GLOBALS['fault']==='restore_exception')throw new RuntimeException('INTERNAL physical');
    return !$restore||$GLOBALS['fault']!=='restore_false';
}
foreach(['proyectos','programas','noticias','publicaciones_facebook'] as $m)eval('namespace LegacyRecoveryTest; function '.$m.'_redirigir_con_mensaje(string $m):never{audit_redirect($m);}');
foreach(['proyectos','programas'] as $m)eval('namespace LegacyRecoveryTest; function '.$m.'_archivo_preparar_limpieza(\PDO $p,int $id):array{return admin_archivos_preparar_limpieza($p,$id);} function '.$m.'_archivo_finalizar_limpieza(array $c,bool $r=false):bool{return admin_archivos_finalizar_limpieza($c,$r);}');
function publicaciones_facebook_validar_datos(array $input):array{return [$input,[]];}
function facebook_url_resolver(string $url):string{return $url;}
function facebook_url_ya_registrada(PDO $p,string $a,string $b):bool{return false;}
function publicaciones_facebook_es_conflicto_url(Throwable $e):bool{return $e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062;}
$_SERVER['REQUEST_METHOD']='POST';http_response_code(200);
$_POST=['accion'=>$action,'id'=>str_starts_with($fault,'missing')?'99':'1','csrf_token'=>$fault==='csrf'?'bad':'valid',
    'url_publicacion'=>'https://www.facebook.com/municipal/posts/123','titulo_descripcion'=>'Prueba aislada','orden'=>'0','visible'=>'1','secciones'=>['inicio','omm']];
$path=$root.'/admin/'.$module.'/'.($action==='crear'?'crear':'index').'.php';
$source=file_get_contents($path);
$source=preg_replace('/^<\?php\s*declare\(strict_types=1\);/','',$source);
$source=preg_replace('/^require_once .*;\R/m','',$source);
$end=strpos($source,$action==='crear'?'$pageTitle =':"\ntry {\n    \$statement = \$pdo->query(");
if($end===false)throw new RuntimeException('Controlador no reconocido');
$source=substr($source,0,$end);
$errors=[];
register_shutdown_function(function()use($pdo,$module){
    $body=ob_get_clean();
    echo json_encode(['status'=>http_response_code(),'message'=>$GLOBALS['redirectMessage'],'body'=>$body,'errors'=>$GLOBALS['errors'],
        'rollbacks'=>$pdo->rollbacks,'commits'=>$pdo->commits,'begins'=>$pdo->begins,'writes'=>$pdo->writes,'after_failure'=>$pdo->afterFailure,
        'rows'=>$pdo->snapshot($module),'events'=>$GLOBALS['events'],'fatal'=>error_get_last()]);
});
ob_start();
eval('namespace LegacyRecoveryTest; use PDO; use RuntimeException; use Throwable; use PDOException; '.$source);
PHP;

$count=0;
function legacy_check(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException($label);$count++;}
$faults=['none','operation_exception','operation_rollback_exception','operation_rollback_false','operation_without_transaction',
    'operation_status_exception','operation_status_after','operation_still_active','commit_exception','commit_false',
    'commit_rollback_exception','commit_without_transaction','begin_false','begin_exception','missing','missing_rollback_exception','csrf'];
foreach(['proyectos','programas','noticias','publicaciones_facebook'] as $module) {
    $actions=['cambiar_visibilidad','eliminar'];if($module==='publicaciones_facebook')$actions[]='crear';
    foreach($actions as $action)foreach(['Administrador','Editor'] as $role){
        $cases=$faults;
        if($action==='eliminar'&&$module!=='publicaciones_facebook')$cases=array_merge($cases,['cleanup_operation','restore_false','restore_exception']);
        if($action==='crear')$cases=array_merge(array_diff($cases,['missing','missing_rollback_exception']),['duplicate']);
        foreach($cases as $fault){
            $proc=proc_open([PHP_BINARY,'-r',$runner,dirname(__DIR__),$module,$action,$fault,$role],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
            if(!is_resource($proc))throw new RuntimeException('No se pudo iniciar la prueba');
            fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
            $r=json_decode($out,true);$label="$module $action $role $fault";
            legacy_check($exit===0&&$err===''&&is_array($r)&&$r['fatal']===null,$label.' excepción sin controlar: '.$err);
            legacy_check(!str_contains($out,'INTERNAL')&&!str_contains($out,'/private/path'),$label.' expone detalles');
            legacy_check($r['after_failure']===0&&$r['rollbacks']<=1,$label.' repite recuperación/escrituras');
            if($role==='Editor'&&$action==='eliminar'){
                legacy_check($r['status']===403&&$r['begins']===0&&$r['events']===[],$label.' permisos');continue;
            }
            if($fault==='csrf') {legacy_check($r['status']===400&&$r['begins']===0,$label.' CSRF');continue;}
            if($fault==='none'){
                legacy_check($r['commits']===1&&$r['rollbacks']===0&&$r['status']===303,$label.' éxito');
                legacy_check($action==='eliminar'?$r['rows']===[]:($action==='crear'?count($r['rows'])===2:$r['rows'][0]['visible']===0),$label.' persistencia');
            }elseif(in_array($fault,['operation_exception','commit_exception','commit_false','cleanup_operation','duplicate','missing'],true)){
                legacy_check($r['rollbacks']===1&&$r['rows']===[['id'=>1,'visible'=>1]],$label.' rollback no conserva datos');
                legacy_check($r['status']!==503,$label.' error recuperado');
                if($fault==='cleanup_operation')legacy_check(in_array('restore:10',$r['events'],true),$label.' no restaura cuarentena');
                if($fault==='duplicate')legacy_check(isset($r['errors']['url_publicacion']),$label.' duplicado');
            }else{
                legacy_check($r['status']===503&&$r['message']===null,$label.' recuperación incierta');
                if(!str_starts_with($fault,'restore_')){
                    legacy_check(!str_contains($r['body'],'revertida'),$label.' falso rollback');
                    legacy_check(array_filter($r['events'],fn($e)=>str_starts_with($e,'restore:')||str_starts_with($e,'delete:'))===[],$label.' toca archivos sin recuperación');
                }
            }
        }
    }
}
echo 'TOTAL '.$count.' comprobaciones de controladores antiguos, solo SQLite y frontera física simulada'.PHP_EOL;
