<?php
declare(strict_types=1);
require_once __DIR__.'/validation.php';
require_once dirname(__DIR__,2).'/includes/edit_changes.php';

class UsuariosConflictoEdicion extends RuntimeException {}

function usuarios_cambiar_estado(PDO $pdo, int $id, mixed $estado, string $revision, array $actor): bool
{
    usuarios_exigir_administrador($actor);$estado=usuarios_estado($estado);
    if($id<1||!preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/',$revision))throw new InvalidArgumentException('Revisión no válida. Recargue los datos.');
    if($pdo->inTransaction())throw new RuntimeException('No se pudo iniciar el cambio.');
    $started=false;
    try{
        if(!$pdo->beginTransaction())throw new RuntimeException();$started=true;
        usuarios_bloquear_cambio($pdo,$actor['id'],$actor['id'],'Administrador','activo');
        $s=$pdo->prepare('SELECT auth_version FROM usuarios WHERE id=:id FOR UPDATE');$s->execute(['id'=>$actor['id']]);
        if((string)$s->fetchColumn()!==(string)($actor['auth_version']??''))throw new DomainException('La sesión cambió. Vuelva a iniciar sesión.');
        $current=usuarios_obtener_edicion($pdo,$id,$actor);
        if((string)$current['auth_version']!==$revision)throw new UsuariosConflictoEdicion('Otro Administrador modificó esta cuenta. Recargue los datos antes de continuar.');
        usuarios_bloquear_cambio($pdo,$actor['id'],$id,$current['rol'],$estado);
        $changed=$current['estado']!==$estado;
        if($changed){
            $s=$pdo->prepare('UPDATE usuarios SET estado=:estado WHERE id=:id AND auth_version=:version');
            $s->execute(['estado'=>$estado,'id'=>$id,'version'=>$revision]);
            // Nunca reutilizar versiones anteriores al reactivar una cuenta.
            usuarios_incrementar_auth_version($pdo,$id);
        }
        if(!$pdo->commit())throw new RuntimeException();
        return $changed;
    }catch(Throwable $e){
        if($started&&!admin_edicion_revertir($pdo))throw new RuntimeException('No se pudo confirmar el resultado. Revise el listado antes de intentar nuevamente.');
        if($e instanceof UsuariosConflictoEdicion||$e instanceof DomainException||$e instanceof OutOfBoundsException)throw $e;
        throw new RuntimeException('No se pudo cambiar el estado del usuario.');
    }
}

function usuarios_cambiar_contrasena(PDO $pdo, int $id, array $input, string $revision, array $actor): void
{
    usuarios_exigir_administrador($actor);
    $password=usuarios_password_nueva($input['contrasena']??null);
    if(!is_string($input['confirmacion']??null)||!hash_equals($password,$input['confirmacion']))throw new InvalidArgumentException('Las contraseñas no coinciden.');
    if($id<1||!preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/',$revision))throw new InvalidArgumentException('Revisión no válida. Recargue el formulario.');
    if($pdo->inTransaction())throw new RuntimeException('No se pudo iniciar el cambio.');
    $own=$id===$actor['id'];$verifiedHash=null;
    if($own){
        $actual=$input['actual']??null;
        if(!is_string($actual)||$actual===''||strlen($actual)>4096)throw new InvalidArgumentException('La contraseña actual no es correcta.');
        try{$s=$pdo->prepare('SELECT password_hash FROM usuarios WHERE id=:id');$s->execute(['id'=>$id]);$verifiedHash=$s->fetchColumn();}
        catch(Throwable){throw new RuntimeException('No se pudo comprobar la cuenta.');}
        if(!is_string($verifiedHash)||!usuarios_password_verificar($actual,$verifiedHash))throw new InvalidArgumentException('La contraseña actual no es correcta.');
    }
    // Operaciones costosas antes del mutex; el hash verificado se comprueba bajo bloqueo.
    $hash=usuarios_password_hash($password);$started=false;
    try{
        if(!$pdo->beginTransaction())throw new RuntimeException();$started=true;
        usuarios_bloquear_cambio($pdo,$actor['id'],$actor['id'],'Administrador','activo');
        $s=$pdo->prepare('SELECT auth_version FROM usuarios WHERE id=:id FOR UPDATE');$s->execute(['id'=>$actor['id']]);
        if((string)$s->fetchColumn()!==(string)($actor['auth_version']??''))throw new DomainException('La sesión cambió. Vuelva a iniciar sesión.');
        $current=usuarios_obtener_edicion($pdo,$id,$actor);
        if((string)$current['auth_version']!==$revision)throw new UsuariosConflictoEdicion('La cuenta cambió desde que abrió el formulario. Recargue los datos antes de continuar.');
        usuarios_bloquear_cambio($pdo,$actor['id'],$id,$current['rol'],$current['estado']);
        if($own){
            $s=$pdo->prepare('SELECT password_hash FROM usuarios WHERE id=:id FOR UPDATE');$s->execute(['id'=>$id]);
            if(!hash_equals($verifiedHash,(string)$s->fetchColumn()))throw new UsuariosConflictoEdicion('La cuenta cambió. Recargue los datos antes de continuar.');
        }
        $s=$pdo->prepare('UPDATE usuarios SET password_hash=:hash WHERE id=:id AND auth_version=:version');
        $s->execute(['hash'=>$hash,'id'=>$id,'version'=>$revision]);
        usuarios_incrementar_auth_version($pdo,$id);
        if(!$pdo->commit())throw new RuntimeException();
    }catch(Throwable $e){
        if($started&&!admin_edicion_revertir($pdo))throw new RuntimeException('No se pudo confirmar el resultado. No repita el envío; vuelva a iniciar sesión o consulte al Administrador.');
        if($e instanceof UsuariosConflictoEdicion||$e instanceof DomainException||$e instanceof OutOfBoundsException)throw $e;
        throw new RuntimeException('No se pudo cambiar la contraseña.');
    }
}

function usuarios_id(mixed $value): int
{
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,17}\z/',$value)) throw new InvalidArgumentException('Identificador no válido.');
    return (int)$value;
}

function usuarios_obtener_edicion(PDO $pdo, int $id, array $actor): array
{
    usuarios_exigir_administrador($actor);
    $s=$pdo->prepare('SELECT u.id,u.nombre,u.correo,r.nombre AS rol,u.estado,u.auth_version FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=:id');
    $s->execute(['id'=>$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new OutOfBoundsException('La cuenta ya no está disponible.');
    return $row;
}

/** El formulario conserva la revisión en sesión, nunca acepta una versión elegida por POST. */
function usuarios_editar(PDO $pdo, int $id, array $input, string $revision, array $actor): array
{
    usuarios_exigir_administrador($actor);
    $desired=['nombre'=>usuarios_nombre($input['nombre']??null),'correo'=>usuarios_correo($input['correo']??null),'rol'=>usuarios_rol($input['rol']??null)];
    if ($id<1 || !preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/',$revision)) throw new InvalidArgumentException('Revisión no válida. Recargue el formulario.');
    if ($pdo->inTransaction()) throw new RuntimeException('No se pudo iniciar la edición.');
    $started=false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException();$started=true;
        // Primero el mutex común y el actor; después la cuenta objetivo, con su estado real.
        usuarios_bloquear_cambio($pdo,$actor['id'],$actor['id'],'Administrador','activo');
        $s=$pdo->prepare('SELECT auth_version FROM usuarios WHERE id=:id FOR UPDATE');$s->execute(['id'=>$actor['id']]);
        if ((string)$s->fetchColumn()!==(string)($actor['auth_version']??'')) throw new DomainException('La sesión cambió. Vuelva a iniciar sesión.');
        $current=usuarios_obtener_edicion($pdo,$id,$actor);
        if ((string)$current['auth_version']!==$revision) throw new UsuariosConflictoEdicion('Otro Administrador modificó esta cuenta. Recargue los datos antes de guardar.');
        $guard=usuarios_bloquear_cambio($pdo,$actor['id'],$id,$desired['rol'],$current['estado']);
        // Comparación exacta de valores normalizados, no del número de filas SQL.
        $changed=false;foreach($desired as$key=>$value)if($current[$key]!==$value)$changed=true;
        if ($changed) {
            $s=$pdo->prepare('UPDATE usuarios SET nombre=:nombre,correo=:correo,rol_id=:rol WHERE id=:id AND auth_version=:version');
            $s->execute(['nombre'=>$desired['nombre'],'correo'=>$desired['correo'],'rol'=>$guard['role_id'],'id'=>$id,'version'=>$revision]);
            usuarios_incrementar_auth_version($pdo,$id);
        }
        $s=$pdo->prepare('SELECT auth_version FROM usuarios WHERE id=:id');$s->execute(['id'=>$id]);$version=(string)$s->fetchColumn();
        if (!$pdo->commit()) throw new RuntimeException();
        return ['changed'=>$changed,'version'=>$version];
    } catch(Throwable $e) {
        if ($started&&!admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar el resultado. Revise el listado antes de intentar nuevamente.');
        if ($e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062) throw new InvalidArgumentException('Ya existe una cuenta con ese correo electrónico.');
        if ($e instanceof UsuariosConflictoEdicion || $e instanceof DomainException || $e instanceof OutOfBoundsException) throw $e;
        throw new RuntimeException('No se pudo guardar el usuario.');
    }
}

function usuarios_crear(PDO $pdo, array $input, array $actor): void
{
    usuarios_exigir_administrador($actor);
    $name=usuarios_nombre($input['nombre']??null);
    $email=usuarios_correo($input['correo']??null);
    $role=usuarios_rol($input['rol']??null);
    $password=usuarios_password_nueva($input['contrasena']??null);
    if (!is_string($input['confirmacion']??null) || !hash_equals($password,$input['confirmacion'])) throw new InvalidArgumentException('Las contraseñas no coinciden.');
    $hash=usuarios_password_hash($password);
    if ($pdo->inTransaction()) throw new RuntimeException('No se pudo iniciar el registro.');
    $started=false;
    try {
        if (!$pdo->beginTransaction()) throw new RuntimeException();
        $started=true;
        // Reutiliza el mutex del rol Administrador y comprueba al actor bajo bloqueo.
        usuarios_bloquear_cambio($pdo,$actor['id'],$actor['id'],'Administrador','activo');
        $s=$pdo->prepare('SELECT auth_version FROM usuarios WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$actor['id']]);
        if ((string)$s->fetchColumn() !== (string)($actor['auth_version']??'')) throw new DomainException('La sesión cambió. Vuelva a iniciar sesión.');
        $s=$pdo->prepare('SELECT id FROM roles WHERE nombre=:nombre');$s->execute(['nombre'=>$role]);$roleId=$s->fetchColumn();
        if ($roleId===false) throw new RuntimeException();
        $s=$pdo->prepare("INSERT INTO usuarios(rol_id,nombre,correo,password_hash,estado,auth_version) VALUES(:rol,:nombre,:correo,:hash,'activo',0)");
        $s->execute(['rol'=>$roleId,'nombre'=>$name,'correo'=>$email,'hash'=>$hash]);
        if (!$pdo->commit()) throw new RuntimeException();
    } catch (Throwable $e) {
        if ($started && !admin_edicion_revertir($pdo)) throw new RuntimeException('No se pudo confirmar el resultado. Revise el listado antes de intentar nuevamente.');
        if ($e instanceof PDOException && (int)($e->errorInfo[1]??0)===1062) throw new InvalidArgumentException('Ya existe una cuenta con ese correo electrónico.');
        if ($e instanceof DomainException) throw $e;
        throw new RuntimeException('No se pudo registrar el usuario.');
    }
}

function usuarios_ultimo_acceso_texto(?string $value): string
{
    if ($value === null) return 'Sin registro';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('America/Tegucigalpa'));
    if ($date === false || $date->format('Y-m-d H:i:s') !== $value) return 'Fecha no disponible';
    return $date->format('d/m/Y, g:i').' '.((int)$date->format('G') < 12 ? 'a. m.' : 'p. m.');
}

function usuarios_exigir_administrador(array $user): void
{
    if (!is_int($user['id']??null) || $user['id']<1 || ($user['rol']??null)!=='Administrador') throw new DomainException('No tienes permisos para consultar usuarios.');
}

function usuarios_filtros(array $input): array
{
    $q=$input['q']??''; $page=$input['pagina']??'1';
    if (!is_string($q) || strlen($q)>800 || preg_match('//u',$q)!==1 || preg_match('/[\x00-\x1f\x7f]/',$q) || preg_match_all('/./us',$q)>200) throw new InvalidArgumentException('Revise el texto de búsqueda.');
    if (!is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/',$page)) throw new InvalidArgumentException('Página no válida.');
    return ['q'=>trim($q),'pagina'=>(int)$page];
}

function usuarios_listar(PDO $pdo, array $input, array $actor): array
{
    usuarios_exigir_administrador($actor);
    $filters=usuarios_filtros($input);
    $where=''; $params=[];
    if ($filters['q']!=='') {
        $where=" WHERE (u.nombre LIKE :nombre ESCAPE '!' OR u.correo LIKE :correo ESCAPE '!')";
        $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filters['q']).'%';
        $params=['nombre'=>$pattern,'correo'=>$pattern];
    }
    try {
        $s=$pdo->prepare('SELECT COUNT(*) FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id'.$where);$s->execute($params);$total=(int)$s->fetchColumn();
        $pages=max(1,(int)ceil($total/20));$page=min($pages,$filters['pagina']);
        $s=$pdo->prepare('SELECT u.id,u.nombre,u.correo,r.nombre AS rol,u.estado,u.created_at,u.ultimo_acceso FROM usuarios u INNER JOIN roles r ON r.id=u.rol_id'.$where.' ORDER BY u.created_at DESC,u.id DESC LIMIT :limite OFFSET :offset');
        foreach($params as$key=>$value)$s->bindValue(':'.$key,$value,PDO::PARAM_STR);
        $s->bindValue(':limite',20,PDO::PARAM_INT);$s->bindValue(':offset',($page-1)*20,PDO::PARAM_INT);$s->execute();
        return ['items'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages,'q'=>$filters['q']];
    } catch (Throwable) { throw new RuntimeException('No se pudo cargar el listado de usuarios.'); }
}

function usuarios_listado_url(string $q, int $page): string
{
    $params=$q===''?[]:['q'=>$q];
    if($page>1)$params['pagina']=$page;
    return 'index.php'.($params===[]?'':'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
}

/** Invocar en la MISMA transacción que contraseña/estado, después de usuarios_bloquear_cambio(). */
function usuarios_incrementar_auth_version(PDO $pdo, int $id): void
{
    if ($id < 1 || !$pdo->inTransaction()) throw new LogicException('La revocación requiere una transacción de seguridad.');
    try {
        $s = $pdo->prepare('UPDATE usuarios SET auth_version=auth_version+1 WHERE id=:id AND auth_version<9223372036854775807');
        $s->execute(['id'=>$id]);
        if ($s->rowCount() !== 1) throw new RuntimeException();
    } catch (Throwable) { throw new RuntimeException('No se pudo confirmar la revocación. Revierta toda la operación.'); }
}

/**
 * Guardia previa a futuras escrituras, NO un controlador ni una operación de modificación.
 * El llamador posee la transacción y debe mantener estos bloqueos hasta su commit/rollback.
 * Todas las futuras altas/cambios/bajas deben bloquear primero la fila del rol Administrador.
 * No confiar en el rol almacenado en sesión: el actor se vuelve a consultar y bloquear.
 * @return array{target:array,role_id:int}
 */
function usuarios_bloquear_cambio(PDO $pdo, int $actorId, int $targetId, mixed $role, mixed $state, bool $eliminar = false): array
{
    $role = usuarios_rol($role);
    $state = usuarios_estado($state);
    if ($actorId < 1 || $targetId < 1) throw new InvalidArgumentException('Identificador no válido.');
    if (!$pdo->inTransaction()) throw new LogicException('La operación requiere una transacción propia del servicio.');
    try {
        // Mutex persistente ya existente: serializa cambios de seguridad entre conexiones.
        $s = $pdo->prepare('SELECT id FROM roles WHERE nombre=:nombre FOR UPDATE');
        $s->execute(['nombre'=>'Administrador']);
        $adminRole = $s->fetchColumn();
        if ($adminRole === false) throw new RuntimeException();
        $s = $pdo->prepare('SELECT id,rol_id,nombre,correo,estado FROM usuarios WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$actorId]); $actor = $s->fetch(PDO::FETCH_ASSOC);
        if (!$actor || (int)$actor['rol_id'] !== (int)$adminRole || $actor['estado'] !== 'activo') throw new DomainException('Solo un Administrador activo puede administrar cuentas.');
        $s->execute(['id'=>$targetId]); $target = $s->fetch(PDO::FETCH_ASSOC);
        if (!$target) throw new OutOfBoundsException('La cuenta ya no está disponible.');
        // Lectura bloqueante actual, no COUNT consistente de una instantánea antigua de InnoDB.
        $s = $pdo->prepare('SELECT id FROM usuarios WHERE rol_id=:rol AND estado=:estado ORDER BY id FOR UPDATE');
        $s->execute(['rol'=>$adminRole, 'estado'=>'activo']);
        $admins = $s->fetchAll(PDO::FETCH_COLUMN);
        $reduce = $eliminar || $role !== 'Administrador' || $state !== 'activo';
        if ((int)$target['rol_id'] === (int)$adminRole && $target['estado'] === 'activo' && $reduce && count($admins) <= 1) {
            throw new DomainException('No se puede desactivar, degradar ni eliminar al último Administrador activo.');
        }
        if ($actorId === $targetId && $reduce) throw new DomainException('No puede desactivar, degradar ni eliminar su propia cuenta.');
        $s = $pdo->prepare('SELECT id FROM roles WHERE nombre=:nombre FOR UPDATE');
        $s->execute(['nombre'=>$role]); $roleId = $s->fetchColumn();
        if ($roleId === false) throw new RuntimeException();
        return ['target'=>$target, 'role_id'=>(int)$roleId];
    } catch (DomainException | OutOfBoundsException $e) { throw $e; }
    catch (Throwable) { throw new RuntimeException('No se pudo comprobar la seguridad de la operación. No continúe con la escritura.'); }
}
