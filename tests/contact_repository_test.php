<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/contact_repository.php';
class ContactDuplicateStatement extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool
    {
        $e = new PDOException('SECRET duplicate SQL'); $e->errorInfo = ['23000',1062,'SECRET']; throw $e;
    }
}
class ContactRepositoryPDO extends PDO
{
    public string $fault = '';
    public int $queries = 0;
    public int $rollbacks = 0;
    public function __construct(bool $migrated = true)
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->exec('CREATE TABLE mensajes_contacto (id INTEGER PRIMARY KEY AUTOINCREMENT,nombre_completo TEXT,correo TEXT,asunto TEXT,mensaje TEXT,estado TEXT DEFAULT "nuevo",atendido_por INTEGER NULL,atendido_at TEXT NULL,fecha_recepcion TEXT DEFAULT CURRENT_TIMESTAMP,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP'.($migrated ? ',envio_hash TEXT NULL UNIQUE' : '').')');
    }
    public function beginTransaction(): bool { if ($this->fault === 'begin') return false; return parent::beginTransaction(); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries++;
        if ($this->fault === 'duplicate' && $this->queries === 1) $query .= ' AND 0=1';
        if ($this->fault === 'duplicate' && str_starts_with($query, 'INSERT')) return new ContactDuplicateStatement();
        if ($this->fault === 'read' || (str_starts_with($this->fault, 'insert') && str_starts_with($query, 'INSERT'))) throw new PDOException('SECRET SQL /private/path');
        return parent::prepare($query, $options);
    }
    public function commit(): bool
    {
        if ($this->fault === 'commit_false') return false;
        if ($this->fault === 'commit_throw') throw new PDOException('SECRET COMMIT');
        if ($this->fault === 'commit_uncertain') { parent::commit(); throw new PDOException('SECRET lost response'); }
        return parent::commit();
    }
    public function rollBack(): bool
    {
        $this->rollbacks++;
        if ($this->fault === 'insert_rollback_throw') throw new PDOException('SECRET ROLLBACK');
        if ($this->fault === 'insert_rollback_false') return false;
        return parent::rollBack();
    }
}
$count = 0;
function cr_check(bool $ok, string $label): void { global $count; if (!$ok) throw new RuntimeException($label); $count++; echo 'OK '.$label.PHP_EOL; }
function cr_error(callable $fn): Throwable { try { $fn(); } catch (Throwable $e) { cr_check(!str_contains($e->getMessage(), 'SECRET') && !str_contains($e->getMessage(), '/private'), 'error sin detalles internos'); return $e; } throw new RuntimeException('Se esperaba rechazo.'); }
$input = ['nombre' => 'Persona de prueba', 'correo' => 'test@example.invalid', 'asunto' => 'Prueba aislada', 'mensaje' => "Mensaje sintetico.\nSin datos personales."];
$p = new ContactRepositoryPDO(); $key = contacto_repositorio_clave();
cr_check(preg_match('/\A[a-f0-9]{64}\z/', $key) === 1, 'clave aleatoria de 256 bits');
$r = contacto_repositorio_insertar($p, $input, $key);
cr_check($r['creado'] && $r['id'] > 0 && !$p->inTransaction(), 'inserción confirmada');
$row = contacto_repositorio_obtener($p, $r['id']);
cr_check($row['nombre_completo'] === $input['nombre'] && $row['mensaje'] === $input['mensaje'] && $row['estado'] === 'nuevo', 'mapeo y estado inicial');
cr_check($row['atendido_por'] === null && $row['atendido_at'] === null, 'sin atención inventada');
cr_check(!array_key_exists('envio_hash', $row), 'consulta sin clave de idempotencia');
cr_check($p->query('SELECT envio_hash FROM mensajes_contacto')->fetchColumn() === hash('sha256', $key), 'solo hash almacenado');
$again = contacto_repositorio_insertar($p, $input, $key);
cr_check($again === ['id' => $r['id'], 'creado' => false] && contacto_repositorio_contar($p) === 1, 'reintento devuelve mismo registro');
cr_error(fn() => contacto_repositorio_insertar($p, array_replace($input, ['mensaje' => 'Contenido diferente de prueba']), $key));
cr_check(contacto_repositorio_contar($p) === 1, 'clave reutilizada no modifica mensaje');
cr_check(contacto_repositorio_insertar($p, $input, contacto_repositorio_clave())['creado'] && contacto_repositorio_contar($p) === 2, 'contenido idéntico con otra clave permitido');
$race = new ContactRepositoryPDO();$raceKey=contacto_repositorio_clave();$winner=contacto_repositorio_insertar($race,$input,$raceKey);
$race->queries=0;$race->fault='duplicate';
cr_check(contacto_repositorio_insertar($race,$input,$raceKey)===['id'=>$winner['id'],'creado'=>false] && $race->rollbacks===1,'1062 concurrente: rollback y lectura confirmada sin segundo INSERT');
foreach (['nuevo','en_seguimiento','atendido'] as $state) cr_check(contacto_repositorio_estado($state) === $state, 'estado admitido '.$state);
foreach (['Nuevo','en seguimiento','',null,[],"nuevo' OR 1=1"] as $state) cr_error(fn() => contacto_repositorio_estado($state));
foreach (['','abc',str_repeat('g',64),str_repeat('a',65)] as $bad) cr_error(fn() => contacto_repositorio_insertar($p,$input,$bad));
foreach (['estado','atendido_por','atendido_at','id','envio_hash'] as $field) cr_error(fn() => contacto_repositorio_insertar($p,$input+[$field=>'manipulado'],contacto_repositorio_clave()));
foreach ([['nombre'=>''],['correo'=>"test@example.invalid\r\nBcc:x"],['asunto'=>[]],['mensaje'=>str_repeat('x',5001)]] as $bad) cr_error(fn()=>contacto_repositorio_insertar($p,array_replace($input,$bad),contacto_repositorio_clave()));
cr_check(contacto_repositorio_obtener($p,999) === null, 'inexistente devuelve null');
cr_error(fn()=>contacto_repositorio_obtener($p,0));
$p->beginTransaction(); cr_error(fn()=>contacto_repositorio_insertar($p,$input,contacto_repositorio_clave())); cr_check($p->inTransaction(),'no altera transacción ajena'); $p->rollBack();
foreach (['begin','read','insert','insert_rollback_throw','insert_rollback_false','commit_false','commit_throw','commit_uncertain'] as $fault) {
    $db = new ContactRepositoryPDO(); $db->fault = $fault; $k = contacto_repositorio_clave();
    cr_error(fn()=>contacto_repositorio_insertar($db,$input,$k));
    cr_check($db->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn() === ($fault==='commit_uncertain'?1:0),'sin aceptación falsa: '.$fault);
    if (str_contains($fault,'rollback')) cr_check($db->queries===2,'sin consultas ni compensaciones después de recuperación incierta');
    $db->fault=''; if($db->inTransaction())$db->rollBack();
    if($fault==='commit_uncertain')cr_check(contacto_repositorio_insertar($db,$input,$k)['creado']===false,'reintento de commit incierto no duplica');
}
$legacy = new ContactRepositoryPDO(false);cr_error(fn()=>contacto_repositorio_insertar($legacy,$input,contacto_repositorio_clave()));cr_check(!$legacy->inTransaction() && $legacy->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn()===0,'sin migración falla sin escribir');
$p->fault='read';cr_error(fn()=>contacto_repositorio_obtener($p,1));cr_error(fn()=>contacto_repositorio_contar($p));
echo 'TOTAL '.$count.' comprobaciones'.PHP_EOL;
