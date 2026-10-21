<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/includes/contact_repository.php';

function mensajes_exigir_rol(array $user): void
{
    if (!is_int($user['id'] ?? null) || $user['id'] < 1 || !in_array($user['rol'] ?? null, ['Administrador','Editor'], true)) throw new DomainException('No tienes permisos para gestionar mensajes.');
}

function mensajes_exigir_administrador(array $user): void
{
    mensajes_exigir_rol($user);
    if ($user['rol'] !== 'Administrador') throw new DomainException('No tienes permisos para eliminar mensajes.');
}

/** Eliminación individual con bloqueo y revisión; nunca participa en una transacción ajena. */
function mensajes_eliminar(PDO $pdo, int $id, int $revision, array $user): void
{
    mensajes_exigir_administrador($user);
    if ($id < 1 || $revision < 0 || $revision === PHP_INT_MAX) throw new InvalidArgumentException('Solicitud no válida.');
    $started = false;
    try {
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) throw new RuntimeException();
        $started = true;
        $s = $pdo->prepare('SELECT revision FROM mensajes_contacto WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$id]);
        $current = $s->fetchColumn();
        if ($current === false) throw new OutOfBoundsException('El mensaje ya no está disponible. Puede haber sido eliminado por otro operador.');
        if ((int)$current !== $revision) throw new DomainException('Otro operador modificó el mensaje. Revise el detalle antes de confirmar su eliminación.');
        $s = $pdo->prepare('DELETE FROM mensajes_contacto WHERE id=:id AND revision=:revision');
        $s->execute(['id'=>$id, 'revision'=>$revision]);
        if ($s->rowCount() !== 1) throw new RuntimeException();
        if (!$pdo->commit()) throw new RuntimeException();
    } catch (Throwable $e) {
        $recovered = $started && contacto_repositorio_revertir($pdo);
        if ($recovered && ($e instanceof DomainException || $e instanceof OutOfBoundsException)) throw $e;
        throw new RuntimeException('No se pudo confirmar la eliminación ni su recuperación. Solicite revisión antes de reintentar.');
    }
}

function mensajes_filtros(array $input): array
{
    $out = [];
    foreach (['q'=>200,'estado'=>20,'desde'=>10,'hasta'=>10] as $key=>$max) {
        $v=$input[$key]??'';
        if (!is_string($v) || strlen($v)>$max*4 || preg_match('//u',$v)!==1 || preg_match('/[\x00-\x1f\x7f]/',$v) || preg_match_all('/./us',$v)>$max) throw new InvalidArgumentException('Revise los filtros ingresados.');
        $out[$key]=trim($v);
    }
    if ($out['estado']!=='') contacto_repositorio_estado($out['estado']);
    foreach (['desde','hasta'] as $key) {
        if ($out[$key]==='') continue;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$out[$key]);
        if (!$date || $date->format('Y-m-d')!==$out[$key] || $out[$key]<'1000-01-01' || $out[$key]>'9998-12-31') throw new InvalidArgumentException('Ingrese fechas válidas.');
    }
    if ($out['desde']!=='' && $out['hasta']!=='' && $out['desde']>$out['hasta']) throw new InvalidArgumentException('La fecha inicial no puede ser posterior a la final.');
    $page=$input['pagina']??'1';
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/',$page)) throw new InvalidArgumentException('Página no válida.');
    $out['pagina']=(int)$page;
    return $out;
}

function mensajes_url(array $filters, int $page): string
{
    $params=array_filter(array_intersect_key($filters,array_flip(['q','estado','desde','hasta'])),static fn($v)=>$v!=='');
    if ($page>1) $params['pagina']=$page;
    return 'index.php'.($params===[]?'':'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
}

/** Destino local construido únicamente con filtros validados; nunca recibe una URL externa. */
function mensajes_detalle_url(int $id, array $filters): string
{
    $list = mensajes_url($filters, $filters['pagina']);
    $query = strpos($list, '?');
    return 'ver.php?id='.$id.($query === false ? '' : '&'.substr($list, $query + 1));
}

function mensajes_listar(PDO $pdo, array $filters, array $user): array
{
    mensajes_exigir_rol($user);
    if(is_int($filters['pagina']??null))$filters['pagina']=(string)$filters['pagina'];
    $filters=mensajes_filtros($filters);
    $where=[];$params=[];
    if ($filters['q']!=='') {
        $where[]="(nombre_completo LIKE :nombre ESCAPE '!' OR correo LIKE :correo ESCAPE '!' OR asunto LIKE :asunto ESCAPE '!')";
        $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filters['q']).'%';
        $params+=['nombre'=>$pattern,'correo'=>$pattern,'asunto'=>$pattern];
    }
    if ($filters['estado']!=='') {$where[]='estado=:estado';$params['estado']=$filters['estado'];}
    if ($filters['desde']!=='') {$where[]='fecha_recepcion>=:desde';$params['desde']=$filters['desde'].' 00:00:00';}
    if ($filters['hasta']!=='') {$where[]='fecha_recepcion<:hasta';$params['hasta']=(new DateTimeImmutable($filters['hasta']))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
    $suffix=$where===[]?'':' WHERE '.implode(' AND ',$where);
    try {
        $s=$pdo->prepare('SELECT COUNT(*) FROM mensajes_contacto'.$suffix);$s->execute($params);$total=(int)$s->fetchColumn();
        $pages=max(1,(int)ceil($total/20));$page=min($pages,$filters['pagina']);
        $s=$pdo->prepare('SELECT id,nombre_completo,correo,asunto,estado,fecha_recepcion FROM mensajes_contacto'.$suffix.' ORDER BY fecha_recepcion DESC,id DESC LIMIT :limit OFFSET :offset');
        foreach($params as$key=>$value)$s->bindValue(':'.$key,$value,PDO::PARAM_STR);
        $s->bindValue(':limit',20,PDO::PARAM_INT);$s->bindValue(':offset',($page-1)*20,PDO::PARAM_INT);$s->execute();
        return ['items'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
    } catch(Throwable) {throw new RuntimeException('No se pudo cargar la bandeja.');}
}

function mensajes_obtener(PDO $pdo,int $id,array $user,bool $lock=false): ?array
{
    mensajes_exigir_rol($user);
    if($id<1)throw new InvalidArgumentException('Identificador no válido.');
    try {
        $s=$pdo->prepare('SELECT m.id,m.nombre_completo,m.correo,m.asunto,m.mensaje,m.estado,m.fecha_recepcion,m.atendido_por,m.atendido_at,m.updated_at,m.revision,u.nombre AS atendido_nombre FROM mensajes_contacto m LEFT JOIN usuarios u ON u.id=m.atendido_por WHERE m.id=:id'.($lock?' FOR UPDATE':''));
        $s->execute(['id'=>$id]);$row=$s->fetch(PDO::FETCH_ASSOC);return $row===false?null:$row;
    } catch(Throwable) {throw new RuntimeException('No se pudo consultar el mensaje.');}
}

/** Opciones según el estado persistido, compartidas por la vista y el servicio. */
function mensajes_estados_permitidos(string $estado): array
{
    return match(contacto_repositorio_estado($estado)) {
        'nuevo'=>['nuevo','en_seguimiento','atendido'],
        'en_seguimiento'=>['en_seguimiento','atendido'],
        'atendido'=>['atendido'],
    };
}

/** Devuelve false sin UPDATE cuando no hay cambio. Conflicto incluso ante una secuencia A-B-A. */
function mensajes_cambiar_estado(PDO $pdo,int $id,string $estado,int $revision,array $user): bool
{
    mensajes_exigir_rol($user);$estado=contacto_repositorio_estado($estado);
    if($id<1 || $revision<0 || $revision===PHP_INT_MAX)throw new InvalidArgumentException('Solicitud no válida.');
    $started=false;
    try {
        if($pdo->inTransaction() || !$pdo->beginTransaction())throw new RuntimeException();$started=true;
        $row=mensajes_obtener($pdo,$id,$user,true);
        if($row===null)throw new OutOfBoundsException('Mensaje no encontrado.');
        if((int)$row['revision']!==$revision)throw new DomainException('Otro operador modificó el mensaje. Recargue el detalle antes de guardar.');
        if(!in_array($estado,mensajes_estados_permitidos($row['estado']),true))throw new DomainException($row['estado']==='atendido'?'Este mensaje ya fue atendido. No se puede cambiar su estado.':'Un mensaje gestionado no puede volver al estado Nuevo.');
        $changed=$row['estado']!==$estado;
        if($changed){
            $s=$pdo->prepare('UPDATE mensajes_contacto SET estado=:estado,atendido_por=:usuario,atendido_at='.($estado==='atendido'?'CURRENT_TIMESTAMP':'NULL').',revision=revision+1 WHERE id=:id AND revision=:revision');
            $s->bindValue(':estado',$estado,PDO::PARAM_STR);$s->bindValue(':usuario',$estado==='atendido'?$user['id']:null,$estado==='atendido'?PDO::PARAM_INT:PDO::PARAM_NULL);$s->bindValue(':id',$id,PDO::PARAM_INT);$s->bindValue(':revision',$revision,PDO::PARAM_INT);$s->execute();
            if($s->rowCount()!==1)throw new RuntimeException();
        }
        if(!$pdo->commit())throw new RuntimeException();return $changed;
    } catch(Throwable $e){
        $recovered=$started&&contacto_repositorio_revertir($pdo);
        if($recovered && ($e instanceof DomainException || $e instanceof OutOfBoundsException))throw $e;
        throw new RuntimeException('No se pudo confirmar el cambio ni su recuperación. Solicite revisión antes de reintentar.');
    }
}
