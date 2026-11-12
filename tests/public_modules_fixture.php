<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Disposable source snapshot + SQLite memory. No municipal configuration is loaded.
require __DIR__ . '/tramites_public_support.php';
class PublicCatalogFixturePDO extends TramitesPublicTestPDO {
    public array $failTables=[];
    public int $projectGalleryQueries=0;
    public bool $failProjectGallery=false;
    private function checkQuery(string $query):void {
        if (str_starts_with($query, 'SELECT ap.proyecto_id, a.id,')) {
            $this->projectGalleryQueries++;
            if ($this->failProjectGallery) throw new PDOException('SECRET_GALLERY_FAILURE');
        }
        foreach($this->failTables as $table) if(preg_match('/\b'.preg_quote($table,'/').'\b/',$query))throw new PDOException('SECRET_FAILURE');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {$this->checkQuery($query);return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {$this->checkQuery($query);return parent::query($query,$fetchMode,...$args);}
}
$case = json_decode($argv[1] ?? '{}', true, 16, JSON_THROW_ON_ERROR);
$route = $case['route'] ?? '';
$routes = ['proyectos.php','proyecto.php','programas.php','programa.php','noticias.php','servicios.php','tramite.php'];
if (!in_array($route, $routes, true)) throw new RuntimeException('Unsupported fixture route');
$fixture = new PublicCatalogFixturePDO();
$fixture->exec("ALTER TABLE archivos ADD ruta TEXT; ALTER TABLE archivos ADD nombre_almacenado TEXT;
 ALTER TABLE archivos ADD texto_alternativo TEXT; ALTER TABLE archivos ADD nombre_original TEXT;
 ALTER TABLE archivos ADD mime_type TEXT;
 CREATE TABLE proyectos(id INTEGER,titulo TEXT,resumen TEXT,descripcion TEXT,ubicacion TEXT,fecha_inicio TEXT,fecha_finalizacion TEXT,orden INTEGER,created_at TEXT,visible INTEGER);
 CREATE TABLE programas(id INTEGER,titulo TEXT,slug TEXT,resumen TEXT,descripcion TEXT,orden INTEGER,updated_at TEXT,visible INTEGER);
 CREATE TABLE noticias(id INTEGER,titulo TEXT,slug TEXT,resumen TEXT,contenido TEXT,fecha_publicacion TEXT,orden INTEGER,visible INTEGER);
 CREATE TABLE publicaciones_facebook(id INTEGER,url_publicacion TEXT,titulo_descripcion TEXT,fecha_publicacion TEXT,orden INTEGER,visible INTEGER);
 CREATE TABLE publicaciones_facebook_secciones(publicacion_facebook_id INTEGER,seccion TEXT);");
foreach (['proyectos'=>'proyecto','programas'=>'programa','noticias'=>'noticia'] as $module=>$singular) {
    $fixture->exec("CREATE TABLE archivos_$module(archivo_id INTEGER,{$singular}_id INTEGER,es_principal INTEGER,orden INTEGER)");
}
$payload = 'Sintético <script>alert(1)</script> & ' . str_repeat('Palabra ', 8);
for ($i=1;$i<=28;$i++) {
    $visible=$i===28?0:1;
    $title=$i===28?'OCULTO_NO_PUBLICAR':($i===1?$payload:'Registro sintético '.$i);
    $s=$fixture->prepare('INSERT INTO proyectos VALUES(?,?,?,?,?,?,?,?,?,?)');
    $s->execute([$i,$title,'Resumen sintético','Descripción <img src=x onerror=alert(1)> segura.','Ubicación sintética','2026-01-01',null,$i,'2026-01-01',$visible]);
    $s=$fixture->prepare('INSERT INTO programas VALUES(?,?,?,?,?,?,?,?)');$s->execute([$i,$title,'programa-'.$i,'Resumen sintético',"Descripción <script>alert(1)</script>\nSegunda línea",$i,'2026-01-01',$visible]);
    $s=$fixture->prepare('INSERT INTO noticias VALUES(?,?,?,?,?,?,?,?)');$s->execute([$i,$title,'noticia-'.$i,'Resumen sintético',"Contenido <script>alert(1)</script>\nSegunda línea",'2026-01-01 10:00:00',$i,$visible]);
    $s=$fixture->prepare('INSERT INTO documentos VALUES(?,?,?,?,?,?,?)');$s->execute([$i+100,null,$title,'Documento sintético','Actas',$visible,$i]);
}
$fixture->exec("INSERT INTO publicaciones_facebook VALUES(1,'https://www.facebook.com/example/posts/123','FACEBOOK_NOTICIAS','2026-01-01 10:00:00',0,1);
 INSERT INTO publicaciones_facebook VALUES(2,'https://www.facebook.com/example/posts/456','FB_OCULTO','2026-01-01 10:00:00',0,0);
 INSERT INTO publicaciones_facebook VALUES(3,'https://www.facebook.com/example/posts/789','FB_SOLO_INICIO','2026-01-01 10:00:00',0,1);
 INSERT INTO publicaciones_facebook_secciones VALUES(1,'noticias');INSERT INTO publicaciones_facebook_secciones VALUES(2,'noticias');INSERT INTO publicaciones_facebook_secciones VALUES(3,'inicio');");
for($i=4;$i<=11;$i++){
    $s=$fixture->prepare('INSERT INTO publicaciones_facebook VALUES(?,?,?,?,?,1)');$s->execute([$i,'https://www.facebook.com/example/posts/'.(1000+$i),'OMM sintética '.$i,'2026-01-01 10:00:00',$i]);
    $s=$fixture->prepare("INSERT INTO publicaciones_facebook_secciones VALUES(?,'omm')");$s->execute([$i]);
}
if ($case['empty'] ?? false) foreach (['proyectos','programas','noticias','publicaciones_facebook','tramites','documentos'] as $table) $fixture->exec('DELETE FROM '.$table);
if ($case['small'] ?? false) $fixture->exec('DELETE FROM proyectos WHERE id>3 AND visible=1');
foreach($case['counts']??[] as $table=>$count){
    if(!in_array($table,['proyectos','programas','noticias','tramites','documentos'],true)||!is_int($count)||$count<0||$count>27)throw new RuntimeException('Invalid fixture count');
    $s=$fixture->prepare('DELETE FROM '.$table.' WHERE visible=1 AND id NOT IN (SELECT id FROM '.$table.' WHERE visible=1 ORDER BY id LIMIT :n)');$s->bindValue(':n',$count,PDO::PARAM_INT);$s->execute();
}
$root=dirname(__DIR__);$temp=sys_get_temp_dir().'/public-modules-'.bin2hex(random_bytes(10));
$madeFiles=[];$madeDirs=[];
$mkdir=static function(string $p)use(&$madeDirs):void { if(!mkdir($p,0700))throw new RuntimeException('Fixture directory failed');$madeDirs[]=$p; };
$write=static function(string $p,string $bytes)use(&$madeFiles):void { $h=fopen($p,'x+b');if(!$h)throw new RuntimeException('Fixture collision');$madeFiles[]=$p;try{if(fwrite($h,$bytes)!==strlen($bytes)||!fflush($h))throw new RuntimeException('Fixture write failed');}finally{fclose($h);} };
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII=',true);
$copies=['pages/'.$route,'includes/header.php','includes/footer.php','includes/image_paths.php','includes/image_variants.php','includes/facebook_post.php','includes/facebook_publications.php','includes/facebook_urls.php','includes/tramites_public.php','includes/documents_public.php','includes/document_paths.php'];
if (in_array($route, ['proyectos.php', 'proyecto.php'], true)) { $copies[] = 'includes/project_content.php'; $copies[] = 'includes/project_images.php'; }
$hashes=[];
try {
    $mkdir($temp);foreach(['pages','includes','config','uploads']as$d)$mkdir($temp.'/'.$d);
    foreach($copies as $rel){$write($temp.'/'.$rel,file_get_contents($root.'/'.$rel));if(hash_file('sha256',$temp.'/'.$rel)!==hash_file('sha256',$root.'/'.$rel))throw new RuntimeException('Snapshot mismatch');$hashes[$rel]=hash_file('sha256',$temp.'/'.$rel);}
    foreach(['proyectos','programas','noticias']as$idx=>$module){
        $mkdir($temp.'/uploads/'.$module);
        foreach([1,2]as$n){$name=str_repeat((string)($idx+1),31).$n.'.png';$rel='uploads/'.$module.'/'.$name;$write($temp.'/'.$rel,$png);
            $id=1000+$idx*10+$n;$s=$fixture->prepare('INSERT INTO archivos(id,tamano_bytes,ruta,nombre_almacenado,texto_alternativo,nombre_original,mime_type) VALUES(?,?,?,?,?,?,?)');$s->execute([$id,strlen($png),$rel,$name,'Imagen sintética <segura>','sintetica.png','image/png']);
            $s=$fixture->prepare('INSERT INTO archivos_'.$module.' VALUES(?,?,?,?)');$s->execute([$id,1,$n===1?1:0,$n]);
        }
    }
    if (isset($case['project_images'])) {
        foreach ($case['project_images'] as $owner => $count) {
            $owner = (int) $owner;
            if ($owner < 1 || $owner > 28 || !is_int($count) || $count < 0 || $count > 8) throw new RuntimeException('Invalid image fixture');
            $fixture->exec('DELETE FROM archivos_proyectos WHERE proyecto_id = ' . $owner);
            for ($n = 1; $n <= $count; $n++) {
                $name = sprintf('%032x', 50000 + $owner * 10 + $n) . '.png';
                $rel = 'uploads/proyectos/' . $name;
                $write($temp . '/' . $rel, $png);
                $fileId = 50000 + $owner * 10 + $n;
                $s = $fixture->prepare('INSERT INTO archivos(id,tamano_bytes,ruta,nombre_almacenado,texto_alternativo) VALUES(?,?,?,?,?)');
                $s->execute([$fileId, strlen($png), $rel, $name, "Foto $owner/$n <segura>"]);
                $s = $fixture->prepare('INSERT INTO archivos_proyectos VALUES(?,?,?,?)');
                $principal = $n === 1 && !($case['unmarked_main'] ?? false) ? 1 : 0;
                $s->execute([$fileId, $owner, $principal, $count - $n]);
                if ($n === 2 && ($case['duplicate_extra'] ?? false)) $s->execute([$fileId, $owner, 0, $count - $n]);
                if ($n === 2 && ($case['unsafe_extra'] ?? false)) {
                    $fixture->exec('UPDATE archivos SET ruta = \'../config/database.php\' WHERE id = ' . $fileId);
                }
                if ($n === 1 && ($case['missing_main'] ?? false)) {
                    $fixture->exec('UPDATE archivos SET ruta = \'uploads/proyectos/00000000000000000000000000000000.png\', nombre_almacenado = \'00000000000000000000000000000000.png\' WHERE id = ' . $fileId);
                }
            }
        }
    }
    if (isset($case['project_texts'])) {
        foreach ($case['project_texts'] as $id => $texts) {
            $s = $fixture->prepare('UPDATE proyectos SET resumen=?, descripcion=? WHERE id=?');
            $s->execute([$texts[0], $texts[1], (int) $id]);
        }
    }
    $fail=($case['fail']??false) ? 'throw new PDOException("SECRET_FAILURE");' : 'return $fixture;';
    $write($temp.'/config/database.php','<?php function obtener_conexion(): PDO { global $fixture;'.$fail.'}');
    if($route==='servicios.php'){
        require_once $temp.'/includes/documents_public.php';
        // These IDs yield no visible row: no private path or PDF is opened.
        if(documentos_publicos_abrir($fixture,128)!==null || documentos_publicos_abrir($fixture,999999)!==null)throw new RuntimeException('Hidden/missing document exposed');
    }
    foreach($case['fail_tables']??[]as$table){if(!in_array($table,['documentos','tramites','programas','publicaciones_facebook'],true))throw new RuntimeException('Invalid failure table');}
    $fixture->failTables=$case['fail_tables']??[];
    $fixture->failProjectGallery=(bool)($case['fail_project_gallery']??false);
    $_GET=$case['get']??[];$_SERVER['SCRIPT_NAME']='/municipalidad_la_libertad/pages/'.$route;http_response_code(200);
    $error=null;
    ob_start();try{require $temp.'/pages/'.$route;}catch(Throwable $e){$error=['type'=>get_class($e),'message'=>$e->getMessage(),'line'=>$e->getLine()];}finally{$html=ob_get_clean();}
    echo json_encode(['status'=>http_response_code(),'html'=>$html,'error'=>$error,'snapshot_hashes'=>$hashes,'project_gallery_queries'=>$fixture->projectGalleryQueries],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} finally {
    foreach(array_reverse($madeFiles)as$p)if(!unlink($p))throw new RuntimeException('Fixture file cleanup failed');
    foreach(array_reverse($madeDirs)as$p)if(!rmdir($p))throw new RuntimeException('Fixture directory cleanup failed');
}
