<?php
declare(strict_types=1);
// Real detail controller and state service; SQLite in memory, no HTTP server or municipal data.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(($argv[1]??'')==='--case'){
    $case=json_decode($argv[2],true,32,JSON_THROW_ON_ERROR);
    require dirname(__DIR__).'/admin/mensajes/includes/functions.php';
    $support=file_get_contents(__DIR__.'/messages_admin_test.php');
    eval(substr($support,strpos($support,'class MessagesPDO'),strpos($support,'$count=0;')-strpos($support,'class MessagesPDO')));
    $common=file_get_contents(dirname(__DIR__).'/admin/mensajes/includes/common.php');
    eval(substr($common,strpos($common,'function mensajes_metodo')));
    function admin_validar_csrf($v){return $v==='synthetic-token';}
    function admin_sesion_guardar($key,$value){$GLOBALS['flash'][$key]=$value;}
    function admin_sesion_consumir($key){return null;}
    function admin_escapar($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function admin_token_csrf(){return 'synthetic-token';}
    $db=new MessagesPDO();$pdo=$db;$user=['id'=>($case['role']??'Editor')==='Editor'?2:1,'rol'=>$case['role']??'Editor'];
    $s=$db->prepare('INSERT INTO mensajes_contacto(id,nombre_completo,correo,asunto,mensaje,estado,revision,fecha_recepcion)VALUES(1,?,?,?,?,?,4,?)');
    $s->execute(['Synthetic <name>','test@example.invalid','Synthetic subject',"<script>private</script>\nSecond line",$case['from']??'nuevo','2026-10-21 12:00:00']);
    $db->queries=0;$db->fault=$case['fault']??'';
    $_GET=['id'=>'1']+($case['context']??[]);
    $_SERVER['REQUEST_METHOD']=isset($case['to'])?'POST':'GET';
    $_POST=['csrf_token'=>$case['csrf']??'synthetic-token','accion'=>'estado','revision'=>$case['revision']??'4','estado'=>$case['to']??'nuevo'];
    $GLOBALS['flash']=[];$GLOBALS['location']=null;
    ob_start();register_shutdown_function(static function()use($db){
        $html=ob_get_clean();$queries=$db->queries;
        $row=$db->query('SELECT * FROM mensajes_contacto WHERE id=1')->fetch();
        echo json_encode(['status'=>http_response_code()?:200,'html'=>$html,'location'=>$GLOBALS['location'],'flash'=>$GLOBALS['flash'],'row'=>$row,'queries'=>$queries,'updates'=>$db->updates,'fatal'=>error_get_last()],JSON_THROW_ON_ERROR);
    });
    $source=file_get_contents(dirname(__DIR__).'/admin/mensajes/ver.php');
    $source=str_replace('declare(strict_types=1);','',$source);
    $source=str_replace("require_once __DIR__.'/includes/common.php';",'',$source);
    $source=str_replace(["require dirname(__DIR__).'/includes/header.php';","require dirname(__DIR__).'/includes/footer.php';"],'',$source);
    eval('namespace MessagesDetailFixture; use \\InvalidArgumentException; use \\DomainException; use \\OutOfBoundsException; use \\Throwable; function header($value,$replace=true,$code=0){if(str_starts_with($value,"Location: ")){$GLOBALS["location"]=substr($value,10);if($code)http_response_code($code);}} ?>'.$source);
    exit;
}
$checks=0;
function md_check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function md_run(array $case):array{
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--case',json_encode($case,JSON_THROW_ON_ERROR)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('No se pudo iniciar fixture');
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    if($code!==0||$err!=='')throw new RuntimeException('Fixture: '.$err.' '.$out);
    $r=json_decode($out,true,32,JSON_THROW_ON_ERROR);md_check($r['fatal']===null,'sin errores PHP');return $r;
}
$context=['q'=>'Prueba & nombre','estado'=>'nuevo','desde'=>'2026-10-01','hasta'=>'2026-10-21','pagina'=>'2','return'=>'https://example.invalid'];
foreach(['Administrador','Editor']as$role){
    foreach(['nuevo','en_seguimiento','atendido']as$from){
        $r=md_run(['role'=>$role,'from'=>$from]);
        md_check($r['status']===200&&str_contains($r['html'],'href="index.php"'),'detalle directo vuelve al listado');
        md_check(str_contains($r['html'],'value="nuevo"')===($from==='nuevo'),'selector según estado persistido');
        md_check(str_contains($r['html'],'<select')===($from!=='atendido')&&str_contains($r['html'],'Guardar estado')===($from!=='atendido'),'estado final sin selector ni botón');
        md_check(str_contains($r['html'],'Este mensaje ya fue atendido')===($from==='atendido'),'explicación de cierre');
        md_check(str_contains($r['html'],'Eliminar mensaje')===($role==='Administrador'),'eliminación solo Administrador');
        md_check(!str_contains($r['html'],'<script>private</script>')&&str_contains($r['html'],'&lt;script&gt;'),'escape conservado');
        foreach(['nuevo','en_seguimiento','atendido']as$to){
            $r=md_run(['role'=>$role,'from'=>$from,'to'=>$to,'context'=>$context]);
            if(($from==='en_seguimiento'&&$to==='nuevo')||($from==='atendido'&&$to!=='atendido')){
                md_check($r['status']===409&&$r['location']===null&&$r['flash']===[],'petición manipulada permanece sin éxito');
                md_check($r['row']['estado']===$from&&$r['updates']===0&&str_contains($r['html'],'role="alert"'),'rechazo sin escritura');
            }else{
                md_check($r['status']===303&&$r['location']==='index.php?q=Prueba%20%26%20nombre&estado=nuevo&desde=2026-10-01&hasta=2026-10-21&pagina=2','regreso local con contexto');
                md_check($r['flash']['mensajes_aviso']===($from===$to?'No se detectaron cambios.':'El estado del mensaje se actualizó correctamente.'),'confirmación correcta');
            }
        }
    }
    $r=md_run(['role'=>$role,'from'=>'atendido','to'=>'en_seguimiento','revision'=>'3','context'=>$context]);
    md_check($r['status']===409&&$r['updates']===0&&$r['row']['estado']==='atendido'&&$r['row']['revision']===4,'formulario anterior no sobrescribe cierre');
    md_check(str_contains($r['html'],'Otro operador modificó')&&str_contains($r['html'],'Este mensaje ya fue atendido')&&!str_contains($r['html'],'<select')&&str_contains($r['html'],'pagina=2'),'conflicto muestra cierre vigente y conserva regreso');
    $r=md_run(['role'=>$role,'to'=>'atendido']);md_check($r['location']==='index.php','guardado directo al listado predeterminado');
    foreach([['revision'=>'3'],['to'=>'eliminado']]as$bad){
        $r=md_run(['role'=>$role,'context'=>$context]+$bad+['to'=>'atendido']);
        md_check(in_array($r['status'],[400,409],true)&&$r['location']===null&&$r['updates']===0&&$r['flash']===[],'validación/revisión sin sobrescritura');
        md_check(str_contains($r['html'],'pagina=2')&&str_contains($r['html'],'<form'),'error conserva contexto y detalle');
    }
    $r=md_run(['role'=>$role,'to'=>'atendido','csrf'=>'invalid']);md_check($r['status']===400&&$r['updates']===0,'CSRF antes de escritura');
}
foreach(['operation','operation_rollback','commit_false','commit_throw','commit_uncertain']as$fault){
    $r=md_run(['to'=>'atendido','fault'=>$fault,'context'=>$context]);
    md_check($r['status']===503&&$r['location']===null&&$r['flash']===[],'fallo sin falso éxito '.$fault);
    md_check($r['queries']===3&&!str_contains($r['html'],'<form')&&str_contains($r['html'],'pagina=2'),'sin consultas/acciones tras recuperación incierta');
    md_check(!str_contains($r['html'],'SECRET')&&str_contains($r['html'],'role="alert"'),'error seguro accesible');
}
$r=md_run(['context'=>['q'=>[]],'to'=>'atendido']);md_check($r['status']===400&&$r['updates']===0,'contexto manipulado rechazado');
echo "TOTAL $checks comprobaciones de detalle aislado".PHP_EOL;
