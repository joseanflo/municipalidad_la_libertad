<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/admin/usuarios/includes/functions.php';
class UsersSecurityPDO extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,nombre TEXT UNIQUE); INSERT INTO roles VALUES(1,'Administrador'),(2,'Editor');
            CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,nombre TEXT,correo TEXT,estado TEXT,auth_version INTEGER DEFAULT 0);
            INSERT INTO usuarios(id,rol_id,nombre,correo,estado) VALUES(1,1,'Administrador uno','uno@example.invalid','activo'),(2,1,'Administrador dos','dos@example.invalid','activo'),(3,2,'Editor','editor@example.invalid','activo'),(4,1,'Inactivo','inactivo@example.invalid','inactivo')");
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false { return parent::prepare(str_replace(' FOR UPDATE','',$query),$options); }
}
$checks=0;
function us_check(bool $ok,string $label):void { global $checks; if(!$ok)throw new RuntimeException($label);$checks++;echo 'OK '.$label.PHP_EOL; }
function us_reject(callable $fn,string $class=InvalidArgumentException::class):void { try{$fn();}catch(Throwable $e){us_check($e instanceof $class,'rechazo '.$class);return;}throw new RuntimeException('Faltó rechazo'); }
foreach(['Administrador','Editor']as$v)us_check(usuarios_rol($v)===$v,'rol permitido');
foreach(['activo','inactivo']as$v)us_check(usuarios_estado($v)===$v,'estado permitido');
foreach([null,[],1,'administrador','Administrador ','Visitante']as$v)us_reject(fn()=>usuarios_rol($v));
foreach([null,[],1,'ACTIVO','bloqueado','activo ']as$v)us_reject(fn()=>usuarios_estado($v));
us_check(usuarios_nombre('  María del Carmen  ')==='María del Carmen','nombre UTF-8 normalizado');
us_check(usuarios_nombre("\u{00A0}María\u{00A0}")==='María','espacios Unicode de borde normalizados');
us_reject(fn()=>usuarios_nombre(str_repeat("\u{00A0}",12)));
us_reject(fn()=>usuarios_password_nueva(str_repeat("\u{00A0}",12)));
us_check(usuarios_nombre(str_repeat('á',150))===str_repeat('á',150),'límite de nombre Unicode');
foreach([null,[],'A',str_repeat('a',151),"Nombre\nApellido","A\0B","\xff\xfe"]as$v)us_reject(fn()=>usuarios_nombre($v));
us_check(usuarios_correo(' Persona@Example.Invalid ')==='persona@example.invalid','correo normalizado');
foreach([null,[],'invalido','a@',str_repeat('a',191),'a@example.invalid' . "\r\nBcc: b@example.invalid"]as$v)us_reject(fn()=>usuarios_correo($v));
foreach([null,[],'corta',str_repeat('a',73),str_repeat('á',37),str_repeat(' ',12),"docecaracteres\0", "docecaracteres\n"]as$v)us_reject(fn()=>usuarios_password_nueva($v));
foreach([str_repeat('a',12),str_repeat('a',72),str_repeat('á',36),'  una frase suficientemente larga  ']as$v){$hash=usuarios_password_hash($v);us_check($hash!==$v&&usuarios_password_verificar($v,$hash),'hash y verificación sin alterar contraseña');us_check(!usuarios_password_verificar('x'.$v,$hash),'contraseña distinta rechazada');}
us_check(usuarios_password_verificar('antigua',password_hash('antigua',PASSWORD_DEFAULT)),'verificar legado sin imponer política nueva');
$p=new UsersSecurityPDO();
us_reject(fn()=>usuarios_bloquear_cambio($p,1,2,'Editor','activo'),LogicException::class);
foreach([[0,2],[1,0]]as[$actor,$target])us_reject(fn()=>usuarios_bloquear_cambio($p,$actor,$target,'Editor','activo'));
$p->beginTransaction();
foreach([3,4,99]as$actor)us_reject(fn()=>usuarios_bloquear_cambio($p,$actor,2,'Editor','activo'),DomainException::class);
us_reject(fn()=>usuarios_bloquear_cambio($p,1,99,'Editor','activo'),OutOfBoundsException::class);
$result=usuarios_bloquear_cambio($p,1,2,'Editor','inactivo');us_check($result['role_id']===2&&$result['target']['id']===2,'guardia permite cambio ajeno con otro Administrador activo');
us_check($p->query('SELECT estado FROM usuarios WHERE id=2')->fetchColumn()==='activo','guardia no modifica datos');
us_reject(fn()=>usuarios_bloquear_cambio($p,1,1,'Editor','activo'),DomainException::class);
us_reject(fn()=>usuarios_bloquear_cambio($p,1,1,'Administrador','inactivo'),DomainException::class);
us_reject(fn()=>usuarios_bloquear_cambio($p,1,1,'Administrador','activo',true),DomainException::class);
$p->exec("UPDATE usuarios SET estado='inactivo' WHERE id=2");
foreach([['Editor','activo',false],['Administrador','inactivo',false],['Administrador','activo',true]]as[$role,$state,$delete])us_reject(fn()=>usuarios_bloquear_cambio($p,1,1,$role,$state,$delete),DomainException::class);
us_check(usuarios_bloquear_cambio($p,1,1,'Administrador','activo')['role_id']===1,'último Administrador conserva cambios no reductivos');
$p->rollBack();us_check($p->query("SELECT COUNT(*) FROM usuarios WHERE rol_id=1 AND estado='activo'")->fetchColumn()==2,'rollback de prueba conserva cuentas');
us_reject(fn()=>usuarios_incrementar_auth_version($p,3),LogicException::class);
$p->beginTransaction();usuarios_bloquear_cambio($p,1,3,'Editor','activo');usuarios_incrementar_auth_version($p,3);
us_check((int)$p->query('SELECT auth_version FROM usuarios WHERE id=3')->fetchColumn()===1,'incremento de versión en transacción de seguridad');
$p->rollBack();us_check((int)$p->query('SELECT auth_version FROM usuarios WHERE id=3')->fetchColumn()===0,'rollback restaura versión');
$p->beginTransaction();us_reject(fn()=>usuarios_incrementar_auth_version($p,999),RuntimeException::class);$p->rollBack();
echo 'TOTAL '.$checks.' comprobaciones'.PHP_EOL;
