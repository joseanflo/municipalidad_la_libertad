<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Reutiliza el ejecutor aislado y comprueba primero el comportamiento normal.
require __DIR__ . '/admin_edit_changes_test.php';
$faultRunner = str_replace('public int $writes=0;', <<<'PHP'
public int $writes=0;
    public string $fault='none';
    public bool $failed=false;
    public int $rollbackCalls=0;
    public int $commitCalls=0;
    public int $afterFailureWrites=0;
    public bool $statusFailed=false;
    public function beginTransaction(): bool {
        if($this->fault==='begin_false') { $this->failed=true; return false; }
        return parent::beginTransaction();
    }
    public function inTransaction(): bool {
        if($this->statusFailed || ($this->failed && $this->fault==='operation_state_exception')) throw new PDOException('INTERNAL_DETAIL: status');
        return parent::inTransaction();
    }
    public function commit(): bool {
        $this->commitCalls++;
        if(in_array($this->fault,['commit_exception','commit_false','commit_rollback_exception','commit_without_transaction'],true)) {
            $this->failed=true;
            if($this->fault==='commit_false') return false;
            if($this->fault==='commit_without_transaction') parent::commit();
            throw new PDOException('INTERNAL_DETAIL: commit SQL /private/file');
        }
        return parent::commit();
    }
    public function rollBack(): bool {
        $this->rollbackCalls++;
        if(in_array($this->fault,['operation_rollback_exception','commit_rollback_exception','no_op_rollback_exception'],true)) {
            $this->failed=true; throw new PDOException('INTERNAL_DETAIL: rollback /private/file');
        }
        if($this->fault==='operation_rollback_false') return false;
        if($this->fault==='operation_rollback_still_active') return true;
        $result=parent::rollBack();
        if($this->fault==='operation_status_after_rollback') $this->statusFailed=true;
        return $result;
    }
PHP, $runner);
$faultRunner = str_replace("if(preg_match('/^(UPDATE|INSERT|DELETE) /',\$query))\$this->writes++;", <<<'PHP'
if(preg_match('/^(UPDATE|INSERT|DELETE) /',$query)) {
            $this->writes++;
            if($this->failed) $this->afterFailureWrites++;
            if(str_starts_with($this->fault,'operation_')) {
                $this->failed=true;
                if($this->fault==='operation_without_transaction') parent::rollBack();
                $exception=new PDOException('INTERNAL_DETAIL: operation SQL /private/file');
                if($this->fault==='operation_duplicate_url') $exception->errorInfo=['23000',1062,'INTERNAL_DETAIL uk_publicaciones_facebook_url'];
                throw $exception;
            }
        }
PHP, $faultRunner);
$faultRunner = str_replace('$pdo->writes=0;', '$pdo->writes=0; $pdo->fault=$argv[5]; $user=["id"=>1,"rol"=>$argv[6]];', $faultRunner);
$faultRunner = str_replace("'writes'=>\$pdo->writes,", "'writes'=>\$pdo->writes,'rollback_calls'=>\$pdo->rollbackCalls,'commit_calls'=>\$pdo->commitCalls,'after_failure_writes'=>\$pdo->afterFailureWrites,", $faultRunner);
$faults=['none','operation_exception','operation_rollback_exception','operation_rollback_false','operation_without_transaction',
    'operation_state_exception','operation_status_after_rollback','operation_rollback_still_active','commit_exception',
    'commit_false','commit_rollback_exception','commit_without_transaction','begin_false','no_op_rollback_exception'];
$reverted=['operation_exception','commit_exception','commit_false','operation_duplicate_url'];
foreach($records as $module=>$record) {
    $faultsForModule=$faults;
    if($module==='publicaciones_facebook')$faultsForModule[]='operation_duplicate_url';
    foreach(['Administrador','Editor'] as $role) foreach($faultsForModule as $fault) {
        $post=$record;unset($post['id'],$post['slug']);
        foreach($post as &$value)$value=$value===null?'':(string)$value;unset($value);
        $post['csrf_token']='token';$post['orden']=$fault==='no_op_rollback_exception'?'0':'2';
        if($module==='noticias')$post['fecha_publicacion']='2026-10-14T12:20';
        if($module==='publicaciones_facebook')$post['secciones']=['inicio','noticias','omm'];
        $process=proc_open([PHP_BINARY,'-r',$faultRunner,dirname(__DIR__),$module,json_encode($record),json_encode($post),$fault,$role],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Fallo de prueba aislada');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $result=json_decode($output,true);
        $label=$module.' '.$role.' '.$fault;
        assert_edit($exit===0&&$error===''&&is_array($result),$label.' sin excepciones sin capturar');
        assert_edit(!str_contains($output,'INTERNAL_DETAIL')&&!str_contains($output,'/private/file'),$label.' sin detalles técnicos');
        assert_edit($result['after_failure_writes']===0&&$result['rollback_calls']<=1,$label.' sin reintentos ni escrituras posteriores');
        if($fault==='none') {
            assert_edit(str_contains($result['message']??'','actualizó correctamente')&&$result['commit_calls']===1&&$result['rollback_calls']===0,$label.' éxito intacto');
        } elseif(in_array($fault,$reverted,true)) {
            $message=$fault==='operation_duplicate_url'?'Esa URL ya está registrada en otra publicación.':
                'No se pudo actualizar '.(['proyectos'=>'el proyecto','programas'=>'el programa','noticias'=>'la noticia','publicaciones_facebook'=>'la publicación'][$module]).'. Revisa los datos e intenta nuevamente.';
            assert_edit(in_array($message,$result['errors'],true)&&$result['record']['orden']==0&&$result['record']['updated_at']==='original',$label.' conserva error controlado y revierte');
        } else {
            assert_edit($result['status']===503&&str_contains($result['errors']['form']??'','revisión administrativa')&&$result['message']===null
                &&!str_contains($result['errors']['form'],'revertida'),$label.' recuperación incierta sin afirmar reversión');
            if(in_array($fault,['operation_without_transaction','operation_state_exception','commit_without_transaction','begin_false'],true))assert_edit($result['rollback_calls']===0,$label.' no intenta rollback sin estado activo conocido');
            if($fault==='no_op_rollback_exception')assert_edit($result['writes']===0&&$result['rollback_calls']===1,$label.' no-op fallido sin segunda recuperación');
        }
    }
}
