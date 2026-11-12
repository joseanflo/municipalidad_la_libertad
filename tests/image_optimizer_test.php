<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

if (!extension_loaded('gd')) {
    require __DIR__ . '/../admin/includes/image_optimizer.php';
    try { admin_imagen_optimizador_comprobar(); throw new RuntimeException('Missing GD accepted'); }
    catch (ImageOptimizerUnavailable) { echo "PASS absence of GD distinguished; no files or database created.\n"; exit; }
}

$root = dirname(__DIR__);
$temp = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . '.image-optimizer-' . bin2hex(random_bytes(12));
$owned = []; $dirs = []; $checks = 0; $visuals = [];
$keepVisuals = in_array('--keep-visuals', $argv, true);
$oldFlag = getenv('MUNICIPAL_IMAGE_VARIANTS');
$previousErrorLog = ini_get('error_log');
function image_check(bool $ok, string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }
function obtener_conexion(): PDO { return $GLOBALS['image_test_pdo']; }
class ImageTestPDO extends PDO {
    public bool $uncertainRollback = false;
    public bool $failDeleteOriginal = false;
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if ($this->failDeleteOriginal && str_starts_with($query, 'DELETE FROM archivos WHERE')) throw new PDOException('Synthetic deletion failure');
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
    public function rollBack(): bool {
        if ($this->uncertainRollback) throw new PDOException('Synthetic uncertain rollback');
        return parent::rollBack();
    }
}
$mkdir = static function (string $path) use (&$dirs): void { if (!mkdir($path, 0700)) throw new RuntimeException('Temporary mkdir failed'); $dirs[] = $path; };
$write = static function (string $path, string $bytes) use (&$owned): void {
    $h = fopen($path, 'x+b'); if (!$h) throw new RuntimeException('Temporary file collision'); $owned[] = $path;
    try { if (fwrite($h, $bytes) !== strlen($bytes) || !fflush($h)) throw new RuntimeException('Temporary write failed'); } finally { fclose($h); }
};
try {
    $mkdir($temp);
    $temp = realpath($temp);
    if (!is_string($temp)) throw new RuntimeException('Cannot canonicalize synthetic root');
    $dirs[0] = $temp;
    $owned[] = $temp . '/test-errors.log'; ini_set('error_log', $temp . '/test-errors.log');
    foreach (['includes','admin','admin/includes','uploads','uploads/proyectos','uploads/programas','uploads/noticias'] as $dir) $mkdir($temp . '/' . $dir);
    foreach (['includes/image_paths.php','includes/image_variants.php','admin/includes/image_optimizer.php','admin/includes/image_repository.php'] as $relative) $write($temp . '/' . $relative, file_get_contents($root . '/' . $relative));
    require $temp . '/admin/includes/image_repository.php';
    putenv('MUNICIPAL_IMAGE_VARIANTS=1');
    admin_imagen_optimizador_comprobar();
    $pdo = new ImageTestPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $GLOBALS['image_test_pdo'] = $pdo;
    $pdo->exec('PRAGMA foreign_keys=ON; CREATE TABLE archivos(id INTEGER PRIMARY KEY, ruta TEXT, nombre_almacenado TEXT, mime_type TEXT, hash_archivo TEXT UNIQUE)');
    // SQLite counterpart only: this does not certify the MariaDB migration/locking.
    $pdo->exec('CREATE TABLE archivo_variantes(id INTEGER PRIMARY KEY, archivo_id INTEGER REFERENCES archivos(id) ON DELETE RESTRICT, version INTEGER, perfil INTEGER, ruta TEXT, nombre_almacenado TEXT UNIQUE, mime_type TEXT, ancho INTEGER, alto INTEGER, tamano_bytes INTEGER, hash_archivo TEXT, UNIQUE(archivo_id,version,perfil))');
    foreach (['proyectos'=>'proyecto','programas'=>'programa','noticias'=>'noticia'] as $module=>$singular) $pdo->exec("CREATE TABLE archivos_$module(archivo_id INTEGER, {$singular}_id INTEGER, es_principal INTEGER, orden INTEGER)");
    $pdo->exec('CREATE TABLE documentos(archivo_id INTEGER)');
    $gradient = imagecreatetruecolor(1800, 1200);
    for ($y = 0; $y < 1200; $y++) imageline($gradient, 0, $y, 1799, $y, imagecolorallocate($gradient, (int)($y/1200*200), 110, 90));
    for ($x = 0; $x < 1800; $x += 70) { imagefilledellipse($gradient, $x, 600, 180, 180, imagecolorallocate($gradient, 220, 180, 70)); }
    imagestring($gradient, 5, 100, 100, 'MUNICIPALIDAD - MUESTRA SINTETICA SIN DATOS REALES', imagecolorallocate($gradient, 255, 255, 255));
    $source = $temp . '/uploads/proyectos/' . str_repeat('a', 32) . '.jpg'; $owned[] = $source;
    imagejpeg($gradient, $source, 95); imagedestroy($gradient);
    $sourceHash = hash_file('sha256', $source); $generated = [];
    $variants = admin_imagen_generar_variantes($source, $generated); $owned = array_merge($owned, $generated);
    image_check(count($variants) >= 1 && count($variants) <= 3, 'JPEG useful profiles missing');
    image_check(hash_file('sha256', $source) === $sourceHash, 'Original modified');
    foreach ($variants as $v) {
        image_check($v['ancho'] <= 1800 && $v['alto'] === (int)round(1200*$v['ancho']/1800), 'Proportion/upscale');
        image_check($v['tamano'] < filesize($source) && $v['hash'] === hash_file('sha256', dirname($source).'/'.$v['nombre']), 'Size/hash mismatch');
    }
    if ($keepVisuals) {
        foreach (['antes' => $source, 'despues' => dirname($source).'/'.$variants[array_key_last($variants)]['nombre']] as $label => $path) {
            $preview = $temp . '/comparacion-' . $label . '.png';
            $img = $label === 'antes' ? imagecreatefromjpeg($path) : imagecreatefromwebp($path);
            imagepng($img, $preview); imagedestroy($img); $owned[] = $preview; $visuals[] = $preview;
        }
    }
    // Transparent small PNG: lossless, no upscaling and only one width.
    $small = imagecreatetruecolor(90, 60); imagealphablending($small, false); imagesavealpha($small, true);
    imagefilledrectangle($small, 0, 0, 89, 59, imagecolorallocatealpha($small, 0, 0, 0, 127));
    imagefilledrectangle($small, 20, 20, 70, 40, imagecolorallocatealpha($small, 40, 180, 120, 35));
    $png = $temp . '/uploads/programas/' . str_repeat('b',32) . '.png'; $owned[] = $png; imagepng($small, $png, 0);
    $new = []; $transparent = admin_imagen_generar_variantes($png, $new); $owned = array_merge($owned, $new);
    image_check(count($transparent) === 1, 'Small source duplicated/upscaled or transparency not exercised');
    if ($transparent) {
        $decoded = imagecreatefromwebp(dirname($png).'/'.$transparent[0]['nombre']);
        image_check(imagesx($decoded) === 90 && imagesy($decoded) === 60, 'Small image dimensions changed');
        image_check(imagecolorat($decoded,30,30) === imagecolorat($small,30,30) && imagecolorat($decoded,0,0) === imagecolorat($small,0,0), 'Transparency/lossless pixels changed'); imagedestroy($decoded);
    }
    imagedestroy($small);
    $webp = $temp . '/uploads/noticias/' . str_repeat('c',32) . '.webp'; $owned[] = $webp; copy(dirname($source).'/'.$variants[array_key_last($variants)]['nombre'], $webp);
    $new = []; $webpVariants = admin_imagen_generar_variantes($webp, $new); $owned = array_merge($owned, $new);
    foreach ($webpVariants as $v) image_check($v['ancho'] <= 1600, 'WebP upscaled');
    // Real EXIF Orientation=6 in a synthetic JPEG.
    $image = imagecreatetruecolor(200,100); imagefilledrectangle($image,0,0,199,99,imagecolorallocate($image,40,80,200));
    ob_start(); imagejpeg($image,null,95); $jpeg=ob_get_clean(); imagedestroy($image);
    $exif = "Exif\0\0II\x2a\0" . pack('V',8) . pack('v',1) . pack('vvV',0x112,3,1) . pack('v',6) . "\0\0" . pack('V',0);
    $oriented = $temp . '/uploads/proyectos/' . str_repeat('d',32) . '.jpg'; $write($oriented, substr($jpeg,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($jpeg,2));
    $new = []; $rotated = admin_imagen_generar_variantes($oriented,$new); $owned=array_merge($owned,$new);
    image_check(count($rotated)===1 && $rotated[0]['ancho']===100 && $rotated[0]['alto']===200, 'EXIF orientation not corrected');
    $matrices = [1=>[[1,2,3],[4,5,6]],2=>[[3,2,1],[6,5,4]],3=>[[6,5,4],[3,2,1]],4=>[[4,5,6],[1,2,3]],5=>[[1,4],[2,5],[3,6]],6=>[[4,1],[5,2],[6,3]],7=>[[6,3],[5,2],[4,1]],8=>[[3,6],[2,5],[1,4]]];
    foreach($matrices as$orientation=>$expected){
        $matrix=imagecreatetruecolor(3,2);for($y=0;$y<2;$y++)for($x=0;$x<3;$x++)imagesetpixel($matrix,$x,$y,(1+$x+3*$y)<<16);
        $matrix=admin_imagen_orientar($matrix,$orientation);$actual=[];for($y=0;$y<imagesy($matrix);$y++){ $line=[];for($x=0;$x<imagesx($matrix);$x++)$line[]=imagecolorat($matrix,$x,$y)>>16;$actual[]=$line; }imagedestroy($matrix);
        image_check($actual===$expected,'EXIF reflection/rotation incorrect');
    }
    $bad=$temp.'/uploads/proyectos/'.str_repeat('e',32).'.jpg';$write($bad,'not an image');
    try { $new=[];admin_imagen_generar_variantes($bad,$new);image_check(false,'Corrupt image accepted'); } catch(ImageOptimizerFailure){$checks++;}
    $truncated=$temp.'/uploads/programas/'.str_repeat('1',32).'.png';$write($truncated,substr(file_get_contents($png),0,33));
    try{$new=[];admin_imagen_generar_variantes($truncated,$new);image_check(false,'Header-only image accepted');}catch(ImageOptimizerFailure){$checks++;}
    try {admin_imagen_presupuesto(100000,100000);image_check(false,'Excessive dimensions accepted');}catch(ImageOptimizerResourceLimit){$checks++;}
    $memory=ini_get('memory_limit');ini_set('memory_limit',(string)(memory_get_usage(true)+1048576));
    try{admin_imagen_presupuesto(1000,1000);image_check(false,'Resource budget ignored');}catch(ImageOptimizerResourceLimit){$checks++;}finally{ini_set('memory_limit',$memory);}
    $animated=$temp.'/uploads/programas/'.str_repeat('f',32).'.png';
    $bytes=file_get_contents($png);$chunk='acTL'.pack('NN',2,0);$write($animated,substr($bytes,0,33).pack('N',8).$chunk.pack('N',crc32($chunk)).substr($bytes,33));
    try{$new=[];admin_imagen_generar_variantes($animated,$new);image_check(false,'Animation silently flattened');}catch(ImageOptimizerUnsupported){image_check($new===[],'Animated derivative written');}
    $animatedWebp=$temp.'/uploads/noticias/'.str_repeat('2',32).'.webp';$chunk='VP8X'.pack('V',10)."\x02\0\0\0\0\0\0\0\0\0";$write($animatedWebp,'RIFF'.pack('V',strlen($chunk)+4).'WEBP'.$chunk);
    image_check(admin_imagen_es_animada($animatedWebp,'image/webp'),'WebP animation flag missed');
    // Persist original + variants in isolated memory, using production field contract.
    $relative='uploads/proyectos/'.basename($source);
    $s=$pdo->prepare('INSERT INTO archivos VALUES(1,?,?,?,?)');$s->execute([$relative,basename($source),'image/jpeg',$sourceHash]);
    $pdo->beginTransaction(); admin_imagen_variantes_registrar($pdo,1,'proyectos',$variants); $pdo->commit();
    $pdo->beginTransaction();
    try { admin_imagen_variantes_registrar($pdo,1,'proyectos',$variants); image_check(false,'Duplicate variant set accepted'); }
    catch(PDOException){$checks++;}finally{$pdo->rollBack();}
    $file=['ruta'=>$relative,'nombre_almacenado'=>basename($source)];
    $url=archivos_imagen_url_segura($file,'../');
    image_check($url!== '../'.$relative && str_contains(archivos_imagen_atributos_publicos($url,'100vw'),'srcset='),'Public variants/attributes missing');
    putenv('MUNICIPAL_IMAGE_VARIANTS=0');image_check(archivos_imagen_url_segura($file,'../')==='../'.$relative,'Disabled mode changed original');putenv('MUNICIPAL_IMAGE_VARIANTS=1');
    // Shared file is not deleted; reusing its hash creates no additional derivative.
    $reusePaths=[];$pdo->beginTransaction();
    $reused=admin_imagenes_asociar_lote($pdo,[['hash'=>$sourceHash,'mime'=>'image/jpeg']],1,'programas',99,$reusePaths);$pdo->commit();
    image_check($reused['added']===1 && $reusePaths===[] && (int)$pdo->query('SELECT COUNT(*) FROM archivo_variantes')->fetchColumn()===count($variants),'Cross-module reuse duplicated physical variants');
    $pdo->exec('INSERT INTO archivos_proyectos VALUES(1,3,1,0)');
    $pdo->beginTransaction();$pdo->exec('DELETE FROM archivos_proyectos WHERE proyecto_id=3');
    image_check(admin_archivos_preparar_limpieza($pdo,1)['estado']==='en_uso','Replacing one reference removed shared bundle');$pdo->rollBack();
    $pdo->exec('DELETE FROM archivos_proyectos');$pdo->beginTransaction();
    image_check(admin_archivos_preparar_limpieza($pdo,1)['estado']==='en_uso','Shared source removed');$pdo->rollBack();
    $pdo->exec('DELETE FROM archivos_programas');
    $pdo->beginTransaction();$cleanup=admin_archivos_preparar_limpieza($pdo,1);foreach(array_merge([$cleanup],$cleanup['variantes'])as$item)if($item['ruta_temporal'])$owned[]=$item['ruta_temporal'];
    image_check(!is_file($source)&&count($cleanup['variantes'])===count($variants),'Bundle not staged');
    image_check(admin_archivos_recuperar_operacion($pdo,$cleanup,[])&&is_file($source),'Rollback did not restore bundle');
    foreach($variants as$v)image_check(is_file(dirname($source).'/'.$v['nombre']),'Variant not restored');
    // A failure after staging restores files, and DB rollback restores the metadata.
    $pdo->beginTransaction();$pdo->failDeleteOriginal=true;
    try{admin_archivos_preparar_limpieza($pdo,1);image_check(false,'Injected delete failure ignored');}catch(PDOException){$checks++;}finally{$pdo->failDeleteOriginal=false;$pdo->rollBack();}
    image_check(is_file($source)&&$pdo->query('SELECT COUNT(*) FROM archivo_variantes')->fetchColumn()==count($variants),'Deletion failure lost bundle');
    // An uncertain rollback must preserve every physical file.
    $pdo->beginTransaction();$pdo->uncertainRollback=true;
    image_check(!admin_archivos_recuperar_operacion($pdo,null,[$source])&&is_file($source),'Uncertain rollback deleted file');$pdo->uncertainRollback=false;$pdo->rollBack();
    $pdo->beginTransaction();$cleanup=admin_archivos_preparar_limpieza($pdo,1);foreach(array_merge([$cleanup],$cleanup['variantes'])as$item)if($item['ruta_temporal'])$owned[]=$item['ruta_temporal'];$pdo->commit();
    $blocked=$cleanup['variantes'][0]['ruta_temporal'];unlink($blocked);mkdir($blocked);
    try { image_check(!admin_archivos_finalizar_limpieza($cleanup),'Failed cleanup falsely approved'); }
    finally { if (!rmdir($blocked)) throw new RuntimeException('Synthetic blocked directory cleanup failed'); }
    image_check(admin_archivos_finalizar_limpieza($cleanup)&&!is_file($source),'Committed bundle cleanup retry failed');
    // Malformed cleanup cannot escape, and cannot report success.
    image_check(!admin_archivos_finalizar_limpieza(['ruta_original'=>__FILE__,'ruta_temporal'=>__FILE__]),'Unsafe cleanup approved');
    $s=$pdo->prepare('INSERT INTO archivos VALUES(2,?,?,?,?)');$s->execute(['uploads/programas/'.basename($png),basename($png),'image/png',hash_file('sha256',$png)]);
    $legacy=['ruta'=>'uploads/programas/'.basename($png),'nombre_almacenado'=>basename($png)];
    image_check(archivos_imagen_url_segura($legacy,'../')==='../'.$legacy['ruta'],'Legacy image without variants broke');
    $pdo->exec('DROP TABLE archivo_variantes');$log=$temp.'/resolver.log';$owned[]=$log;$oldLog=ini_get('error_log');ini_set('error_log',$log);
    try { image_check(archivos_imagen_url_segura($legacy,'./')==='./'.$legacy['ruta']&&str_contains(file_get_contents($log),'Public resolver failed'),'Missing migration not safely diagnosed'); }
    finally {ini_set('error_log',$oldLog);}
} finally {
    ini_set('error_log', $previousErrorLog);
    $oldFlag===false?putenv('MUNICIPAL_IMAGE_VARIANTS'):putenv('MUNICIPAL_IMAGE_VARIANTS='.$oldFlag);
    foreach(array_reverse(array_unique(array_merge($owned, $generated ?? [], $new ?? [])))as$path){
        if(in_array($path,$visuals,true)&&$keepVisuals)continue;
        $parent = realpath(dirname($path));
        if ($parent === false || (strcasecmp($parent,$temp)!==0 && strncasecmp($parent,$temp.DIRECTORY_SEPARATOR,strlen($temp)+1)!==0) || is_link($path)) throw new RuntimeException('Unsafe test cleanup');
        if(is_file($path)&&!unlink($path))throw new RuntimeException('Synthetic file cleanup failed');
    }
    foreach(array_reverse($dirs)as$dir){if($keepVisuals&&$dir===$temp)continue;if(!rmdir($dir))throw new RuntimeException('Synthetic directory not empty; left for review');}
}
echo "PASS $checks isolated image checks; cleanup completed. SQLite does not certify MariaDB concurrency or DDL.\n";
if($visuals)echo 'VISUALS '.json_encode($visuals,JSON_UNESCAPED_SLASHES)."\n";
