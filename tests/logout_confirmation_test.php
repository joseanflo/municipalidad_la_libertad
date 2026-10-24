<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$checks=0;
function logout_check(bool $ok,string $message):void {global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function logout_fixture(string $role,string $route,string $mode):array {
    $p=proc_open([PHP_BINARY,__DIR__.'/admin_ui_fixture.php',json_encode(['role'=>$role,'route'=>$route,'logout_case'=>$mode],JSON_THROW_ON_ERROR)],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($p))throw new RuntimeException('fixture process');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($p);
    logout_check($code===0&&$err==='','fixture execution');
    $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
    logout_check($r['clean']&&$r['fatal']===null,'isolated cleanup and no PHP errors');return $r;
}
foreach(['Administrador','Editor']as$role){
    $r=logout_fixture($role,'logout.php','preview');
    logout_check($r['status']===200&&$r['authenticated']&&!$r['logoutNotice'],'first POST preserves authenticated session');
    logout_check(str_contains($r['html'],'¿Deseas cerrar tu sesión?')&&str_contains($r['html'],'name="confirmacion" value="si"'),'no-JS confirmation form');
    foreach(['csrf','get','bad_confirmation']as$mode){$r=logout_fixture($role,'logout.php',$mode);logout_check($r['status']===400&&$r['authenticated']&&!$r['logoutNotice'],'invalid request never logs out');}
    $r=logout_fixture($role,'logout.php','confirm');logout_check($r['status']===303&&!$r['authenticated']&&$r['logoutNotice'],'confirmed logout removes identity and stores notice');
    foreach(['expired','anonymous']as$mode){$r=logout_fixture($role,'logout.php',$mode);logout_check($r['status']===303&&!$r['logoutNotice'],'invalid session never receives success notice');}
    $r=logout_fixture($role,'index.php','anonymous');logout_check($r['status']===303&&!$r['authenticated'],'protected access without identity rejected');
    $r=logout_fixture($role,'login.php','notice');logout_check(substr_count($r['html'],'Has cerrado sesión correctamente')===1&&!$r['logoutNotice'],'login consumes notice once');
    $r=logout_fixture($role,'login.php','normal');logout_check(!str_contains($r['html'],'Has cerrado sesión correctamente'),'ordinary login has no notice');
}
echo "PASS $checks logout checks (isolated SQLite and sessions)\n";
