<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
$runner= <<<'PHP'
$root=$argv[1];$case=json_decode(base64_decode($argv[2]),true,32,JSON_THROW_ON_ERROR);
require $root.'/tests/tramites_public_support.php';
$fixture=new TramitesPublicTestPDO();$fixture->fail=$case['fail']??false;
if($case['empty']??false)$fixture->exec('DELETE FROM tramites');
if($case['full']??false)$fixture->exec("UPDATE tramites SET oficina_responsable='Oficina sintética',horario_atencion='Horario sintético',costo='0',plazo='Plazo sintético' WHERE id=1");
function obtener_conexion():PDO{global $fixture;return $fixture;}
$_GET=$case['get'];$_SERVER['SCRIPT_NAME']='/municipalidad_la_libertad/pages/'.$case['route'];http_response_code(200);
register_shutdown_function(static function(){echo "\nPAGE_STATUS=".http_response_code();});
$path=$root.'/pages/'.$case['route'];$source=file_get_contents($path);
$source=str_replace("require_once __DIR__ . '/../config/database.php';",'',$source);
$source=str_replace('__DIR__',var_export(dirname($path),true),$source);
eval(substr($source,5));
PHP;
$cases=[
 ['route'=>'servicios.php','get'=>[],'status'=>200,'contains'=>'Ver información'],
 ['route'=>'servicios.php','get'=>[],'empty'=>true,'status'=>200,'contains'=>'No hay trámites publicados'],
 ['route'=>'servicios.php','get'=>['tramite_q'=>'Sin resultado'],'status'=>200,'contains'=>'No se encontraron trámites'],
 ['route'=>'servicios.php','get'=>[],'fail'=>true,'status'=>200,'contains'=>'No fue posible cargar los trámites'],
 ['route'=>'servicios.php','get'=>['tramite_q'=>'Grupo','tramite_pagina'=>'2','q'=>'Documento','categoria'=>'Gestiones'],'status'=>200,'contains'=>'Documento aislado'],
 ['route'=>'tramite.php','get'=>['id'=>'1'],'status'=>200,'contains'=>'Documento A<br>'],
 ['route'=>'tramite.php','get'=>['id'=>'1'],'full'=>true,'status'=>200,'contains'=>'id="tramite-costo"'],
 ['route'=>'tramite.php','get'=>['id'=>'25'],'status'=>200,'contains'=>'&lt;script&gt;malicioso&lt;/script&gt;<br>'],
 ['route'=>'tramite.php','get'=>['id'=>'99'],'status'=>404,'contains'=>'Trámite no encontrado'],
 ['route'=>'tramite.php','get'=>['id'=>'999'],'status'=>404,'contains'=>'Trámite no encontrado'],
 ['route'=>'tramite.php','get'=>['id'=>['1']],'status'=>404,'contains'=>'Trámite no encontrado'],
 ['route'=>'tramite.php','get'=>['id'=>'0'],'fail'=>true,'status'=>404,'contains'=>'Trámite no encontrado'],
 ['route'=>'tramite.php','get'=>['id'=>'1'],'fail'=>true,'status'=>503,'contains'=>'No fue posible cargar la información'],
];
foreach($cases as $case){
 $process=proc_open([PHP_BINARY,'-r',$runner,$root,base64_encode(json_encode($case,JSON_THROW_ON_ERROR))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
 if(!is_resource($process))throw new RuntimeException('No se pudo ejecutar prueba.');
 fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 if($exit!==0||$err!==''||!str_contains($out,'PAGE_STATUS='.$case['status'])||!str_contains($out,$case['contains'])||str_contains($out,'SECRET')||str_contains($out,'OCULTO_NO_PUBLICAR')||str_contains($out,'<script>alert(1)</script>'))throw new RuntimeException('Fallo página: '.json_encode($case).$err.substr($out,-700));
 if($case['route']==='tramite.php'){
  $title=$case['status']===200
   ? htmlspecialchars(($case['get']['id']??'')==='25' ? '<script>alert(1)</script>' : 'Grupo trámite 1', ENT_QUOTES, 'UTF-8').' | Municipalidad de La Libertad'
   : 'Municipalidad de La Libertad';
  if(!str_contains($out,'<title>'.$title.'</title>'))throw new RuntimeException('Título de trámite incorrecto o sin escape.');
 }
 if($case['route']==='tramite.php' && $case['status']===200 && empty($case['full']) && str_contains($out,'id="tramite-costo"'))throw new RuntimeException('Apartado vacío de costo.');
 if($case['route']==='servicios.php' && ($case['get']['q']??'')==='Documento' && (!str_contains($out,'name="q" value="Documento"')||!str_contains($out,'tramite_pagina=3')))throw new RuntimeException('Filtros/paginación interferidos.');
 echo 'OK: '.$case['route'].' => '.$case['status'].' '.$case['contains'].PHP_EOL;
}
echo 'TOTAL: '.count($cases).' escenarios de páginas reales'.PHP_EOL;
