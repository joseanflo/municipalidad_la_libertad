<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/contact_form.php';
$directory = sys_get_temp_dir() . '/contact-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$count = 0;
function check(bool $condition, string $label): void { global $count; if (!$condition) throw new RuntimeException($label); $count++; echo "OK $label\n"; }
function input(string $token): array { return ['csrf' => $token, 'sitio_web' => '', 'nombre' => 'Ciudadano Prueba', 'correo' => 'ciudadano@example.invalid', 'asunto' => 'Consulta de prueba', 'mensaje' => 'Contenido sintético sin información personal.']; }
function attempt(string $dir, string $token, ?callable $transport = null, string $session = 'session', string $ip = '192.0.2.1'): array {
 return contacto_procesar(input($token), ['token'=>$token,'time'=>1000], $dir,$ip,$session,1005,$transport);
}
$oldMode = getenv('CONTACT_MAIL_TRANSPORT');
$oldDir = getenv('CONTACT_STATE_DIR');
try {
 putenv('CONTACT_MAIL_TRANSPORT=simulated');
 $data = contacto_validar(input('x'));
 check($data['nombre'] === 'Ciudadano Prueba', 'validación correcta');
 foreach (['nombre','correo','asunto','mensaje'] as $field) {
  foreach ([[], '', str_repeat('a',21000), "bad\0value"] as $bad) {
   $post=input('x');$post[$field]=$bad;
   try { contacto_validar($post); check(false,'rechazo '.$field); } catch(InvalidArgumentException) {check(true,'rechazo '.$field);}
  }
 }
 foreach (['nombre','correo','asunto'] as $field) {
  $post=input('x');$post[$field]="Normal\r\nBcc: other@example.invalid";
  try { contacto_validar($post); check(false,'inyección'); } catch(InvalidArgumentException) {check(true,'inyección '.$field);}
 }
 $bad=input('x');$bad['correo']='invalid';
 try {contacto_validar($bad);check(false,'correo');}catch(InvalidArgumentException){check(true,'correo inválido');}
 $envelope=contacto_sobre($data + ['to'=>'attacker@example.invalid']);
 check($envelope['to']==='libalalcaldiamunicipal@gmail.com' && $envelope['from']===$envelope['to'], 'destinatario y remitente fijos');
 check($envelope['reply_to']===$data['correo'], 'Reply-To validado');
 check(contacto_procesar(input('x'),['token'=>'different','time'=>1000],$directory,'ip','session',1005)[0]==='error','CSRF');
 check(contacto_procesar(input('x'),['token'=>'x','time'=>1000],$directory,'ip','session',5001)[0]==='error','caducidad');
 $post=input('x');$post['sitio_web']='spam';
 check(contacto_procesar($post,['token'=>'x','time'=>1000],$directory,'ip','session',1005)[0]==='error','señuelo');
 check(contacto_procesar(input('x'),['token'=>'x','time'=>1000],$directory,'ip','session',1001)[0]==='error','envío inmediato');
 check(!is_file($directory.'/limits.json'), 'rechazos no crean estado');
 $calls=0;
 $accepted=function(array $mail) use (&$calls) { $calls++; check($mail['to']==='libalalcaldiamunicipal@gmail.com','sobre enviado'); return 'accepted'; };
 $result=attempt($directory,'one',$accepted);
 check($result[0]==='success' && str_contains($result[1],'no se envió ningún correo real'),'aceptación simulada explícita');
 check(attempt($directory,'one',$accepted)[0]==='error' && $calls===1,'duplicado sin segundo transporte');
 check(attempt($directory,'two',fn()=> 'rejected')[0]==='error','rechazo transporte');
 check(attempt($directory,'three',function(){throw new RuntimeException('SECRET /private/path');})[0]==='error','excepción controlada');
 check(str_contains(attempt($directory,'four')[1],'límite'),'frecuencia por sesión');
 for($i=0;$i<2;$i++) check(attempt($directory,'ip'.$i,null,'session'.$i)[0]==='success','otro cupo IP');
 check(str_contains(attempt($directory,'ipblocked',null,'other')[1],'límite'),'frecuencia IP entre sesiones');
 $raw=file_get_contents($directory.'/limits.json');
 foreach (['Ciudadano','ciudadano@example','sintético','192.0.2.1','session'] as $personal) check(!str_contains($raw,$personal),'estado sin contenido ni identificadores crudos');
 check(contacto_reservar($directory,'newip','newsession','later',10000)==='reserved','caducidad y limpieza metadata');
 for($i=0;$i<49;$i++) check(contacto_reservar($directory,'globalip'.$i,'globalsession'.$i,'globaltoken'.$i,10001)==='reserved','cupo global');
 check(contacto_reservar($directory,'another','another','globalover',10001)==='limited','límite global');
 putenv('CONTACT_MAIL_TRANSPORT=smtp');putenv('SMTP_PASSWORD=not-used-test');
 check(attempt($directory,'smtp')[0]==='error','SMTP bloqueado incluso con entorno');
 try{contacto_mail_config();check(false,'config');}catch(RuntimeException){check(true,'config rechaza modo no autorizado');}
 putenv('CONTACT_MAIL_TRANSPORT=simulated');putenv('SMTP_PASSWORD');
 putenv('CONTACT_STATE_DIR='.dirname(__DIR__).'/uploads');
 try{contacto_directorio_privado();check(false,'public path');}catch(RuntimeException){check(true,'rechazo de directorio público');}
 putenv('CONTACT_STATE_DIR=relative/path');
 try{contacto_directorio_privado();check(false,'relative path');}catch(RuntimeException){check(true,'rechazo ruta relativa');}
 file_put_contents($directory.'/limits.json','');
 check(attempt($directory,'corrupt')[0]==='error','estado vacío falla cerrado');
 file_put_contents($directory.'/limits.json','broken');
 check(attempt($directory,'corrupt2')[0]==='error','estado corrupto falla cerrado');
 check(!str_contains(attempt($directory,'secret')[1],'SECRET'),'sin detalles técnicos');
 unlink($directory.'/limits.json');
 $controlled=attempt($directory,'transport-invalid',function(){throw new InvalidArgumentException('SECRET /private/path');});
 check($controlled[0]==='error' && !str_contains($controlled[1],'SECRET'),'transport exception safe');
 check(attempt($directory,'transport-invalid')[0]==='error','failed transport token consumed');
 $page=file_get_contents(dirname(__DIR__).'/pages/contacto.php');
 check(str_contains($page,'method="post"') && str_contains($page,'type="submit"'),'formulario POST');
 $source=file_get_contents(dirname(__DIR__).'/includes/contact_form.php');
 check(str_contains($source,"header('Location: contacto.php#contact-form-title', true, 303)"),'PRG destino interno fijo');
 check(!str_contains($source,'obtener_conexion') && !str_contains($source,'PDO'),'sin dependencia MariaDB');
 echo "TOTAL $count comprobaciones\n";
} finally {
 putenv($oldMode===false?'CONTACT_MAIL_TRANSPORT':'CONTACT_MAIL_TRANSPORT='.$oldMode);
 putenv($oldDir===false?'CONTACT_STATE_DIR':'CONTACT_STATE_DIR='.$oldDir);
 putenv('SMTP_PASSWORD');
 foreach(glob($directory.'/*') as $file) unlink($file);
 rmdir($directory);
}
