<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/admin/includes/auth_policy.php';
require_once dirname(__DIR__).'/admin/includes/login_security.php';
$checks=0;function as_check(bool $ok,string $label):void{global$checks;if(!$ok)throw new RuntimeException($label);$checks++;echo 'OK '.$label.PHP_EOL;}
function as_error(callable $f):void{try{$f();}catch(Throwable){as_check(true,'rechazo seguro');return;}throw new RuntimeException('Faltó rechazo');}
$s=admin_auth_sesion_nueva(1,0,100000);
as_check($s['admin_auth_version']==='0'&&admin_auth_tiempo_valido($s,100000),'sesión nueva con versión');
as_check(admin_auth_tiempo_valido($s,101799),'antes de límite inactivo');
as_check(!admin_auth_tiempo_valido($s,101800),'límite inactividad exacto');
$s['admin_last_human_at']=143199;as_check(admin_auth_tiempo_valido($s,143199),'antes de límite absoluto');
$s['admin_last_human_at']=143200;as_check(!admin_auth_tiempo_valido($s,143200),'límite absoluto exacto aunque haya actividad');
foreach([[],['admin_user_id'=>1],array_replace($s,['admin_started_at'=>200000]),array_replace($s,['admin_auth_version'=>[]])]as$bad)as_check(!admin_auth_tiempo_valido($bad,143200),'sesión antigua/manipulada rechazada');
foreach([null,-1,[],true,'01','-1','x','18446744073709551616']as$v)as_check(admin_auth_version($v)===null,'versión inválida');
as_check(admin_auth_version('18446744073709551615')==='18446744073709551615','versión BIGINT sin conversión imprecisa');
as_error(fn()=>admin_auth_sesion_nueva(0,0,1000));
$dir=sys_get_temp_dir().'/auth-security-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    for($i=0;$i<8;$i++)as_check(is_string(admin_login_estado($dir,'192.0.2.1','persona@example.invalid',1000)),'reserva previa');
    as_check(admin_login_estado($dir,'192.0.2.1','persona@example.invalid',1001)===null,'pareja limitada');
    as_check(is_string(admin_login_estado($dir,'192.0.2.2','persona@example.invalid',1001)),'otra IP accede a misma cuenta');
    as_check(is_string(admin_login_estado($dir,'192.0.2.1','otra@example.invalid',1001)),'otro correo independiente');
    as_check(is_string(admin_login_estado($dir,'192.0.2.1','persona@example.invalid',1900)),'recuperación automática en 15 minutos');
    $raw=file_get_contents($dir.'/attempts.json');as_check(!str_contains($raw,'192.0.2.')&&!str_contains($raw,'@example.invalid'),'estado sin IP/correo en claro');
    unlink($dir.'/attempts.json');
    $token=admin_login_estado($dir,'ip','a@example.invalid',1000);
    admin_login_estado($dir,'ip','a@example.invalid',1001,$token);
    as_check(json_decode(file_get_contents($dir.'/attempts.json'),true)['attempts']===[],'éxito libera solo su reserva');
    $failed=admin_login_estado($dir,'other-ip','a@example.invalid',1000);
    $success=admin_login_estado($dir,'other-ip','a@example.invalid',1000);
    as_error(fn()=>admin_login_estado($dir,'wrong-ip','a@example.invalid',1001,$success));
    admin_login_estado($dir,'other-ip','a@example.invalid',1001,$success);
    $state=json_decode(file_get_contents($dir.'/attempts.json'),true);
    as_check(isset($state['attempts'][$failed])&&!isset($state['attempts'][$success]),'éxito no borra fallos ajenos');
    for($i=0;$i<7;$i++)admin_login_estado($dir,'race-ip','race@example.invalid',1000);
    $code='require $argv[1];echo admin_login_estado($argv[2],"race-ip","race@example.invalid",1000)===null?"limited":"reserved";';
    $jobs=[];$results=[];
    try{
        for($i=0;$i<4;$i++){$child=proc_open([PHP_BINARY,'-r',$code,dirname(__DIR__).'/admin/includes/login_security.php',$dir],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($child))throw new RuntimeException();fclose($pipes[0]);$jobs[]=[$child,$pipes];}
        foreach($jobs as[$child,$pipes]){$results[]=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($child)!==0||$error!=='')throw new RuntimeException();}$jobs=[];
    }finally{foreach($jobs as[$child,$pipes]){if(is_resource($child))proc_terminate($child);foreach([1,2]as$n)if(is_resource($pipes[$n]))fclose($pipes[$n]);if(is_resource($child))proc_close($child);}}
    sort($results);as_check($results===['limited','limited','limited','reserved'],'cuatro procesos respetan último cupo disponible');
    for($i=0;$i<40;$i++)admin_login_estado($dir,'ip','persona'.$i.'@example.invalid',1000);
    as_check(admin_login_estado($dir,'ip','extra@example.invalid',1000)===null,'límite IP entre correos');
    file_put_contents($dir.'/attempts.json','corrupto');as_error(fn()=>admin_login_estado($dir,'ip','a@example.invalid',1000));
    file_put_contents($dir.'/attempts.json','');as_error(fn()=>admin_login_estado($dir,'ip','a@example.invalid',1000));
    putenv('AUTH_STATE_DIR='.dirname(__DIR__).'/uploads');as_error(fn()=>admin_login_directorio());
    putenv('AUTH_STATE_DIR='.dirname(__DIR__,2).'/auth-public-path-test');as_error(fn()=>admin_login_directorio());
    putenv('AUTH_STATE_DIR=relative/path');as_error(fn()=>admin_login_directorio());
}finally{putenv('AUTH_STATE_DIR');foreach(glob($dir.'/*')as$f)unlink($f);rmdir($dir);}
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec("CREATE TABLE usuarios(id INTEGER PRIMARY KEY,estado TEXT,auth_version INTEGER,password_hash TEXT,ultimo_acceso TEXT,updated_at TEXT);INSERT INTO usuarios VALUES(1,'activo',0,'sintetico',NULL,'2026-01-01 00:00:00')");
$actor=['id'=>1,'auth_version'=>0,'password_hash'=>'sintetico'];
$zoneBefore=date_default_timezone_get();
admin_auth_registrar_acceso($p,$actor,1792164600);
$stored=$p->query('SELECT * FROM usuarios')->fetch(PDO::FETCH_ASSOC);
as_check($stored['ultimo_acceso']===(new DateTimeImmutable('@1792164600'))->setTimezone(new DateTimeZone('America/Tegucigalpa'))->format('Y-m-d H:i:s'),'fecha local explícita');
as_check($stored['updated_at']==='2026-01-01 00:00:00'&&date_default_timezone_get()===$zoneBefore,'sin alterar actualización ni zona global');
admin_auth_registrar_acceso($p,$actor,1792164600);
as_error(fn()=>admin_auth_registrar_acceso($p,array_replace($actor,['auth_version'=>1]),1792164601));
as_error(fn()=>admin_auth_registrar_acceso($p,array_replace($actor,['password_hash'=>'otro']),1792164601));
$p->exec("UPDATE usuarios SET estado='inactivo'");
as_error(fn()=>admin_auth_registrar_acceso($p,$actor,1792164601));
$p->exec('DROP TABLE usuarios');
as_error(fn()=>admin_auth_registrar_acceso($p,$actor,1792164601));
echo 'TOTAL '.$checks.' comprobaciones'.PHP_EOL;
