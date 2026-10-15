<?php
declare(strict_types=1);
// Opt-in: nunca ejecutar automáticamente contra MariaDB al recorrer las suites unitarias.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--run-hidden-fixtures') { echo "Prueba de integración deshabilitada. Requiere --run-hidden-fixtures y autorización.\n"; exit; }
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/admin/tramites/includes/functions.php';

/** Usa la conexión central real; los hooks solo aíslan la prueba de visibilidad. */
class TramitesIntegrationPDO extends PDO
{
    public array $owned = [];
    public ?int $guardId = null;
    public string $mode = '';
    public bool $creating = false;
    public int $publicationChecks = 0;
    public int $hidingChecks = 0;
    public function __construct(public PDO $db, public PDO $observer, public string $marker, public array $baselineIds) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {return $this->db->prepare($query, $options);}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {return $fetchMode === null ? $this->db->query($query) : $this->db->query($query, $fetchMode, ...$fetchModeArgs);}
    public function lastInsertId(?string $name = null): string|false {return $this->db->lastInsertId($name);}
    public function inTransaction(): bool {return $this->db->inTransaction();}
    public function rollBack(): bool {return $this->db->rollBack();}
    public function assertOwned(int $id, bool $lock = false): array
    {
        if (isset($this->baselineIds[$id]) || !isset($this->owned[$id])) throw new RuntimeException('ID no pertenece a la prueba.');
        $s=$this->db->prepare('SELECT id,titulo,creador_id,visible FROM tramites WHERE id=:id'.($lock?' FOR UPDATE':''));$s->execute(['id'=>$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
        if (!$r || !str_starts_with($r['titulo'],$this->marker) || (int)$r['creador_id']!==$this->owned[$id]) throw new RuntimeException('Propiedad del registro temporal no verificable.');
        return $r;
    }
    public function visibleOutside(int $id): int
    {
        $s=$this->observer->prepare('SELECT visible FROM tramites WHERE id=:id');$s->execute(['id'=>$id]);return (int)$s->fetchColumn();
    }
    public function beginTransaction(): bool
    {
        $ok=$this->db->beginTransaction();
        try {
            if ($this->guardId !== null) $this->assertOwned($this->guardId,true);
            if ($this->mode==='hide' && $this->guardId !== null) {
                // Preparación no confirmada: el servicio real debe volver a ocultar antes del commit.
                $s=$this->db->prepare('UPDATE tramites SET visible=1 WHERE id=:id');$s->execute(['id'=>$this->guardId]);
                if ($this->visibleOutside($this->guardId)!==0) throw new RuntimeException('Temporal expuesto.');
                $this->hidingChecks++;
            }
            return $ok;
        } catch(Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function commit(): bool
    {
        if ($this->creating) {
            $id=(int)$this->db->lastInsertId();
            $s=$this->db->prepare('SELECT titulo,creador_id,visible FROM tramites WHERE id=:id');$s->execute(['id'=>$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if (!$r || isset($this->baselineIds[$id]) || !str_starts_with($r['titulo'],$this->marker) || (int)$r['visible']!==0) throw new RuntimeException('Creación temporal insegura.');
            // Registrar antes del commit para permitir limpieza incluso si falla su confirmación.
            $this->owned[$id]=(int)$r['creador_id'];
        }
        if ($this->mode==='publish' && $this->guardId!==null) {
            $r=$this->assertOwned($this->guardId);
            if((int)$r['visible']!==1 || $this->visibleOutside($this->guardId)!==0) throw new RuntimeException('Prueba de publicación no aislada.');
            $this->publicationChecks++;
            // No confirmar publicación: ningún temporal queda visible para otras conexiones.
            return $this->db->rollBack();
        }
        return $this->db->commit();
    }
}
function integration_check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo 'OK: '.$label.PHP_EOL;}
function integration_snapshot(PDO $p): array
{
    $result=[];$s=$p->query('SELECT * FROM tramites ORDER BY id');
    while($r=$s->fetch(PDO::FETCH_ASSOC))$result[(int)$r['id']]=hash('sha256',json_encode($r,JSON_THROW_ON_ERROR));
    return $result;
}
$p=null;$bridge=null;$baseline=[];$failure=null;$clean=true;
try {
    $p=obtener_conexion();$observer=obtener_conexion();
    integration_check($p->query('SELECT DATABASE()')->fetchColumn()==='municipalidad_la_libertad','base esperada');
    $engine=$p->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tramites'")->fetchColumn();
    integration_check($engine==='InnoDB','transacciones InnoDB');
    $actors=[];
    foreach($p->query("SELECT MIN(u.id) AS id,r.nombre AS rol FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id WHERE u.estado='activo' AND r.nombre IN ('Administrador','Editor') GROUP BY r.nombre")->fetchAll(PDO::FETCH_ASSOC) as $r) $actors[$r['rol']]=['id'=>(int)$r['id'],'rol'=>$r['rol']];
    integration_check(isset($actors['Administrador']),'Administrador activo disponible para limpieza');
    $baseline=integration_snapshot($p);
    $bridge=new TramitesIntegrationPDO($p,$observer,'__TEMP_TRAMITES_'.bin2hex(random_bytes(12)).'__',array_fill_keys(array_keys($baseline),true));
    foreach(['Administrador','Editor'] as $role) {
        if(!isset($actors[$role])) {echo 'LIMITACION: no hay Editor activo; permiso Editor cubierto por pruebas aisladas.\n';continue;}
        $actor=$actors[$role];$bridge->guardId=null;$bridge->creating=true;
        $input=array_replace(tramites_valores_iniciales(),['titulo'=>$bridge->marker.$role,'descripcion'=>'Registro TEMPORAL de prueba de integración. No es información municipal.']);
        try {$id=tramites_crear($bridge,$input,$actor);}finally{$bridge->creating=false;}
        $bridge->guardId=$id;
        $row=$bridge->assertOwned($id);
        integration_check((int)$row['visible']===0 && $bridge->visibleOutside($id)===0,$role.' crea con persistencia real y oculto');
        $row=tramites_obtener($observer,$id);
        foreach(['resumen','requisitos','procedimiento','oficina_responsable','horario_atencion','costo','plazo'] as $field)integration_check($row[$field]===null,$field.' opcional NULL');
        $input['titulo']=$bridge->marker.$role.' editado';$input['resumen']='Resumen temporal de prueba';$input['descripcion'].="\nEdición sintética.";$input['orden']='17';
        usleep(1100000);
        integration_check(tramites_actualizar($bridge,$id,$input,$actor),$role.' edita información y orden');
        $row=tramites_obtener($observer,$id);
        integration_check($row['titulo']===$input['titulo'] && $row['resumen']===$input['resumen'] && (int)$row['orden']===17 && (int)$row['visible']===0,'cambios confirmados desde segunda conexión');
        $updated=$row['updated_at'];usleep(1100000);
        integration_check(!tramites_actualizar($bridge,$id,$input,$actor),'guardar sin cambios detectado');
        integration_check(tramites_obtener($observer,$id)['updated_at']===$updated,'updated_at permanece idéntico tras esperar otro segundo');
        $invalid=$input;$invalid['titulo']='';
        try {tramites_actualizar($bridge,$id,$invalid,$actor);throw new RuntimeException('Se admitió título vacío.');}catch(InvalidArgumentException){echo "OK: obligatorio rechazado sin escritura\n";}
        $invalid=$input;$invalid['orden']='-1';
        try {tramites_actualizar($bridge,$id,$invalid,$actor);throw new RuntimeException('Se admitió orden inválido.');}catch(InvalidArgumentException){echo "OK: orden inválido rechazado\n";}
        $bridge->mode='publish';
        try {integration_check(tramites_visibilidad($bridge,$id,1,$actor),'publicar probado dentro de transacción revertida');}finally{$bridge->mode='';}
        integration_check($bridge->visibleOutside($id)===0,'publicación de prueba nunca confirmada');
        $bridge->mode='hide';
        try {integration_check(tramites_visibilidad($bridge,$id,0,$actor),'ocultar mediante servicio real');}finally{$bridge->mode='';}
        integration_check($bridge->visibleOutside($id)===0,'temporal confirmado oculto');
        if($role==='Editor') {
            try {tramites_eliminar($bridge,$id,$actor);throw new RuntimeException('Editor pudo eliminar.');}
            catch(DomainException){integration_check(tramites_obtener($observer,$id)!==null,'Editor no elimina en servicio real');}
        }
        $old=tramites_obtener($observer,$id)['resumen'];
        try {tramites_transaccion($bridge,static function() use($bridge,$id):void{$s=$bridge->prepare('UPDATE tramites SET resumen=:resumen WHERE id=:id');$s->execute(['resumen'=>'Cambio temporal a revertir','id'=>$id]);throw new RuntimeException('Fallo sintético interno');});throw new LogicException('Se admitió fallo.');}
        catch(RuntimeException $e){integration_check(str_contains($e->getMessage(),'revertidos') && !str_contains($e->getMessage(),'sintético'),'fallo y recuperación controlados sin detalles');}
        integration_check(tramites_obtener($observer,$id)['resumen']===$old,'rollback real conserva valor anterior');
    }
    integration_check($bridge->publicationChecks>0 && $bridge->hidingChecks>0,'pruebas de visibilidad ejecutadas');
} catch(Throwable $e) {$failure=$e;echo 'PRUEBA_FALLIDA: '.($e instanceof PDOException?'Error de MariaDB; detalles omitidos.':$e->getMessage()).PHP_EOL;}
finally {
    if($p instanceof PDO && $bridge instanceof TramitesIntegrationPDO) {
        $bridge->mode='';$bridge->creating=false;
        try {
            if($p->inTransaction() && !$p->rollBack())throw new RuntimeException('Rollback de limpieza no confirmado.');
            foreach(array_keys($bridge->owned) as $id) {
                if(tramites_obtener($p,$id)===null)continue;
                $bridge->guardId=$id;
                // beginTransaction verifica ID nuevo + marcador + creador bajo FOR UPDATE antes de borrar.
                tramites_eliminar($bridge,$id,$actors['Administrador']);
                integration_check(tramites_obtener($p,$id)===null,'Administrador elimina únicamente temporal ID '.$id);
            }
            integration_check(integration_snapshot($p)===$baseline,'todos los registros preexistentes conservan exactamente sus datos');
            echo 'TEMPORALES_RESTANTES=0'.PHP_EOL;
            echo 'MARIADB_RESPUESTA_FINAL='.$p->query('SELECT 1')->fetchColumn().PHP_EOL;
        } catch(Throwable $cleanup) {$clean=false;echo 'LIMPIEZA_NO_CONFIRMADA_IDS='.implode(',',array_keys($bridge->owned)).PHP_EOL;}
    }
}
if($failure!==null || !$clean)exit(1);
echo 'INTEGRACION_MARIADB_OK'.PHP_EOL;
