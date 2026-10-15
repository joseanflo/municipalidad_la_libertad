<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/contact_form.php';
$directory = sys_get_temp_dir() . '/contact-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$count = 0; $rows = []; $contexts = []; $calls = 0;
function check(bool $ok, string $label): void { global $count; if (!$ok) throw new RuntimeException($label); $count++; echo 'OK '.$label.PHP_EOL; }
function input(string $token): array { return ['csrf'=>$token,'sitio_web'=>'','nombre'=>'Persona de prueba','correo'=>'test@example.invalid','asunto'=>'Consulta sintetica','mensaje'=>'Contenido sintetico sin datos personales.']; }
function fake_persist(array $data,string $key): array { global $rows,$calls; $calls++; if(isset($rows[$key])){if($rows[$key]['data']!==$data)throw new RuntimeException('SECRET conflicto');return ['id'=>$rows[$key]['id'],'creado'=>false];} $id=count($rows)+1;$rows[$key]=['id'=>$id,'data'=>$data];return ['id'=>$id,'creado'=>true]; }
function attempt(string $dir,string $token,?callable $persist=null,string $session='session',string $ip='192.0.2.1',int $now=1005): array { global $contexts; $contexts[$token]??=['token'=>$token,'time'=>$now-5,'key'=>contacto_repositorio_clave()]; return contacto_procesar(input($token),$contexts[$token],$dir,$ip,$session,$now,$persist??'fake_persist'); }
function invalid_attempt(array $post,array $issued,string $dir,int $now=1005): array { return contacto_procesar($post,$issued,$dir,'ip','session',$now,'fake_persist'); }
try {
 $data=contacto_validar(input('x'));check($data['nombre']==='Persona de prueba','validacion compartida');
 foreach(['nombre','correo','asunto','mensaje']as$field)foreach([[], '',str_repeat('a',21000),"bad\0value"]as$bad){$post=input('x');$post[$field]=$bad;try{contacto_validar($post);check(false,'rechazo');}catch(InvalidArgumentException){check(true,'rechazo '.$field);}}
 foreach(['nombre','correo','asunto']as$field){$post=input('x');$post[$field]="Normal\r\nBcc: other@example.invalid";try{contacto_validar($post);check(false,'cabeceras');}catch(InvalidArgumentException){check(true,'caracteres de control '.$field);}}
 $meta=['token'=>'x','time'=>1000,'key'=>contacto_repositorio_clave()];
 check(invalid_attempt(input('other'),$meta,$directory)[0]==='error','CSRF incorrecto');
 check(invalid_attempt(input('x'),$meta,$directory,5001)[0]==='error','CSRF vencido');
 check(invalid_attempt(input('x'),$meta,$directory,999)[0]==='error','tiempo futuro');
 check(invalid_attempt(input('x'),array_diff_key($meta,['key'=>true]),$directory)[0]==='error','sesion antigua sin clave rechazada');
 $post=input('x');$post['sitio_web']='spam';check(invalid_attempt($post,$meta,$directory)[0]==='error','honeypot');
 check(invalid_attempt(input('x'),$meta,$directory,1001)[0]==='error','espera minima');
 check(!file_exists($directory.'/limits.json')&&$calls===0,'rechazos sin reserva ni persistencia');
 check(attempt($directory,'accepted')[0]==='success'&&count($rows)===1,'exito solo tras persistencia confirmada');
 $oldCalls=$calls;$oldState=file_get_contents($directory.'/limits.json');
 check(attempt($directory,'accepted')[0]==='success'&&$calls===$oldCalls&&file_get_contents($directory.'/limits.json')===$oldState,'doble clic confirmado sin otra escritura ni cuota');
 $different=input('accepted');$different['mensaje']='Otro contenido de prueba';
 check(contacto_procesar($different,$contexts['accepted'],$directory,'ip','session',1005,'fake_persist')[0]==='error','formulario confirmado no admite otro contenido');
 check(attempt($directory,'new-consultation')[0]==='success'&&count($rows)===2,'consulta posterior identica con otra clave');
 check(attempt($directory,'db-fail',function(){throw new RuntimeException('SECRET SQL /private');})[0]==='error','fallo de base sin confirmacion');
 check(empty($contexts['db-fail']['done']),'error no marca recibido');
 check(attempt($directory,'another')[0]==='error','fallos consumen cuota por sesion');
 unlink($directory.'/limits.json');
 $failedKey=null;$result=attempt($directory,'retry',function($data,$key)use(&$failedKey){$failedKey=$key;throw new RuntimeException('SECRET');});
 check($result[0]==='error'&&!str_contains($result[1],'SECRET'),'error seguro');
 check(attempt($directory,'retry')[0]==='success'&&$contexts['retry']['key']===$failedKey,'reintento tras fallo conserva clave y puede persistir');
 unlink($directory.'/limits.json');
 $before=count($rows);check(attempt($directory,'uncertain',function($data,$key){fake_persist($data,$key);throw new RuntimeException('SECRET respuesta perdida');})[0]==='error','commit incierto no se confirma');
 check(attempt($directory,'uncertain')[0]==='success'&&count($rows)===$before+1,'reintento recupera persistido sin duplicar');
 unlink($directory.'/limits.json');
 check(attempt($directory,'invalid-result',fn()=>['id'=>0,'creado'=>true])[0]==='error','resultado de persistencia invalido no confirma');
 unlink($directory.'/limits.json');
 for($i=0;$i<5;$i++)check(attempt($directory,'ip'.$i,null,'session'.$i)[0]==='success','cupo IP');
 check(attempt($directory,'ip-over',null,'other-session')[0]==='error','limite IP entre sesiones');
 check(attempt($directory,'ip-reset',null,'reset-session','192.0.2.1',5000)[0]==='success','expiracion de cuotas');
 $raw=file_get_contents($directory.'/limits.json');foreach(['test@example.invalid','Persona de prueba','192.0.2.1','Contenido sintetico']as$text)check(!str_contains($raw,$text),'estado sin contenido ni identificadores crudos');
 unlink($directory.'/limits.json');
 for($i=0;$i<50;$i++)check(contacto_reservar($directory,'ip'.$i,'session'.$i,'token'.$i,10001)==='reserved','cupo global');
 check(contacto_reservar($directory,'extra','extra','extra',10001)==='limited','limite global');
 putenv('CONTACT_STATE_DIR='.dirname(__DIR__).'/uploads');try{contacto_directorio_privado();check(false,'ruta publica');}catch(RuntimeException){check(true,'rechazo ruta publica');}
 putenv('CONTACT_STATE_DIR=relative/path');try{contacto_directorio_privado();check(false,'ruta relativa');}catch(RuntimeException){check(true,'rechazo ruta relativa');}
 file_put_contents($directory.'/limits.json','');check(attempt($directory,'empty')[0]==='error','estado vacio falla cerrado');
 file_put_contents($directory.'/limits.json','broken');check(attempt($directory,'corrupt')[0]==='error','estado corrupto falla cerrado');
 $source=file_get_contents(dirname(__DIR__).'/includes/contact_form.php');
 check(!str_contains($source,'contact_mail')&&!str_contains($source,'vendor/autoload')&&!str_contains($source,'PHPMailer'),'flujo independiente de adaptadores y dependencias de correo');
 check(str_contains($source,"header('Location: contacto.php#contact-form-title', true, 303)"),'PRG interno fijo');
 check(!str_contains(file_get_contents(dirname(__DIR__).'/pages/contacto.php'),'Modo de prueba'),'aviso de prueba retirado');
 echo "TOTAL $count comprobaciones\n";
} finally {putenv('CONTACT_STATE_DIR');foreach(glob($directory.'/*')as$file)unlink($file);rmdir($directory);}
