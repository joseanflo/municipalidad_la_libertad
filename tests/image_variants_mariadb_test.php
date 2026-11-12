<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Explicit opt-in. Never runs migrations against the configured municipal schema.
if (!in_array('--run-isolated', $argv, true) && ($argv[1] ?? '') !== '--child') {
    echo "Not executed. Use --run-isolated to create and remove a dedicated synthetic schema.\n"; exit;
}
require __DIR__ . '/../config/database.php';
try { $pdo = obtener_conexion(); }
catch (Throwable) { fwrite(STDERR, "MariaDB unavailable; no test schema created.\n"); exit(1); }
if (($argv[1] ?? '') === '--child') {
    [$schema, $token] = array_slice($argv, 2, 2);
    if (preg_match('/\Amunicipal_img_test_[a-f0-9]{24}\z/', $schema) !== 1) throw new RuntimeException('Invalid isolated schema');
    $pdo->exec('USE `' . $schema . '`');
    $owner = $pdo->query('SELECT token FROM test_owner')->fetchColumn();
    if (!is_string($owner) || !hash_equals($owner, $token) || $pdo->query('SELECT DATABASE()')->fetchColumn() !== $schema) throw new RuntimeException('Not this test database');
    $pdo->beginTransaction();
    try {
        $name = bin2hex(random_bytes(16)) . '.webp';
        $s = $pdo->prepare('INSERT INTO archivo_variantes(archivo_id,version,perfil,ruta,nombre_almacenado,mime_type,ancho,alto,tamano_bytes,hash_archivo) VALUES(1,1,480,?,?,\'image/webp\',480,320,1,?)');
        $s->execute(['uploads/proyectos/'.$name,$name,str_repeat('a',64)]);
        $pdo->commit(); echo 'inserted';
    } catch (PDOException $e) {
        $pdo->rollBack();
        if (($e->errorInfo[1] ?? null) !== 1062) throw $e;
        echo 'duplicate-rejected';
    }
    exit;
}
$schema = 'municipal_img_test_' . bin2hex(random_bytes(12));
$token = bin2hex(random_bytes(24));
$created = false; $children = [];
try {
    $pdo->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4'); $created = true;
    $pdo->exec('USE `' . $schema . '`');
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $schema) throw new RuntimeException('Isolation check failed');
    $pdo->exec('CREATE TABLE test_owner(token VARCHAR(48) NOT NULL)');
    $s=$pdo->prepare('INSERT INTO test_owner VALUES(?)');$s->execute([$token]);
    $pdo->exec('CREATE TABLE archivos(id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $sql=file_get_contents(__DIR__.'/../database/migrations/20261112_archivo_variantes.sql');
    $pdo->exec($sql); // Actual MariaDB migration, only inside the newly created schema.
    $pdo->exec('INSERT INTO archivos VALUES(1)');
    for($n=0;$n<2;$n++){
        $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--child',$schema,$token],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Child process failed');
        fclose($pipes[0]);$children[]=[$process,$pipes];
    }
    $results=[];
    foreach($children as[$process,$pipes]){
        $output=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($process)!==0||$error!=='')throw new RuntimeException('Concurrent child failed');
        $results[]=$output;
    }
    $children=[];sort($results);
    if($results!==['duplicate-rejected','inserted']||(int)$pdo->query('SELECT COUNT(*) FROM archivo_variantes')->fetchColumn()!==1)throw new RuntimeException('Uniqueness concurrency failure');
    $pdo->beginTransaction();$pdo->exec('DELETE FROM archivo_variantes');$pdo->rollBack();
    if((int)$pdo->query('SELECT COUNT(*) FROM archivo_variantes')->fetchColumn()!==1)throw new RuntimeException('Variant rollback failed');
    try{$pdo->exec('DELETE FROM archivos WHERE id=1');throw new RuntimeException('Unsafe cascading original deletion');}
    catch(PDOException $e){if(($e->errorInfo[1]??null)!==1451)throw $e;}
} finally {
    foreach($children as[$process,$pipes]){foreach([1,2]as$i)if(is_resource($pipes[$i]))fclose($pipes[$i]);if(is_resource($process))proc_close($process);}
    if($created){
        if($pdo->query('SELECT DATABASE()')->fetchColumn()!==$schema||$pdo->query('SELECT token FROM test_owner')->fetchColumn()!==$token)throw new RuntimeException('Cleanup ownership mismatch; schema retained for review');
        $pdo->exec('DROP DATABASE `' . $schema . '`');
        $s=$pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?');$s->execute([$schema]);
        if((int)$s->fetchColumn()!==0)throw new RuntimeException('Synthetic schema cleanup failed');
    }
}
echo "PASS MariaDB migration, concurrent profile uniqueness, rollback and restrictive original FK. Synthetic schema removed. No HTTP uploads exercised.\n";
