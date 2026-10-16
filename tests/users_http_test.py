"""Listado real de Usuarios con cuentas sintéticas y MariaDB temporal; nunca escribe cuentas municipales."""
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

if __name__ != '__main__' or '--isolated' not in sys.argv:
    print('OMITIDA: requiere --isolated y permiso para una base temporal propia.')
    raise SystemExit(0)
ROOT = Path(__file__).resolve().parents[1]
PHP = shutil.which('php') or r'C:\xampp\php\php.exe'
BRIDGE = r'''<?php
require $argv[1].'/config/database.php';
$a=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$name=getenv('USERS_TEST_DB');
if(!preg_match('/\Atmp_users_http_[a-f0-9]{16}\z/',$name))throw new RuntimeException();
$p=obtener_conexion();if($p->query('SELECT DATABASE()')->fetchColumn()!=='municipalidad_la_libertad')throw new RuntimeException();
function snapshot($p){$x=[];foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$t)$x[$t]=[$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1],$p->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn()];$x['users_integrity']=hash('sha256',json_encode($p->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()));return hash('sha256',json_encode($x));}
if($a['action']==='setup'){
 $before=snapshot($p);$s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);if($s->fetchColumn()!=0)throw new RuntimeException();
 $p->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 try{putenv('DB_NAME='.$name);$q=obtener_conexion();foreach(['roles','usuarios','mensajes_contacto']as$t){$ddl=$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1];if(str_contains($ddl,'`municipalidad_la_libertad`.'))throw new RuntimeException();$q->exec($ddl);}
 $q->exec("INSERT INTO roles(id,nombre)VALUES(1,'Administrador'),(2,'Editor')");
 $s=$q->prepare("INSERT INTO usuarios(id,rol_id,nombre,correo,password_hash,estado,created_at,ultimo_acceso)VALUES(?,?,?,?,?,?,'2026-10-01 12:00:00',?)");$hash=password_hash($a['password'],PASSWORD_DEFAULT);
 for($i=1;$i<=25;$i++)$s->execute([$i,$i===1?1:2,$i===25?'TEMP <script>alert(1)</script>':($i===24?'TEMP '.str_repeat('X',120):'TEMP AISLADO '.$i),$i===1?'admin@example.invalid':($i===2?'editor@example.invalid':'persona'.$i.'@example.invalid'),$hash,$i===3?'inactivo':'activo',$i===4?'2026-10-15 13:00:00':null]);
 $fixture=hash('sha256',json_encode($q->query('SELECT * FROM usuarios ORDER BY id')->fetchAll()));
 }catch(Throwable$e){$p->exec('DROP DATABASE `'.$name.'`');throw $e;}
 echo json_encode(['source'=>$before,'fixture'=>$fixture]);exit;
}
if($a['action']==='cleanup'){$p->exec('DROP DATABASE `'.$name.'`');$s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);echo json_encode(['removed'=>$s->fetchColumn()==0,'source'=>snapshot($p),'alive'=>$p->query('SELECT 1')->fetchColumn()]);exit;}
putenv('DB_NAME='.$name);$q=obtener_conexion();
if($a['action']==='immutable') {$rows=$q->query('SELECT * FROM usuarios ORDER BY id')->fetchAll();foreach($rows as &$row)unset($row['ultimo_acceso']);unset($row);echo json_encode(hash('sha256',json_encode($rows)));exit;}
if($a['action']==='create') {require $argv[1].'/admin/usuarios/includes/functions.php';try{usuarios_crear($q,$a['input'],['id'=>1,'rol'=>'Administrador','auth_version'=>0]);echo json_encode(['ok'=>true]);}catch(Throwable $e){echo json_encode(['ok'=>false,'safe'=>!str_contains($e->getMessage(),'SQLSTATE')]);}exit;}
if($a['action']==='edit') {require $argv[1].'/admin/usuarios/includes/functions.php';try{$r=usuarios_editar($q,(int)$a['id'],$a['input'],$a['revision'],$a['actor']??['id'=>1,'rol'=>'Administrador','auth_version'=>0]);echo json_encode(['ok'=>true,'changed'=>$r['changed']]);}catch(Throwable $e){echo json_encode(['ok'=>false,'conflict'=>$e instanceof UsuariosConflictoEdicion,'duplicate'=>$e instanceof InvalidArgumentException,'safe'=>!str_contains($e->getMessage(),'SQLSTATE')]);}exit;}
if($a['action']==='password_change') {require $argv[1].'/admin/usuarios/includes/functions.php';try{usuarios_cambiar_contrasena($q,(int)$a['id'],$a['input'],$a['revision'],$a['actor']);echo json_encode(['ok'=>true]);}catch(Throwable $e){echo json_encode(['ok'=>false,'conflict'=>$e instanceof UsuariosConflictoEdicion,'safe'=>!str_contains($e->getMessage(),'SQLSTATE')]);}exit;}
if($a['action']==='state_meta') {$s=$q->prepare('SELECT id,estado,auth_version FROM usuarios WHERE id=?');$s->execute([$a['id']]);echo json_encode($s->fetch());exit;}
if($a['action']==='state_preserved') {echo json_encode(hash('sha256',json_encode($q->query('SELECT id,nombre,correo,rol_id,password_hash,created_at,ultimo_acceso FROM usuarios ORDER BY id')->fetchAll())));exit;}
if($a['action']==='change_state') {require $argv[1].'/admin/usuarios/includes/functions.php';try{$changed=usuarios_cambiar_estado($q,(int)$a['id'],$a['estado'],$a['revision'],$a['actor']);echo json_encode(['ok'=>true,'changed'=>$changed]);}catch(Throwable $e){echo json_encode(['ok'=>false,'conflict'=>$e instanceof UsuariosConflictoEdicion,'safe'=>!str_contains($e->getMessage(),'SQLSTATE')]);}exit;}
if($a['action']==='profile') {echo json_encode($q->query('SELECT id,nombre,correo,rol_id,estado FROM usuarios ORDER BY id')->fetchAll());exit;}
if($a['action']==='created') {$s=$q->prepare('SELECT u.id,u.estado,u.auth_version,u.ultimo_acceso,u.password_hash,r.nombre rol FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE correo=?');$s->execute([$a['email']]);$row=$s->fetch();echo json_encode($row?['id'=>(int)$row['id'],'estado'=>$row['estado'],'rol'=>$row['rol'],'version'=>$row['auth_version'],'access'=>$row['ultimo_acceso'],'protected'=>password_verify($a['password'],$row['password_hash'])&&$row['password_hash']!==$a['password']]:null);exit;}
if($a['action']==='access') {echo json_encode($q->query('SELECT id,ultimo_acceso,updated_at FROM usuarios ORDER BY id')->fetchAll());exit;}
if($a['action']==='fixture')echo json_encode(hash('sha256',json_encode($q->query('SELECT * FROM usuarios ORDER BY id')->fetchAll())));
'''

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args): return None

with tempfile.TemporaryDirectory(prefix='users-http-') as temporary:
    folder = Path(temporary).resolve()
    assert folder.name.startswith('users-http-')
    helper = folder/'bridge.php'; helper.write_text(BRIDGE, encoding='utf-8')
    sessions = folder/'sessions'; sessions.mkdir()
    env = os.environ.copy(); env['USERS_TEST_DB'] = 'tmp_users_http_'+secrets.token_hex(8)
    server = None; created = False
    def db(action, **extra):
        r = subprocess.run([PHP,str(helper),str(ROOT)], input=json.dumps(dict(action=action,**extra)).encode(),capture_output=True,env=env,timeout=30)
        assert r.returncode == 0, 'Error del helper aislado; detalles omitidos.'
        return json.loads(r.stdout)
    try:
        password = secrets.token_urlsafe(24); before = db('setup', password=password); created = True
        (folder/'owner.json').write_text(json.dumps(dict(database=env['USERS_TEST_DB'],source=before['source'])),encoding='utf-8')
        with socket.socket() as sock: sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
        server_env=env.copy();server_env['DB_NAME']=env['USERS_TEST_DB'];server_env['AUTH_STATE_DIR']=str(folder/'auth-state')
        server=subprocess.Popen([PHP,'-d','date.timezone=UTC','-d','session.save_path='+str(sessions),'-S',f'127.0.0.1:{port}','-t',str(ROOT)],env=server_env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        base=f'http://127.0.0.1:{port}'
        def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
        admin,editor,anonymous=client(),client(),client()
        def request(c,path,data=None,method=None):
            req=urllib.request.Request(base+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,method=method)
            try:r=c.open(req,timeout=15)
            except urllib.error.HTTPError as e:r=e
            with r:return r.status,r.read().decode('utf-8'),dict(r.headers)
        def login(c,label):
            s,b,_=request(c,'/admin/login.php');assert s==200
            token=re.search(r'name="csrf_token" value="([^"]+)"',b)[1]
            assert request(c,'/admin/login.php',dict(csrf_token=token,correo=label+'@example.invalid',contrasena=password))[0]==303
        for _ in range(40):
            try:request(anonymous,'/admin/login.php');break
            except urllib.error.URLError:time.sleep(.1)
        path='/admin/usuarios/index.php'
        assert request(anonymous,path)[0]==303
        access_before=db('access')
        for label,secret,token_override in [('admin','wrong',None),('persona3',password,None),('admin',password,'invalid')]:
            s,b,_=request(anonymous,'/admin/login.php')
            token=token_override or re.search(r'name="csrf_token" value="([^"]+)"',b)[1]
            assert request(anonymous,'/admin/login.php',dict(csrf_token=token,correo=label+'@example.invalid',contrasena=secret))[0]==200
            assert db('access')==access_before
        login(admin,'admin');login(editor,'editor')
        access_after=db('access')
        from datetime import datetime, timezone, timedelta
        expected=datetime.now(timezone(timedelta(hours=-6)))
        for row in access_after[:2]:
            assert row['ultimo_acceso'] is not None
            actual=datetime.strptime(row['ultimo_acceso'],'%Y-%m-%d %H:%M:%S').replace(tzinfo=expected.tzinfo)
            assert abs((expected-actual).total_seconds())<15
        assert [r['updated_at'] for r in access_after]==[r['updated_at'] for r in access_before]
        assert access_after[2:]==access_before[2:]
        before['fixture']=db('fixture')
        request(admin,path);request(admin,'/admin/mensajes/notificaciones.php')
        assert db('access')==access_after
        print('PASS ultimo acceso: login valido, fallidos/CSRF/inactivo sin escrituras, zona Honduras con PHP UTC, updated_at intacto, visitas y sondeo sin cambios')
        assert request(editor,path)[0]==403 and request(editor,path,dict(accion='eliminar',id='1'))[0]==403
        s,b,_=request(editor,'/admin/mensajes/index.php');assert s==200 and 'usuarios/index.php' not in b
        s,b,h=request(admin,path);assert s==200 and b.count('data-label="Nombre"')==20
        assert 'usuarios/index.php' in b and 'Próximo' not in b and 'aria-current="page"' in b
        assert 'no-store' in h['Cache-Control'] and 'noindex' in h['X-Robots-Tag']
        assert 'TEMP &lt;script&gt;alert(1)&lt;/script&gt;' in b and '<script>alert(1)</script>' not in b
        assert all(v not in b for v in ['password_hash','auth_version','$2y$','Registrar usuario','Editar usuario','Eliminar usuario'])
        s,b,_=request(admin,path+'?pagina=2');assert s==200 and b.count('data-label="Nombre"')==5 and '15/10/2026, 1:00 p. m.' in b and 'Sin registro' in b
        for query in ['TEMP AISLADO 4','persona4@']:
            s,b,_=request(admin,path+'?'+urllib.parse.urlencode(dict(q=query)));assert s==200 and 'persona4@example.invalid' in b
        s,b,_=request(admin,path+'?q=TEMP');assert s==200 and 'q=TEMP&amp;pagina=2' in b
        for query in ['SIN_RESULTADOS',"' OR 1=1 --",'%_!']:
            s,b,_=request(admin,path+'?'+urllib.parse.urlencode(dict(q=query)));assert s==200 and 'No se encontraron cuentas' in b
        for query in ['q[]=x','pagina[]=1','pagina=0','pagina=-1','pagina=1.5','pagina=99999999','q='+('x'*201)]:
            assert request(admin,path+'?'+query)[0]==400
        assert request(admin,path,dict(accion='eliminar',id='1'))[0]==405
        assert request(admin,path,method='DELETE')[0]==405
        assert request(admin,path+'?eliminar=1')[0]==200
        assert db('fixture')==before['fixture']
        print('PASS usuarios: Admin GET, Editor 403, anonimo 303, menu por rol, XSS, privacidad, busqueda, paginacion y parametros')
        print('PASS solo lectura: todos los campos de las 25 cuentas sinteticas permanecen identicos')
        create_path='/admin/usuarios/crear.php'
        assert request(anonymous,create_path)[0]==303
        for data in [None,dict(rol='Administrador',csrf_token='bad')]: assert request(editor,create_path,data)[0]==403
        def form(c):
            s,b,_=request(c,create_path);assert s==200
            assert 'value="'+password+'"' not in b
            return {key:re.search('name="'+key+'" value="([^"]+)"',b)[1] for key in ['csrf_token','intento']}
        def payload(email,role='Editor'):
            return dict(nombre='TEMP NUEVA CUENTA',correo=email,rol=role,contrasena=password,confirmacion=password)
        invalid=form(admin);invalid.update(payload('invalid@example.invalid'));invalid['csrf_token']='bad'
        assert request(admin,create_path,invalid)[0]==403
        for changes in [dict(nombre='x'),dict(correo='incorrecto'),dict(rol='Visitante'),dict(contrasena='corta',confirmacion='corta'),dict(confirmacion='no coincide'),dict(contrasena='á'*37,confirmacion='á'*37),dict(rol=['Editor'])]:
            data=form(admin);data.update(payload('invalid@example.invalid'));data.update(changes)
            status,body,_=request(admin,create_path,data);assert status==422 and password not in body and '$2y$' not in body
        assert db('fixture')==before['fixture']
        for label,role in [('nuevaeditora','Editor'),('nuevoadmin','Administrador')]:
            email=label+'@example.invalid';data=form(admin);data.update(payload(email,role))
            status,body,headers=request(admin,create_path,data);assert status==303 and headers['Location']=='index.php'
            check=db('created',email=email,password=password)
            assert check['estado']=='activo' and check['rol']==role and check['protected'] and int(check['version'])==0 and check['access'] is None
            assert request(admin,create_path,data)[0]==409
            status,body,_=request(admin,path);assert status==200 and 'El usuario se creó correctamente.' in body
            assert 'El usuario se creó correctamente.' not in request(admin,path)[1]
            duplicate=form(admin);duplicate.update(payload(email.upper(),role));status,body,_=request(admin,create_path,duplicate)
            assert status==422 and 'Ya existe una cuenta' in body
            fresh=client();login(fresh,label)
            assert request(fresh,path)[0]==(200 if role=='Administrador' else 403)
        import concurrent.futures
        race=payload('race@example.invalid')
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            results=list(pool.map(lambda _:db('create',input=race),range(2)))
        assert sum(r['ok'] for r in results)==1 and all(r.get('safe',True) for r in results)
        assert len(db('access'))==28
        before['fixture']=db('fixture')
        print('PASS crear: roles, anonimo/Editor, CSRF, validaciones, contraseñas protegidas, activos, PRG, flash unico, doble envio, correo normalizado duplicado, login y dos procesos concurrentes')
        edit_path='/admin/usuarios/editar.php?id=26'
        assert request(anonymous,edit_path)[0]==303
        assert request(editor,edit_path)[0]==403 and request(editor,edit_path,dict(rol='Administrador'))[0]==403
        for suffix,expected_status in [('id=0',400),('id[]=1',400),('id=99999',404)]:assert request(admin,'/admin/usuarios/editar.php?'+suffix)[0]==expected_status
        def edit_form(c,target=26):
            status,body,_=request(c,'/admin/usuarios/editar.php?id='+str(target));assert status==200
            assert 'name="contrasena"' not in body and '$2y$' not in body and 'auth_version' not in body
            return {key:re.search('name="'+key+'"[^>]*value="([^"]*)"',body)[1] for key in ['csrf_token','intento','nombre','correo']}
        initial=edit_form(admin);initial['rol']='Editor'
        snap=db('fixture');assert request(admin,edit_path,initial)[0]==303 and db('fixture')==snap
        assert 'No se detectaron cambios.' in request(admin,path)[1]
        bad=edit_form(admin);bad.update(rol='Editor',csrf_token='invalid');assert request(admin,edit_path,bad)[0]==403 and db('fixture')==snap
        for change in [dict(rol='Visitante'),dict(nombre='x'),dict(correo='mal'),dict(correo='nuevoadmin@example.invalid')]:
            data=edit_form(admin);data['rol']='Editor';data.update(change)
            assert request(admin,edit_path,data)[0]==422 and db('fixture')==snap
        target_session=client();login(target_session,'nuevaeditora')
        first=edit_form(admin);stale=edit_form(admin);first.update(nombre='TEMP NOMBRE EDITADO',correo='editada@example.invalid',rol='Administrador',estado='inactivo',contrasena='ignored')
        assert request(admin,edit_path,first)[0]==303
        assert request(admin,edit_path,first)[0]==409
        assert 'Los datos del usuario se actualizaron correctamente.' in request(admin,path)[1]
        assert request(target_session,'/admin/mensajes/index.php')[0]==303
        check=db('created',email='editada@example.invalid',password=password)
        assert check['rol']=='Administrador' and check['estado']=='activo' and check['protected'] and int(check['version'])==1
        stale.update(rol='Editor',nombre='TEMP SOBRESCRITURA');status,body,_=request(admin,edit_path,stale)
        assert status==409 and 'Recargue' in body
        login(target_session,'editada');assert request(target_session,path)[0]==200
        duplicate=edit_form(admin);duplicate.update(rol='Administrador',correo='nuevoadmin@example.invalid')
        assert request(admin,edit_path,duplicate)[0]==422
        own=edit_form(admin,1);own['rol']='Editor';assert request(admin,'/admin/usuarios/editar.php?id=1',own)[0]==403
        data=edit_form(admin);data['rol']='Editor';assert request(admin,edit_path,data)[0]==303
        assert request(target_session,path)[0]==303
        login(target_session,'editada');assert request(target_session,path)[0]==403
        current=db('created',email='editada@example.invalid',password=password)
        assert current['rol']=='Editor' and int(current['version'])==2 and current['protected']
        race_input=dict(nombre='TEMP RACE EDIT',correo='editada@example.invalid',rol='Administrador')
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            edits=list(pool.map(lambda _:db('edit',id=26,input=race_input,revision='2'),range(2)))
        assert sum(r['ok'] for r in edits)==1 and sum(r.get('conflict',False) for r in edits)==1
        before['fixture']=db('fixture')
        print('PASS editar: Admin/Editor/anonimo, parametros, CSRF, no-op sin cambios de campos, correo propio/duplicado, validaciones, autodegradacion, conflicto, estado/hash intactos y revocacion al promover/degradar')
        print('PASS edicion concurrente: dos conexiones PDO, una edicion confirmada y un conflicto')
        other_id=db('created',email='nuevoadmin@example.invalid',password=password)['id']
        shared=dict(nombre='TEMP CORREO CONCURRENTE',correo='compartido@example.invalid',rol='Administrador')
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            duplicates=list(pool.map(lambda item:db('edit',id=item[0],input=shared,revision=item[1]),[(26,'3'),(other_id,'0')]))
        assert sum(r['ok'] for r in duplicates)==1 and sum(r.get('duplicate',False) for r in duplicates)==1
        print('PASS correo concurrente: dos cuentas editadas hacia un mismo correo, una edicion y un duplicado controlado')
        other_session=client();login(other_session,'admin')
        own=edit_form(admin,1);own.update(nombre='TEMP ADMIN DATOS PROPIOS',rol='Administrador')
        assert request(admin,'/admin/usuarios/editar.php?id=1',own)[0]==303
        assert request(admin,path)[0]==200 and request(other_session,path)[0]==303
        before['fixture']=db('fixture')
        print('PASS edicion propia: conserva solo la sesion autorizada y revoca la anterior de otro cliente')
        password_path='/admin/usuarios/contrasena.php?id=2'
        assert request(anonymous,password_path)[0]==303
        assert request(editor,password_path)[0]==403 and request(editor,password_path,dict(contrasena='manipulada'))[0]==403
        for suffix,expected_status in [('id=0',400),('id[]=1',400),('id=99999',404)]:assert request(admin,'/admin/usuarios/contrasena.php?'+suffix)[0]==expected_status
        def password_form(c,target=2):
            status,body,_=request(c,'/admin/usuarios/contrasena.php?id='+str(target));assert status==200
            assert '$2y$' not in body and 'auth_version' not in body and 'value="'+password+'"' not in body
            assert ('name="actual"' in body)==(target==1)
            return {key:re.search('name="'+key+'" value="([^"]+)"',body)[1] for key in ['csrf_token','intento']}
        new_password=secrets.token_urlsafe(24)
        snap=db('fixture');profile_before=db('profile')
        bad=password_form(admin);bad.update(csrf_token='invalid',contrasena=new_password,confirmacion=new_password)
        assert request(admin,password_path,bad)[0]==403 and db('fixture')==snap
        for changes in [dict(confirmacion='distinta'),dict(contrasena='corta'),dict(contrasena='a'*73),dict(contrasena='á'*37),dict(contrasena='Clave con\ncontrol')]:
            data=password_form(admin);data.update(contrasena=new_password,confirmacion=new_password);data.update(changes)
            status,body,_=request(admin,password_path,data)
            assert status==422 and new_password not in body and '$2y$' not in body and db('fixture')==snap
        data=password_form(admin);stale=password_form(admin)
        data.update(contrasena=new_password,confirmacion=new_password,nombre='NO CAMBIAR',correo='no@example.invalid',rol='Administrador',estado='inactivo')
        assert request(admin,password_path,data)[0]==303
        assert request(admin,password_path,data)[0]==409
        status,body,_=request(admin,path)
        assert status==200 and 'La contraseña del usuario se actualizó correctamente.' in body
        assert 'La contraseña del usuario se actualizó correctamente.' not in request(admin,path)[1]
        assert request(editor,'/admin/mensajes/index.php')[0]==303
        assert db('profile')==profile_before
        check=db('created',email='editor@example.invalid',password=new_password);assert check['protected'] and int(check['version'])==1
        assert not db('created',email='editor@example.invalid',password=password)['protected']
        stale.update(contrasena=password,confirmacion=password)
        assert request(admin,password_path,stale)[0]==409
        # Dos procesos PDO intentan la misma revisión; únicamente uno puede confirmarse.
        race_password=secrets.token_urlsafe(24)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            results=list(pool.map(lambda _:db('password_change',id=2,input=dict(contrasena=race_password,confirmacion=race_password),revision='1',actor=dict(id=1,rol='Administrador',auth_version=1)),range(2)))
        assert sum(r['ok'] for r in results)==1 and sum(r.get('conflict',False) for r in results)==1
        assert db('profile')==profile_before
        # Login de la cuenta afectada: contraseña vieja rechazada, nueva aceptada.
        def login_with(c,email,secret):
            status,body,_=request(c,'/admin/login.php');assert status==200
            token=re.search(r'name="csrf_token" value="([^"]+)"',body)[1]
            return request(c,'/admin/login.php',dict(csrf_token=token,correo=email,contrasena=secret))[0]
        reset_editor=client();assert login_with(reset_editor,'editor@example.invalid',password)==200
        assert login_with(reset_editor,'editor@example.invalid',race_password)==303
        assert request(reset_editor,'/admin/mensajes/index.php')[0]==200
        # Contraseña propia: requiere la actual y cierra también la sesión que guarda.
        own_path='/admin/usuarios/contrasena.php?id=1';own_new=secrets.token_urlsafe(24)
        snap=db('fixture')
        wrong=password_form(admin,1);wrong.update(actual='incorrecta',contrasena=own_new,confirmacion=own_new)
        status,body,_=request(admin,own_path,wrong)
        assert status==422 and own_new not in body and db('fixture')==snap
        another_admin=client();assert login_with(another_admin,'admin@example.invalid',password)==303
        own=password_form(admin,1);own.update(actual=password,contrasena=own_new,confirmacion=own_new)
        status,body,headers=request(admin,own_path,own)
        assert status==303 and headers['Location']=='../login.php'
        assert request(admin,path)[0]==303 and request(another_admin,path)[0]==303
        status,body,_=request(admin,'/admin/login.php')
        assert status==200 and 'Su contraseña se actualizó correctamente.' in body and own_new not in body and password not in body
        assert 'Su contraseña se actualizó correctamente.' not in request(admin,'/admin/login.php')[1]
        assert login_with(admin,'admin@example.invalid',password)==200
        assert login_with(admin,'admin@example.invalid',own_new)==303 and request(admin,path)[0]==200
        assert db('profile')==profile_before
        original_password=password
        password=own_new
        before['fixture']=db('fixture')
        print('PASS contraseñas: permisos, CSRF, limites, confirmacion, actual incorrecta, cambio ajeno y propio, PRG, repeticion, conflicto, dos procesos PDO, revocacion y nuevo login; nombre/correo/rol/estado intactos')
        state_path='/admin/usuarios/estado.php?id=2'
        assert request(anonymous,state_path)[0]==303
        assert request(reset_editor,state_path)[0]==403 and request(reset_editor,state_path,dict(estado='inactivo'))[0]==403
        for suffix,expected_status in [('id=0',400),('id[]=1',400),('id=99999',404)]:assert request(admin,'/admin/usuarios/estado.php?'+suffix)[0]==expected_status
        def state_form(c,target=2):
            snapshot=db('fixture')
            status,body,_=request(c,'/admin/usuarios/estado.php?id='+str(target));assert status==200
            assert 'Cancelar' in body
            assert ('credenciales vigentes' if 'name="estado" value="activo"' in body else 'perderá el acceso') in body
            assert db('fixture')==snapshot  # GET y cancelar no modifican datos.
            return {key:re.search('name="'+key+'" value="([^"]+)"',body)[1] for key in ['csrf_token','intento','estado']}
        own=state_form(admin,1);own['confirmar']='1';assert request(admin,'/admin/usuarios/estado.php?id=1',own)[0]==403
        initial_meta=db('state_meta',id=2)
        for changes in [dict(csrf_token='bad'),dict(estado='bloqueado'),dict(estado='activo'),dict(confirmar='0')]:
            data=state_form(admin);data['confirmar']='1';data.update(changes)
            snapshot=db('fixture');status,body,_=request(admin,state_path,data)
            assert status==(403 if 'csrf_token' in changes else 422) and db('fixture')==snapshot
        data=state_form(admin);stale=state_form(admin);data.update(confirmar='1',nombre='NO MODIFICAR',correo='no@example.invalid',rol='Administrador',contrasena='ignorada')
        baseline=db('state_preserved')
        assert request(admin,state_path,data)[0]==303 and db('state_preserved')==baseline
        assert request(admin,state_path,data)[0]==409
        status,body,_=request(admin,path);assert status==200 and 'El usuario se desactivó correctamente.' in body
        after=db('state_meta',id=2);assert after['estado']=='inactivo' and int(after['auth_version'])==int(initial_meta['auth_version'])+1
        # Mantener una sesión antigua sin consultar hasta después de reactivar.
        assert login_with(client(),'editor@example.invalid',race_password)==200
        stale['confirmar']='1';assert request(admin,state_path,stale)[0]==409
        activate=state_form(admin);activate['confirmar']='1';baseline=db('state_preserved')
        assert request(admin,state_path,activate)[0]==303 and db('state_preserved')==baseline
        status,body,_=request(admin,path);assert 'El usuario se activó correctamente.' in body
        after=db('state_meta',id=2);assert after['estado']=='activo' and int(after['auth_version'])==int(initial_meta['auth_version'])+2
        assert request(reset_editor,'/admin/mensajes/index.php')[0]==303
        assert login_with(reset_editor,'editor@example.invalid',race_password)==303 and request(reset_editor,'/admin/mensajes/index.php')[0]==200
        # Otro Administrador: conservar credenciales y rechazar su acceso mientras está inactivo.
        third_admin=client();third_email=next(row['correo'] for row in db('profile') if int(row['id'])==26)
        assert login_with(third_admin,third_email,original_password)==303
        for desired_state in ['inactivo','activo']:
            data=state_form(admin,26);data['confirmar']='1';baseline=db('state_preserved')
            assert request(admin,'/admin/usuarios/estado.php?id=26',data)[0]==303 and db('state_preserved')==baseline
            assert db('state_meta',id=26)['estado']==desired_state
            if desired_state=='inactivo':
                assert request(third_admin,path)[0]==303 and login_with(client(),third_email,original_password)==200
            else:
                assert login_with(third_admin,third_email,original_password)==303 and request(third_admin,path)[0]==200
        # Dos operaciones simultáneas sobre la misma revisión: una sola confirmación.
        meta=db('state_meta',id=2);admin_meta=db('state_meta',id=1)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            states=list(pool.map(lambda _:db('change_state',id=2,estado='inactivo',revision=str(meta['auth_version']),actor=dict(id=1,rol='Administrador',auth_version=admin_meta['auth_version'])),range(2)))
        assert sum(r['ok'] for r in states)==1 and sum(r.get('conflict',False) for r in states)==1
        assert request(reset_editor,'/admin/mensajes/index.php')[0]==303
        data=state_form(admin);data['confirmar']='1';assert request(admin,state_path,data)[0]==303
        # Ambas fechas del listado usan el mismo formato local, y se conserva NULL.
        status,body,_=request(admin,path+'?q=persona4%40')
        assert status==200 and '01/10/2026, 12:00 p. m.' in body and '15/10/2026, 1:00 p. m.' in body
        assert '2026-10-01 12:00:00' not in body
        assert 'Sin registro' in request(admin,path+'?q=persona5%40')[1]
        before['fixture']=db('fixture')
        print('PASS estado: confirmaciones GET sin escrituras, cancelar, POST/CSRF, roles, propios, parametros/estados manipulados, repeticion, conflicto, reactivar Editor y Admin, revocacion y credenciales vigentes')
        print('PASS concurrencia: dos procesos PDO, un cambio de estado y un conflicto; datos historicos, hash y rol conservados')
        print('PASS fechas: creacion y ultimo acceso con formato local identico y NULL sin registro')
        if '--preview' in sys.argv:
            immutable=db('immutable')
            flag=folder/'finish.flag';print('PREVIEW_URL='+base+'/admin/login.php',flush=True);print('TEST_PASSWORD='+password,flush=True);print('FINISH_FLAG='+str(flag),flush=True)
            deadline=time.time()+240
            while not flag.exists() and time.time()<deadline:time.sleep(.5)
            assert db('immutable')==immutable
            before['fixture']=db('fixture')
        assert db('fixture')==before['fixture']
    finally:
        if server is not None:server.terminate();server.wait(timeout=10)
        if created:
            result=db('cleanup');assert result['removed'] and result['source']==before['source'] and result['alive']==1
            print('PASS limpieza: base, cuentas y sesiones sinteticas eliminadas; datos y estructura municipales intactos')
print('PASS archivos temporales eliminados')
