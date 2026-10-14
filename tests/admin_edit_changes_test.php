<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/admin/includes/edit_changes.php';
function assert_edit(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException('FALLO: ' . $label);
    echo 'OK: ', $label, PHP_EOL;
}
assert_edit(admin_edicion_sin_cambios(['resumen'=>null,'orden'=>2,'contenido'=>"A\nB"], ['resumen'=>'','orden'=>'2','contenido'=>" A\r\nB "]), 'normalización null, texto, fin de línea y entero');
assert_edit(admin_edicion_sin_cambios(['secciones'=>['inicio','omm']], ['secciones'=>['omm','inicio','inicio']]), 'asignaciones como conjunto');
assert_edit(!admin_edicion_sin_cambios(['titulo'=>'Título'], ['titulo'=>'Otro']), 'cambio de título');
assert_edit(!admin_edicion_sin_cambios(['visible'=>1], ['visible'=>'0']), 'cambio de casilla');
$records = [
    'proyectos'=>['id'=>1,'titulo'=>'Registro','slug'=>'registro','resumen'=>null,'descripcion'=>"Texto\nsegundo",'ubicacion'=>null,'fecha_inicio'=>null,'fecha_finalizacion'=>null,'orden'=>0],
    'programas'=>['id'=>1,'titulo'=>'Registro','slug'=>'registro','resumen'=>null,'descripcion'=>"Texto\nsegundo",'orden'=>0],
    'noticias'=>['id'=>1,'titulo'=>'Registro','slug'=>'registro','resumen'=>null,'contenido'=>"Texto\nsegundo",'fecha_publicacion'=>'2026-10-14 12:20:37','orden'=>0],
    'publicaciones_facebook'=>['id'=>1,'url_publicacion'=>'https://www.facebook.com/Alcaldia/posts/123456','titulo_descripcion'=>null,'visible'=>1,'orden'=>0],
];
$runner = <<<'PHP'
namespace EditControllerTest;
use PDO; use PDOStatement; use Throwable; use RuntimeException; use DateTimeImmutable; use PDOException;
$root=$argv[1];$module=$argv[2];$record=json_decode($argv[3],true);$post=json_decode($argv[4],true);
require_once $root.'/admin/includes/edit_changes.php';
require_once $root.'/includes/facebook_urls.php';
function admin_sesion_consumir(string $key): mixed {return null;}
function admin_sesion_guardar(string $key,mixed $message): void {$GLOBALS['message']=$message;}
function facebook_url_resolver(string $url): string {throw new RuntimeException('El enlace intacto no debe resolverse por red.');}
class TestDatabase extends PDO {
    public int $writes=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(preg_match('/^(UPDATE|INSERT|DELETE) /',$query))$this->writes++;
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}
$pdo=new TestDatabase('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$fields=[];
foreach(array_keys($record) as $key)$fields[]=$key.' '.(in_array($key,['id','orden','visible'],true)?'INTEGER':'TEXT');
$pdo->exec('CREATE TABLE '.$module.' ('.implode(',',$fields).",updated_at TEXT DEFAULT 'original')");
$pdo->exec('CREATE TRIGGER touch AFTER UPDATE ON '.$module.' BEGIN UPDATE '.$module." SET updated_at='changed' WHERE id=NEW.id; END");
$insert=$pdo->prepare('INSERT INTO '.$module.' ('.implode(',',array_keys($record)).') VALUES ('.implode(',',array_fill(0,count($record),'?')).')');$insert->execute(array_values($record));
$pdo->exec('CREATE TABLE archivos (id INTEGER,nombre_original TEXT,ruta TEXT,nombre_almacenado TEXT,mime_type TEXT,tamano_bytes INTEGER)');
foreach(['proyectos'=>'proyecto_id','programas'=>'programa_id','noticias'=>'noticia_id'] as $table=>$owner)$pdo->exec('CREATE TABLE archivos_'.$table.' ('.$owner.' INTEGER,archivo_id INTEGER,es_principal INTEGER,orden INTEGER)');
$pdo->exec('CREATE TABLE publicaciones_facebook_secciones (publicacion_facebook_id INTEGER,seccion TEXT)');
$pdo->exec("INSERT INTO publicaciones_facebook_secciones VALUES (1,'inicio'),(1,'noticias'),(1,'omm')");
$pdo->writes=0;
$_SERVER['REQUEST_METHOD']='POST';$_GET=['id'=>'1'];$_POST=$post;$_SESSION=['admin_csrf_token'=>'token'];
$auth=file_get_contents($root.'/admin/includes/auth.php');$csrf=substr($auth,strpos($auth,'function admin_validar_csrf('));$csrf=substr($csrf,0,strpos($csrf,'function admin_escapar('));eval('namespace EditControllerTest; '.$csrf);
$common=file_get_contents($root.'/admin/'.$module.'/includes/common.php');$common=substr($common,strpos($common,'function '));eval('namespace EditControllerTest; use PDO; use RuntimeException; use Throwable; use DateTimeImmutable; use PDOException; '.$common);
$source=file_get_contents($root.'/admin/'.$module.'/editar.php');
$source=preg_replace('/^require_once .*;\R/m','',$source);
$source=substr($source,strpos($source,'$'.(['proyectos'=>'projectId','programas'=>'programId','noticias'=>'newsId','publicaciones_facebook'=>'publicationId'][$module])));
$source=substr($source,0,strpos($source,'$pageTitle ='));
register_shutdown_function(function()use($pdo,$module){echo json_encode(['message'=>$GLOBALS['message']??null,'status'=>http_response_code(),'writes'=>$pdo->writes,'record'=>$pdo->query('SELECT * FROM '.$module)->fetch(),'errors'=>$GLOBALS['errors']??[],'sections'=>$pdo->query('SELECT seccion FROM publicaciones_facebook_secciones ORDER BY seccion')->fetchAll(PDO::FETCH_COLUMN)]);});
eval('namespace EditControllerTest; use PDO; use RuntimeException; use Throwable; use DateTimeImmutable; use PDOException; '.$source);
PHP;
foreach ($records as $module => $record) {
    $post=$record; unset($post['id'],$post['slug']);
    foreach ($post as &$value) $value=$value===null?'':(string)$value;
    unset($value);
    $post['csrf_token']='token';
    if($module==='noticias')$post['fecha_publicacion']='2026-10-14T12:20';
    if($module==='publicaciones_facebook')$post['secciones']=['omm','noticias','inicio'];
    $cases=['igual'=>$post,'orden'=>array_replace($post,['orden'=>'2']),'titulo'=>array_replace($post,[$module==='publicaciones_facebook'?'titulo_descripcion':'titulo'=>'Cambio']), 'csrf'=>array_replace($post,['csrf_token'=>'incorrecto'])];
    $cases['validacion']=array_replace($post,[$module==='publicaciones_facebook'?'url_publicacion':'titulo'=>'']);
    if($module==='publicaciones_facebook'){
        $cases['visible']=array_replace($post,['visible'=>'0']);
        $cases['secciones']=array_replace($post,['secciones'=>['omm']]);
    }
    foreach ($cases as $case=>$input) {
        $process=proc_open([PHP_BINARY,'-r',$runner,dirname(__DIR__),$module,json_encode($record),json_encode($input)],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Fallo al iniciar prueba');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $jsonStart=strpos($output, '{"message"');
        $result=$jsonStart===false?null:json_decode(substr($output,$jsonStart),true);
        assert_edit($exit===0&&$error===''&&is_array($result),$module.' ejecución aislada '.$case.' '.$error);
        if($case==='csrf')assert_edit($result['status']===400&&$result['writes']===0,$module.' CSRF rechazado antes de escribir');
        elseif($case==='validacion')assert_edit($result['message']===null&&$result['writes']===0&&$result['errors']!==[],$module.' conserva errores de validación');
        elseif($case==='igual')assert_edit($result['message']==='No se detectaron cambios.'&&$result['writes']===0&&$result['record']['updated_at']==='original',$module.' no-op sin UPDATE ni updated_at');
        else {
            assert_edit(str_contains($result['message']??'','actualizó correctamente')&&$result['writes']>0,$module.' cambio real '.$case);
            if($module==='noticias')assert_edit($result['record']['fecha_publicacion']===$record['fecha_publicacion'],'noticia conserva segundos si la fecha no cambió');
            if($module==='publicaciones_facebook'&&$case!=='secciones')assert_edit($result['writes']===1,'Facebook no reescribe asignaciones intactas');
            if($case==='secciones')assert_edit($result['record']['updated_at']==='original'&&$result['sections']===['omm'],'Facebook cambia solo asignaciones');
        }
    }
    $common=file_get_contents(dirname(__DIR__).'/admin/'.$module.'/includes/common.php');
    assert_edit(str_contains($common,"['Administrador', 'Editor']")&&str_contains($common,'http_response_code(403)'),$module.' conserva autorización del servidor');
}
