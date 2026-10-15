<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/admin/tramites/includes/functions.php';

class TramitesTestPDO extends PDO
{
    public int $updates = 0;
    public int $writes = 0;
    public int $rollbacks = 0;
    public string $fault = '';
    public bool $failed = false;
    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->exec('PRAGMA foreign_keys = ON');
        $this->exec('CREATE TABLE usuarios (id INTEGER PRIMARY KEY)');
        $this->exec('INSERT INTO usuarios VALUES (1),(2)');
        $this->exec('CREATE TABLE tramites (id INTEGER PRIMARY KEY AUTOINCREMENT, creador_id INTEGER NULL REFERENCES usuarios(id) ON DELETE SET NULL, titulo TEXT NOT NULL, resumen TEXT NULL, descripcion TEXT NOT NULL, requisitos TEXT NULL, procedimiento TEXT NULL, oficina_responsable TEXT NULL, horario_atencion TEXT NULL, costo TEXT NULL, plazo TEXT NULL, visible INTEGER NOT NULL DEFAULT 0, orden INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
        $this->exec("CREATE TRIGGER cambio_fecha AFTER UPDATE ON tramites BEGIN UPDATE tramites SET updated_at = CURRENT_TIMESTAMP WHERE id = NEW.id; END");
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (preg_match('/^(INSERT|UPDATE|DELETE)/', $query)) {
            if (str_starts_with($this->fault, 'operation')) { $this->failed = true; throw new PDOException('SECRET SQL /private/path'); }
            $this->writes++;
            if (str_starts_with($query, 'UPDATE')) $this->updates++;
        }
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
    public function beginTransaction(): bool { if ($this->fault === 'begin_false') return false; return parent::beginTransaction(); }
    public function commit(): bool
    {
        if (str_starts_with($this->fault, 'commit')) {
            $this->failed = true;
            if ($this->fault === 'commit_false') return false;
            throw new PDOException('SECRET COMMIT');
        }
        return parent::commit();
    }
    public function rollBack(): bool
    {
        $this->rollbacks++;
        if (str_contains($this->fault, 'rollback_throw')) throw new PDOException('SECRET ROLLBACK');
        if (str_contains($this->fault, 'rollback_false')) return false;
        return parent::rollBack();
    }
    public function inTransaction(): bool
    {
        if ($this->failed && str_contains($this->fault, 'status_throw')) throw new PDOException('SECRET STATUS');
        return parent::inTransaction();
    }
}
function tramites_fixture(): array
{
    return tramites_valores_iniciales() + [];
}
function tramites_fixture_valido(): array
{
    return array_replace(tramites_valores_iniciales(), ['titulo' => 'Trámite sintético', 'descripcion' => "Descripción de prueba.\nSin información oficial."]);
}
