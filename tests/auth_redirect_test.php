<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
$source=file_get_contents($root.'/admin/includes/auth.php');
$function=substr($source,strpos($source,'function admin_exigir_usuario('));
$function=substr($function,0,strrpos($function,'admin_iniciar_sesion();'));
$routes=['admin/index.php'=>''];
foreach(['proyectos','programas','noticias','documentos','publicaciones_facebook'] as $module){
    $common=file_get_contents($root.'/admin/'.$module.'/includes/common.php');
    if(preg_match('/\$adminBasePath\s*=\s*\x27([^\x27]*)\x27/', $common,$match)!==1)throw new RuntimeException('Falta ruta base del módulo');
    $routes['admin/'.$module.'/editar.php']=$match[1];
}
$runner= <<<'PHP'
namespace AuthRedirectTest;
use PDO; use Throwable;
$payload=json_decode($argv[1],true);$GLOBALS['adminBasePath']=$payload['base'];
$_GET=['next'=>'https://external.invalid','redirect'=>'//external.invalid'];
$_SESSION=['admin_user_id'=>in_array($payload['case'],['missing','bad_id'],true)?($payload['case']==='bad_id'?'1':null):1];
$destroyed=false;$closed=false;$tokenChecked=false;$location=null;
function admin_iniciar_sesion():void {}
function admin_destruir_sesion():void {$GLOBALS['destroyed']=true;$_SESSION=[];}
function admin_token_csrf():string {$GLOBALS['tokenChecked']=true;return 'isolated-token';}
function admin_cerrar_sesion():void {$GLOBALS['closed']=true;}
function header(string $value,bool $replace=true,int $code=0):void {$GLOBALS['location']=$value;if($code)http_response_code($code);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE roles(id INTEGER,nombre TEXT);CREATE TABLE usuarios(id INTEGER,nombre TEXT,correo TEXT,rol_id INTEGER,estado TEXT)');
$role=$payload['case']==='active_editor'?'Editor':'Administrador';
$pdo->prepare('INSERT INTO roles VALUES (1,?)')->execute([$role]);
if($payload['case']!=='deleted')$pdo->prepare('INSERT INTO usuarios VALUES (1,?,?,1,?)')->execute(['Fixture','fixture@example.invalid',$payload['case']==='inactive'?'inactivo':'activo']);
if($payload['case']==='db_error')$pdo->exec('DROP TABLE usuarios');
register_shutdown_function(function(){echo json_encode(['status'=>http_response_code(),'location'=>$GLOBALS['location'],'destroyed'=>$GLOBALS['destroyed'],'closed'=>$GLOBALS['closed'],'token'=>$GLOBALS['tokenChecked'],'session'=>$_SESSION,'user'=>$GLOBALS['user']??null]);});
eval('namespace AuthRedirectTest; use PDO; use Throwable; '.$payload['source']);
$user=admin_exigir_usuario($pdo);
PHP;
foreach($routes as $route=>$base)foreach(['missing','bad_id','inactive','deleted','active_admin','active_editor','db_error'] as $case){
    $payload=json_encode(['base'=>$base,'case'=>$case,'source'=>$function],JSON_THROW_ON_ERROR);
    $process=proc_open([PHP_BINARY,'-r',$runner,$payload],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('No se pudo iniciar la prueba');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    $start=strpos($output,'{"status"');$result=$start===false?null:json_decode(substr($output,$start),true);
    $valid=$exit===0&&$error===''&&is_array($result);
    if(str_starts_with($case,'active_'))$valid=$valid&&$result['location']===null&&$result['closed']&&$result['token']&&$result['user']['rol']===($case==='active_editor'?'Editor':'Administrador');
    elseif($case==='db_error')$valid=$valid&&$result['status']===503&&$result['location']===null&&!str_contains($output,'SQLSTATE');
    else $valid=$valid&&$result['status']===303&&$result['location']==='Location: '.$base.'login.php'
        &&$result['destroyed']===in_array($case,['inactive','deleted'],true)
        &&(!in_array($case,['inactive','deleted'],true)||$result['session']===[]);
    if(!$valid)throw new RuntimeException('FALLO: '.$route.' '.$case.' '.$error);
    echo 'OK: ',$route,' ',$case,PHP_EOL;
}
