<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$runner = <<<'PHP'
$root = $argv[1];
$case = json_decode(base64_decode($argv[2]), true, 32, JSON_THROW_ON_ERROR);
require $root . '/tests/tramites_test_support.php';
$pdo = new TramitesTestPDO();
$user = ['id' => 1, 'rol' => $case['role'], 'nombre' => 'Usuario sintético'];
$seed = tramites_fixture_valido(); $seed['titulo'] = '<script>alert(1)</script>';
$id = tramites_crear($pdo, $seed, ['id' => 1, 'rol' => 'Administrador']);
$pdo->exec('DROP TRIGGER cambio_fecha');
$pdo->exec("UPDATE tramites SET updated_at='2000-01-01 00:00:00'");
$pdo->updates = $pdo->writes = 0;
http_response_code(200);
$_SESSION = ['admin_csrf_token' => 'valid-token'];
$_SERVER['REQUEST_METHOD'] = $case['method'];
$_GET = $case['get'] ?? ['id' => '1'];
$_POST = $case['post'];
if ($case['payload'] === 'same') $_POST = $seed + ['csrf_token' => 'valid-token'];
if ($case['payload'] === 'changed') $_POST = array_replace($seed, ['titulo' => 'Cambio sintético', 'csrf_token' => 'valid-token']);
if ($case['payload'] === 'invalid') $_POST = array_replace($seed, ['titulo' => [], 'csrf_token' => 'valid-token']);
$auth = file_get_contents($root . '/admin/includes/auth.php');
$start = strpos($auth, 'function admin_validar_csrf(');
$end = strpos($auth, 'function admin_destruir_sesion(');
eval(substr($auth, $start, $end - $start));
function admin_token_csrf(): string {return 'valid-token';}
function admin_sesion_guardar(string $key, mixed $value): void {$_SESSION[$key] = $value;}
function admin_sesion_consumir(string $key): mixed {return $_SESSION[$key] ?? null;}
$adminBasePath = '../'; $activePage = 'tramites';
$GLOBALS['adminBasePath'] = '../';
register_shutdown_function(static function () use ($pdo): void {
 echo "\nTEST_RESULT=" . json_encode(['status' => http_response_code(), 'writes' => $pdo->writes, 'updates' => $pdo->updates,
  'count' => (int) $pdo->query('SELECT COUNT(*) FROM tramites')->fetchColumn(), 'visible' => $pdo->query('SELECT visible FROM tramites WHERE id=1')->fetchColumn(),
  'updated_at' => $pdo->query('SELECT updated_at FROM tramites WHERE id=1')->fetchColumn(), 'message' => $_SESSION['tramites_mensaje'] ?? null], JSON_UNESCAPED_UNICODE);
});
$common = file_get_contents($root . '/admin/tramites/includes/common.php');
$permissionStart = strpos($common, 'try { tramites_exigir_rol');
eval(substr($common, $permissionStart));
$path = $root . '/admin/tramites/' . $case['route'];
$source = file_get_contents($path);
$source = str_replace("require_once __DIR__ . '/includes/common.php';", '', $source);
$source = str_replace('__DIR__', var_export(dirname($path), true), $source);
eval(substr($source, 5));
PHP;
$cases = [];
foreach (['Administrador','Editor'] as $role) {
    foreach (['index.php','crear.php','editar.php'] as $route) $cases[] = compact('role','route') + ['method'=>'GET','post'=>[],'payload'=>'','status'=>200];
    $cases[] = ['role'=>$role,'route'=>'crear.php','method'=>'POST','post'=>[],'payload'=>'same','status'=>303,'count'=>2];
    $cases[] = ['role'=>$role,'route'=>'editar.php','method'=>'POST','post'=>[],'payload'=>'same','status'=>303,'updates'=>0,'message'=>'No se detectaron cambios.'];
    $cases[] = ['role'=>$role,'route'=>'editar.php','method'=>'POST','post'=>[],'payload'=>'changed','status'=>303,'updates'=>1];
    $cases[] = ['role'=>$role,'route'=>'editar.php','method'=>'POST','post'=>[],'payload'=>'invalid','status'=>200,'writes'=>0];
    foreach (['crear.php','editar.php','index.php'] as $route) $cases[] = compact('role','route') + ['method'=>'POST','post'=>['csrf_token'=>['forged']],'payload'=>'','status'=>400,'writes'=>0];
    $cases[] = ['role'=>$role,'route'=>'index.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','accion'=>'visibilidad','id'=>'1','visible'=>'1'],'payload'=>'','status'=>303,'visible'=>1];
    $cases[] = ['role'=>$role,'route'=>'index.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','accion'=>'visibilidad','id'=>'1','visible'=>'0'],'payload'=>'','status'=>303,'updates'=>0];
    $cases[] = ['role'=>$role,'route'=>'index.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','accion'=>'eliminar','id'=>'1'],'payload'=>'','status'=>400,'writes'=>0];
    $cases[] = ['role'=>$role,'route'=>'eliminar.php','method'=>'GET','post'=>[],'payload'=>'','status'=>405,'writes'=>0];
}
$cases[] = ['role'=>'Editor','route'=>'eliminar.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','id'=>'1'],'payload'=>'','status'=>403,'writes'=>0,'count'=>1];
$cases[] = ['role'=>'Administrador','route'=>'eliminar.php','method'=>'POST','post'=>['csrf_token'=>'bad','id'=>'1'],'payload'=>'','status'=>400,'writes'=>0];
$cases[] = ['role'=>'Administrador','route'=>'eliminar.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','id'=>['1']],'payload'=>'','status'=>400,'writes'=>0];
$cases[] = ['role'=>'Administrador','route'=>'eliminar.php','method'=>'POST','post'=>['csrf_token'=>'valid-token','id'=>'1'],'payload'=>'','status'=>303,'count'=>0];
$cases[] = ['role'=>'Visitante','route'=>'index.php','method'=>'GET','post'=>[],'payload'=>'','status'=>403,'writes'=>0];
$cases[] = ['role'=>'Editor','route'=>'crear.php','method'=>'PUT','post'=>[],'payload'=>'','status'=>405,'writes'=>0];
$cases[] = ['role'=>'Editor','route'=>'editar.php','method'=>'GET','get'=>['id'=>['1']],'post'=>[],'payload'=>'','status'=>404,'writes'=>0];
$cases[] = ['role'=>'Editor','route'=>'editar.php','method'=>'GET','get'=>['id'=>'999'],'post'=>[],'payload'=>'','status'=>404,'writes'=>0];
$cases[] = ['role'=>'Editor','route'=>'eliminar.php','method'=>'POST','post'=>['csrf_token'=>['forged'],'id'=>'1'],'payload'=>'','status'=>403,'writes'=>0];
foreach ($cases as $case) {
    $process = proc_open([PHP_BINARY,'-r',$runner,$root,base64_encode(json_encode($case, JSON_THROW_ON_ERROR))], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('No se pudo ejecutar la prueba aislada.');
    fclose($pipes[0]); $output=stream_get_contents($pipes[1]); $stderr=stream_get_contents($pipes[2]); fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    if ($exit!==0 || $stderr!=='' || !preg_match('/TEST_RESULT=(.*)$/s',$output,$match)) throw new RuntimeException('Fallo ejecutando controlador: '.$stderr.$output);
    $result=json_decode($match[1],true,32,JSON_THROW_ON_ERROR);
    foreach (['status','writes','updates','count','visible','message'] as $field) if (array_key_exists($field,$case) && $case[$field] !== $result[$field]) throw new RuntimeException(json_encode([$case,$result],JSON_UNESCAPED_UNICODE));
    if (($case['updates']??null)===0 && $result['updated_at']!=='2000-01-01 00:00:00') throw new RuntimeException('Cambió updated_at sin cambios.');
    if ($case['route']==='index.php' && $case['method']==='GET' && $case['status']===200) {
        if (!str_contains($output,'&lt;script&gt;alert(1)&lt;/script&gt;') || str_contains($output,'<script>alert(1)</script>')) throw new RuntimeException('Escape HTML incorrecto.');
        if (str_contains($output,'action="eliminar.php"') !== ($case['role']==='Administrador')) throw new RuntimeException('Permiso visual de eliminación.');
    }
    if ($case['route']==='crear.php' && $case['method']==='GET' && preg_match('/name="visible" value="1" checked/',$output)) throw new RuntimeException('Creación visible por defecto.');
    echo 'OK: '.$case['role'].' '.$case['method'].' '.$case['route'].' '.$case['payload'].' => '.$result['status'].PHP_EOL;
}
echo 'TOTAL: '.count($cases).' escenarios de controladores reales'.PHP_EOL;
