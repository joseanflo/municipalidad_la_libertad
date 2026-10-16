<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(($argv[1]??'')!=='--isolated'){echo "OMITIDA: requiere --isolated y base temporal propia.\n";exit;}
require_once dirname(__DIR__).'/config/database.php';
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
$root=dirname(__DIR__);$source=obtener_conexion();
if($source->query('SELECT DATABASE()')->fetchColumn()!=='municipalidad_la_libertad')throw new RuntimeException('Origen inesperado.');
function users_snapshot(PDO $p):string{$data=[];foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$t)$data[$t]=[$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1],$p->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn()];return hash('sha256',json_encode($data));}
$before=users_snapshot($source);$name='tmp_users_security_'.bin2hex(random_bytes(8));$created=false;$children=[];$original=getenv('DB_NAME');
try{
    if(!preg_match('/\Atmp_users_security_[a-f0-9]{16}\z/',$name))throw new RuntimeException();
    $s=$source->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);if($s->fetchColumn()!=0)throw new RuntimeException('Base preexistente.');
    $source->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created=true;putenv('DB_NAME='.$name);$p=obtener_conexion();
    foreach(['roles','usuarios']as$t){$ddl=$source->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1];if(str_contains($ddl,'`municipalidad_la_libertad`.'))throw new RuntimeException();if($t==='usuarios')$ddl=preg_replace('/^  `auth_version`[^\n]*\n/m','',$ddl);$p->exec($ddl);}
    $p->exec("INSERT INTO roles(id,nombre)VALUES(1,'Administrador'),(2,'Editor')");
    $s=$p->prepare("INSERT INTO usuarios(id,rol_id,nombre,correo,password_hash,estado)VALUES(?,?,'TEMP AISLADO',?,?,'activo')");
    foreach([1,2,3]as$id)$s->execute([$id,$id===3?2:1,'temporal'.$id.'@example.invalid',usuarios_password_hash(bin2hex(random_bytes(16)))]);
    $legacy=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $p->exec(file_get_contents($root.'/database/migrations/20261016_usuarios_auth_version.sql'));
    $after=$p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach($after as$i=>$row){if((int)$row['auth_version']!==0)throw new RuntimeException();unset($row['auth_version']);if($row!==$legacy[$i])throw new RuntimeException('Legado alterado.');}
    $fresh=file_get_contents($root.'/database/schema.sql');if(!str_contains($fresh,'auth_version BIGINT UNSIGNED NOT NULL DEFAULT 0'))throw new RuntimeException();
    if(preg_match('/CREATE TABLE IF NOT EXISTS usuarios \(.*?\) ENGINE=InnoDB[^\n]*\nCOMMENT=[^\n]*;/s',$fresh,$match)!==1)throw new RuntimeException('DDL nuevo no encontrado');
    $newDdl=str_replace(['CREATE TABLE IF NOT EXISTS usuarios','fk_usuarios_rol'],['CREATE TABLE usuarios_fresh','fk_usuarios_fresh_rol'],$match[0]);$p->exec($newDdl);
    $migrated=$p->query('SHOW CREATE TABLE usuarios')->fetch(PDO::FETCH_NUM)[1];$clean=$p->query('SHOW CREATE TABLE usuarios_fresh')->fetch(PDO::FETCH_NUM)[1];
    $clean=str_replace(['`usuarios_fresh`','`fk_usuarios_fresh_rol`'],['`usuarios`','`fk_usuarios_rol`'],$clean);
    if(preg_replace('/ AUTO_INCREMENT=\d+/','',$migrated)!==preg_replace('/ AUTO_INCREMENT=\d+/','',$clean))throw new RuntimeException('DDL migrado distinto al esquema');
    $p->exec('DROP TABLE usuarios_fresh');
    echo "PASS migración aislada: versión cero y todas las cuentas/credenciales sintéticas conservadas\n";
    $worker= <<<'PHP'
require $argv[1].'/config/database.php';require $argv[1].'/admin/usuarios/includes/functions.php';
$p=obtener_conexion();if(!preg_match('/\Atmp_users_security_[a-f0-9]{16}\z/',$p->query('SELECT DATABASE()')->fetchColumn()))exit(2);
$p->exec('SET SESSION innodb_lock_wait_timeout=5');$p->beginTransaction();
try{
 if($argv[2]==='first'){
  usuarios_bloquear_cambio($p,1,2,'Administrador','inactivo');echo "LOCKED\n";fflush(STDOUT);usleep(900000);
  $s=$p->prepare('UPDATE usuarios SET estado=:estado WHERE id=:id');$s->execute(['estado'=>'inactivo','id'=>2]);$p->commit();echo 'changed';
 }else{
  // Establecer una instantánea antes de esperar al mutex: las lecturas de la guardia deben ser actuales.
  $p->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
  usuarios_bloquear_cambio($p,2,1,'Administrador','inactivo');
  $s=$p->prepare('UPDATE usuarios SET estado=:estado WHERE id=:id');$s->execute(['estado'=>'inactivo','id'=>1]);$p->commit();echo 'unsafe';
 }
}catch(DomainException){if($p->inTransaction())$p->rollBack();echo 'blocked';}
PHP;
    $start=function(string $mode)use($root,$worker,&$children){$process=proc_open([PHP_BINARY,'-r',$worker,$root,$mode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException();fclose($pipes[0]);$children[]=[$process,$pipes];return [$process,$pipes];};
    [$first,$a]=$start('first');if(trim((string)fgets($a[1]))!=='LOCKED')throw new RuntimeException('No se obtuvo bloqueo.');
    [$second,$b]=$start('second');$one=stream_get_contents($a[1]);$two=stream_get_contents($b[1]);
    if($one!=='changed'||$two!=='blocked')throw new RuntimeException('No se preservó la exclusión.');
    foreach($children as[$child,$pipes]){if(stream_get_contents($pipes[2])!=='')throw new RuntimeException('Error en proceso aislado.');fclose($pipes[1]);fclose($pipes[2]);if(proc_close($child)!==0)throw new RuntimeException();}$children=[];
    if((int)$p->query("SELECT COUNT(*) FROM usuarios WHERE rol_id=1 AND estado='activo'")->fetchColumn()!==1)throw new RuntimeException();
    echo "PASS dos conexiones concurrentes: una desactivación sintética y una operación rechazada, con Administrador activo conservado\n";
    foreach([['Editor','activo',false],['Administrador','inactivo',false],['Administrador','activo',true]]as[$role,$state,$delete]){
        $p->beginTransaction();$rejected=false;try{usuarios_bloquear_cambio($p,1,1,$role,$state,$delete);}catch(DomainException){$rejected=true;}finally{$p->rollBack();}if(!$rejected)throw new RuntimeException('Último Administrador desprotegido.');
    }
    echo "PASS último Administrador protegido frente a desactivación, degradación y eliminación\n";
    usuarios_cambiar_estado($p,2,'activo','0',['id'=>1,'rol'=>'Administrador','auth_version'=>0]);
    $stateWorker= <<<'PHP'
require $argv[1].'/config/database.php';require $argv[1].'/admin/usuarios/includes/functions.php';
$p=obtener_conexion();if(!preg_match('/\Atmp_users_security_[a-f0-9]{16}\z/',$p->query('SELECT DATABASE()')->fetchColumn()))exit(2);
usleep(200000);
try{usuarios_cambiar_estado($p,3-(int)$argv[2],'inactivo',$argv[4],['id'=>(int)$argv[2],'rol'=>'Administrador','auth_version'=>$argv[3]]);echo 'changed';}
catch(DomainException|UsuariosConflictoEdicion){echo 'blocked';}
PHP;
    foreach([[1,'0','1'],[2,'1','0']]as[$actorId,$version,$revision]){
        $child=proc_open([PHP_BINARY,'-r',$stateWorker,$root,(string)$actorId,$version,$revision],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($child))throw new RuntimeException();fclose($pipes[0]);$children[]=[$child,$pipes];
    }
    $results=[];foreach($children as[$child,$pipes]){$results[]=stream_get_contents($pipes[1]);if(stream_get_contents($pipes[2])!=='')throw new RuntimeException('Error de servicio aislado.');fclose($pipes[1]);fclose($pipes[2]);if(proc_close($child)!==0)throw new RuntimeException();}$children=[];sort($results);
    if($results!==['blocked','changed']||(int)$p->query("SELECT COUNT(*) FROM usuarios WHERE rol_id=1 AND estado='activo'")->fetchColumn()!==1)throw new RuntimeException('Concurrencia del servicio insegura.');
    echo "PASS servicio de estado: dos Administradores intentan desactivarse mutuamente; uno activo conservado\n";
}finally{
    foreach($children as[$child,$pipes]){proc_terminate($child);foreach([1,2]as$i)if(is_resource($pipes[$i]))fclose($pipes[$i]);proc_close($child);}
    putenv($original===false?'DB_NAME':'DB_NAME='.$original);
    if($created){$source->exec('DROP DATABASE `'.$name.'`');$s=$source->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);if($s->fetchColumn()!=0||users_snapshot($source)!==$before)throw new RuntimeException('Limpieza o integridad no confirmada.');echo "PASS base y cuentas sintéticas eliminadas; estructura y conteos municipales intactos\n";}
}
