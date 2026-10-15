<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--isolated') { echo "OMITIDA: integración optativa; requiere --isolated y permiso para crear una base temporal.\n"; exit; }
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/contact_repository.php';
$root = dirname(__DIR__); $originalName = getenv('DB_NAME');
$source = obtener_conexion();
if ($source->query('SELECT DATABASE()')->fetchColumn() !== 'municipalidad_la_libertad') throw new RuntimeException('Base de origen inesperada.');
$name = 'tmp_contact_repo_' . bin2hex(random_bytes(8));
if (!preg_match('/\Atmp_contact_repo_[a-f0-9]{16}\z/', $name)) throw new RuntimeException('Nombre inseguro.');
$before = [$source->query('SHOW CREATE TABLE mensajes_contacto')->fetch(PDO::FETCH_NUM)[1], (int)$source->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn()];
$created = false; $db = null; $children = []; $success = false; $checks = 0;
function cm_check(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException($label); $checks++; echo 'OK '.$label.PHP_EOL; }
try {
    $s = $source->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?'); $s->execute([$name]);
    if ((int)$s->fetchColumn() !== 0) throw new RuntimeException('Base temporal ya existente.');
    $source->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'); $created = true;
    putenv('DB_NAME='.$name); $db = obtener_conexion();
    foreach (['roles','usuarios','mensajes_contacto'] as $table) {
        $ddl = $source->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1];
        if (str_contains($ddl, '`municipalidad_la_libertad`.')) throw new RuntimeException('Referencia externa no permitida.');
        if ($table === 'mensajes_contacto') {
            // Reconstruir solo en la base temporal la variante anterior para probar la migración.
            $ddl = preg_replace('/^  `envio_hash`[^\n]*\n/m', '', $ddl);
            $ddl = preg_replace('/^  UNIQUE KEY `uq_mensajes_contacto_envio`[^\n]*\n/m', '', $ddl);
        }
        $db->exec($ddl);
    }
    // Mensaje sintético anterior a la migración, exclusivamente en la base temporal.
    $db->exec("INSERT INTO mensajes_contacto(nombre_completo,correo,asunto,mensaje) VALUES ('TEMP AISLADO','test@example.invalid','Prueba anterior','Sin datos personales')");
    $legacy = $db->query('SELECT * FROM mensajes_contacto')->fetch(PDO::FETCH_ASSOC);
    $migration = file_get_contents($root.'/database/migrations/20261015_contacto_idempotencia.sql');
    $db->exec($migration);
    $after = $db->query('SELECT * FROM mensajes_contacto')->fetch(PDO::FETCH_ASSOC);
    cm_check($after['envio_hash'] === null && array_diff_assoc($legacy,$after) === [], 'migración conserva todos los campos del mensaje anterior');
    $schema = $db->query('SHOW CREATE TABLE mensajes_contacto')->fetch(PDO::FETCH_NUM)[1];
    cm_check(str_contains($schema,'ascii_bin') && str_contains($schema,'UNIQUE KEY `uq_mensajes_contacto_envio`'), 'columna ASCII e índice único reales');
    try { $db->exec($migration); throw new LogicException('Se reaplicó sin comprobar.'); }
    catch (PDOException) { cm_check(true,'reaplicación rechazada sin alterar registros'); }
    $data = ['nombre'=>'TEMP AISLADO','correo'=>'test@example.invalid','asunto'=>'Prueba MariaDB','mensaje'=>'Contenido sintetico no oficial.'];
    $key = contacto_repositorio_clave();
    $r = contacto_repositorio_insertar($db,$data,$key); $observer = obtener_conexion();
    cm_check($r['creado'] && contacto_repositorio_obtener($observer,$r['id'])['estado']==='nuevo','commit visible desde otra conexión');
    cm_check(contacto_repositorio_insertar($db,$data,$key) === ['id'=>$r['id'],'creado'=>false], 'reintento idempotente');
    cm_check(contacto_repositorio_insertar($db,$data,contacto_repositorio_clave())['creado'], 'mismo contenido con identificador nuevo');
    $runner = <<<'PHP'
$root=$argv[1];$in=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
require $root.'/config/database.php';require $root.'/includes/contact_repository.php';
$db=obtener_conexion();if(!str_starts_with($db->query('SELECT DATABASE()')->fetchColumn(),'tmp_contact_repo_'))exit(2);
echo json_encode(contacto_repositorio_insertar($db,$in['data'],$in['key']));
PHP;
    $concurrentKey = contacto_repositorio_clave();
    for ($i=0;$i<2;$i++) {
        $proc = proc_open([PHP_BINARY,'-r',$runner,$root],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_new_console'=>false]);
        if (!is_resource($proc)) throw new RuntimeException('Proceso de prueba no disponible.');
        $children[] = [$proc,$pipes];
    }
    foreach ($children as [$proc,$pipes]) { fwrite($pipes[0],json_encode(['data'=>$data,'key'=>$concurrentKey],JSON_THROW_ON_ERROR)); fclose($pipes[0]); }
    $results=[];
    foreach ($children as [$proc,$pipes]) {
        stream_set_timeout($pipes[1],15); stream_set_timeout($pipes[2],15);
        $out=stream_get_contents($pipes[1],4096);$err=stream_get_contents($pipes[2],4096);
        fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);
        if($exit!==0 || $err!=='')throw new RuntimeException('Falló proceso aislado; detalles omitidos.');
        $results[]=json_decode($out,true,32,JSON_THROW_ON_ERROR);
    }
    $children=[];
    cm_check($results[0]['id']===$results[1]['id'] && (int)$results[0]['creado']+(int)$results[1]['creado']===1,'dos conexiones concurrentes crean un único mensaje');
    cm_check(contacto_repositorio_contar($observer)===4,'conteo incluye legado y tres envíos distintos');
    cm_check(contacto_repositorio_contar($observer,'en_seguimiento')===0 && contacto_repositorio_contar($observer,'atendido')===0,'estados de consulta compatibles');
    $observer=null;$success=true;
} finally {
    foreach ($children as [$proc,$pipes]) { foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe); if(is_resource($proc)){proc_terminate($proc);proc_close($proc);} }
    $db=null;
    putenv($originalName===false?'DB_NAME':'DB_NAME='.$originalName);
    if ($created) {
        // Solo el nombre aleatorio creado y verificado por esta ejecución; nunca la base municipal.
        $source->exec('DROP DATABASE `'.$name.'`');
        $s=$source->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);
        cm_check((int)$s->fetchColumn()===0,'base temporal eliminada');
    }
    cm_check($before===[$source->query('SHOW CREATE TABLE mensajes_contacto')->fetch(PDO::FETCH_NUM)[1],(int)$source->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn()],'estructura y conteo municipales intactos');
    cm_check((int)$source->query('SELECT 1')->fetchColumn()===1,'MariaDB responde al finalizar');
}
if(!$success)exit(1);
echo 'TOTAL '.$checks.' comprobaciones MariaDB'.PHP_EOL;
