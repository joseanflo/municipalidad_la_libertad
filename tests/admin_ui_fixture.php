<?php
declare(strict_types=1);
// CLI-only view fixture. Original controllers, in-memory SQLite, synthetic sessions.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$case = json_decode($argv[1] ?? '{}', true, 32, JSON_THROW_ON_ERROR);
$route = $case['route'] ?? 'index.php';
$allowed = ['index.php','login.php','logout.php','mensajes/index.php','mensajes/ver.php','mensajes/eliminar.php',
    'usuarios/index.php','usuarios/crear.php','usuarios/editar.php','usuarios/contrasena.php','usuarios/estado.php'];
foreach (['proyectos','programas','noticias','publicaciones_facebook','documentos','tramites'] as $module)
    foreach (['index','crear','editar'] as $view) $allowed[] = "$module/$view.php";
if (!in_array($route, $allowed, true) || !in_array($case['role'] ?? '', ['Administrador','Editor'], true)) throw new RuntimeException('Invalid UI fixture');
$root = dirname(__DIR__); $temp = sys_get_temp_dir().'/admin-ui-'.bin2hex(random_bytes(10));
$files=[]; $dirs=[]; $hashes=[]; $started=false;
$mkdir = static function(string $p) use (&$dirs): void { if (!mkdir($p,0700)) throw new RuntimeException('mkdir'); $dirs[]=$p; };
$write = static function(string $p,string $s) use (&$files): void { $h=fopen($p,'x+b'); if(!$h)throw new RuntimeException('collision');$files[]=$p;try{if(fwrite($h,$s)!==strlen($s))throw new RuntimeException('write');}finally{fclose($h);} };
register_shutdown_function(static function() use (&$files,&$dirs,&$started,&$hashes,$temp): void {
    $html=$started?ob_get_clean():''; if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    // Only known generated files plus PHP session files in this unique owned directory.
    foreach(glob($temp.'/sessions/sess_*')?:[] as $p) if(is_file($p)&&!is_link($p))$files[]=$p;
    $clean=true;foreach(array_reverse(array_unique($files))as$p)if(is_file($p)&&!unlink($p))$clean=false;
    foreach(array_reverse($dirs)as$p)if(!rmdir($p))$clean=false;
    echo json_encode(['status'=>http_response_code()?:200,'html'=>$html,'fatal'=>error_get_last(),'clean'=>$clean,'hashes'=>$hashes,
        'authenticated'=>isset($_SESSION['admin_user_id']), 'logoutNotice'=>($_SESSION['admin_logout_aviso']??false)===true],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
});
$mkdir($temp);
$copyTree = function(string $src,string $dst) use (&$copyTree,$mkdir,$write,&$hashes,$root): void {
    $mkdir($dst);foreach(new DirectoryIterator($src)as$f){if($f->isDot())continue;if($f->isLink())throw new RuntimeException('link');
        if($f->isDir())$copyTree($f->getPathname(),$dst.'/'.$f->getFilename());
        elseif($f->getExtension()==='php'){ $write($dst.'/'.$f->getFilename(),file_get_contents($f->getPathname()));$hash=hash_file('sha256',$f->getPathname());if(hash_file('sha256',$dst.'/'.$f->getFilename())!==$hash)throw new RuntimeException('snapshot');$hashes[substr($f->getPathname(),strlen($root)+1)]=$hash; }
    }
};
$copyTree($root.'/admin',$temp.'/admin');$copyTree($root.'/includes',$temp.'/includes');$mkdir($temp.'/config');$mkdir($temp.'/sessions');
$write($temp.'/config/database.php','<?php function obtener_conexion(): PDO { global $fixture; return $fixture; }');
class AdminUiPDO extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false {return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
}
$fixture=new AdminUiPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$fixture->sqliteCreateFunction('CONCAT',static fn(...$v)=>implode('',$v));
$fixture->sqliteCreateFunction('DATE_FORMAT',static fn($v,$f)=>$v,2);
$schema=file_get_contents($root.'/database/schema.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\) ENGINE=/s',$schema,$tables,PREG_SET_ORDER);
$definitions=[];
foreach($tables as$table){$cols=[];foreach(explode("\n",$table[2])as$line)if(preg_match('/^\s+(\w+) (BIGINT|INT|TINYINT|VARCHAR|CHAR|TEXT|LONGTEXT|DATETIME|DATE)\b/',$line,$m))$cols[$m[1]]=in_array($m[2],['BIGINT','INT','TINYINT'],true)?'INTEGER':'TEXT';
    $definitions[$table[1]]=$cols;$fixture->exec('CREATE TABLE '.$table[1].' ('.implode(',',array_map(static fn($k,$v)=>$k.' '.$v.($k==='id'?' PRIMARY KEY':''),array_keys($cols),$cols)).')');
}
$fixture->exec("INSERT INTO roles(id,nombre)VALUES(1,'Administrador'),(2,'Editor')");
$syntheticHash=password_hash('Synthetic-only-password-2026',PASSWORD_DEFAULT);
foreach($definitions as$table=>$cols){if($table==='roles')continue;
    for($i=1;$i<=25;$i++){
        $row=[];foreach($cols as$key=>$type){$row[$key]=$type==='INTEGER'?0:'Texto sintético '.$i;}
        foreach(['id','archivo_id','proyecto_id','programa_id','noticia_id','publicacion_facebook_id']as$key)if(isset($cols[$key]))$row[$key]=$i;
        foreach(['autor_id','usuario_id','creador_id','atendido_por']as$key)if(isset($cols[$key]))$row[$key]=1;
        foreach(['created_at','updated_at','fecha_recepcion','fecha_publicacion','fecha_inicio','ultimo_acceso']as$key)if(isset($cols[$key]))$row[$key]='2026-10-01 09:30:00';
        foreach(['fecha_finalizacion','publicado_at','atendido_at','envio_hash']as$key)if(isset($cols[$key]))$row[$key]=null;
        foreach(['titulo','asunto','nombre_completo','nombre']as$key)if(isset($cols[$key]))$row[$key]='TEMPORAL SINTÉTICO '.$i;
        foreach(['descripcion','contenido','mensaje','requisitos','procedimiento']as$key)if(isset($cols[$key]))$row[$key]="Contenido sintético de revisión.\nSegunda línea ".str_repeat('palabra',30);
        if(isset($cols['correo']))$row['correo']='persona'.$i.'@example.invalid';
        if(isset($cols['visible']))$row['visible']=$i%2;
        if(isset($cols['estado']))$row['estado']=$table==='usuarios'?'activo':($table==='mensajes_contacto'?['nuevo','en_seguimiento','atendido'][$i%3]:($table==='publicaciones_facebook'?'activa':'borrador'));
        if(isset($cols['rol_id']))$row['rol_id']=$i===1?1:2;
        if(isset($cols['password_hash']))$row['password_hash']=$syntheticHash;
        if(isset($cols['slug']))$row['slug']='sintetico-'.$i;
        if(isset($cols['categoria']))$row['categoria']=$table==='archivos'?'documentos':'Actas';
        if(isset($cols['ruta']))$row['ruta']='private/documentos/'.str_pad((string)$i,32,'0',STR_PAD_LEFT).'.pdf';
        if(isset($cols['nombre_original']))$row['nombre_original']='Sintético.pdf';
        if(isset($cols['nombre_almacenado']))$row['nombre_almacenado']=str_pad((string)$i,32,'0',STR_PAD_LEFT).'.pdf';
        if(isset($cols['mime_type']))$row['mime_type']='application/pdf';
        if(isset($cols['tamano_bytes']))$row['tamano_bytes']=1024;
        if(isset($cols['url_publicacion']))$row['url_publicacion']='https://www.facebook.com/example/posts/'.$i;
        if(isset($cols['seccion']))$row['seccion']='omm';
        $s=$fixture->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')');$s->execute(array_values($row));
    }
}
$mkdir($temp.'/uploads');
foreach(['proyectos'=>'proyecto','programas'=>'programa','noticias'=>'noticia'] as $module=>$singular){
    $mkdir($temp.'/uploads/'.$module);$name=str_repeat('a',32).'.png';$path='uploads/'.$module.'/'.$name;
    $write($temp.'/'.$path,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII='));
    $s=$fixture->prepare('INSERT INTO archivos(id,nombre_original,nombre_almacenado,ruta,mime_type,tamano_bytes) VALUES(?,?,?,?,?,?)');
    $s->execute([100+count($files),'Imagen sintética.png',$name,$path,'image/png',68]);$id=(int)$fixture->lastInsertId();
    $s=$fixture->prepare('INSERT INTO archivos_'.$module.' VALUES(?,?,?,?)');$s->execute([$id,2,1,0]);
}
if($case['empty']??false)foreach(['proyectos','programas','noticias','publicaciones_facebook','documentos','tramites','mensajes_contacto']as$table)$fixture->exec('DELETE FROM '.$table);
if($case['inactive']??false)$fixture->exec("UPDATE usuarios SET estado='inactivo' WHERE id=3");
ini_set('session.save_path',$temp.'/sessions');ini_set('display_errors','1');error_reporting(E_ALL);
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']='/admin/'.$route;$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_GET=['id'=>(string)($case['id']??2),'revision'=>'0']; if($case['empty']??false)$_GET=['q'=>'SIN_COINCIDENCIA_SINTETICA'];
require $temp.'/admin/includes/auth.php';
if($route!=='login.php')$_SESSION=admin_auth_sesion_nueva($case['role']==='Administrador'?1:2,'0',time());
if(isset($case['logout_case'])){
    $mode=$case['logout_case'];
    if($route==='logout.php'){
        $_SERVER['REQUEST_METHOD']=$mode==='get'?'GET':'POST';
        $_POST=['csrf_token'=>$mode==='csrf'?'invalid':admin_token_csrf()];
        if(in_array($mode,['confirm','expired','anonymous','bad_confirmation'],true))$_POST['confirmacion']=$mode==='bad_confirmation'?'no':'si';
        if($mode==='expired')$_SESSION['admin_last_human_at']=time()-1800;
        if($mode==='anonymous')unset($_SESSION['admin_user_id']);
    }
    if($route==='login.php' && $mode==='notice')$_SESSION['admin_logout_aviso']=true;
    if($route==='index.php' && $mode==='anonymous')$_SESSION=[];
}
if($case['validation_error']??false){
    if($route!=='proyectos/crear.php')throw new RuntimeException('Unsupported invalid-form fixture');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['csrf_token'=>admin_token_csrf(),'titulo'=>'','orden'=>'-1'];
}
if($route==='mensajes/ver.php')$_SESSION['mensajes_aviso']='Aviso sintético: estado actualizado para revisión visual.';
$started=true;ob_start();require $temp.'/admin/'.$route;
