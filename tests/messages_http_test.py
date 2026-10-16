"""Prueba optativa de la bandeja real con MariaDB y sesiones completamente aisladas."""
import concurrent.futures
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
    print('OMITIDA: ejecutar con --isolated; necesita permiso para una base MariaDB temporal.')
    raise SystemExit(0)
ROOT=Path(__file__).resolve().parents[1]
PHP=shutil.which('php') or r'C:\xampp\php\php.exe'
BRIDGE=r'''<?php
require $argv[1].'/config/database.php';
$a=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$name=getenv('MESSAGES_TEST_DB');
if(!preg_match('/\Atmp_messages_http_[a-f0-9]{16}\z/',$name))throw new RuntimeException('Nombre inseguro');
$p=obtener_conexion();if($p->query('SELECT DATABASE()')->fetchColumn()!=='municipalidad_la_libertad')throw new RuntimeException('Base origen inesperada');
function snapshot($p){$x=[];foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$t)$x[$t]=[$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1],$p->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn()];return hash('sha256',json_encode($x));}
if($a['action']==='setup'){
 $s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);if($s->fetchColumn()!=0)throw new RuntimeException('Base preexistente');$before=snapshot($p);
 $p->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 try{
 putenv('DB_NAME='.$name);$db=obtener_conexion();foreach(['roles','usuarios','mensajes_contacto']as$t){$ddl=$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1];if(str_contains($ddl,'`municipalidad_la_libertad`.'))throw new RuntimeException('Referencia externa');$db->exec($ddl);}
 $userColumns=$db->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);if(!in_array('auth_version',$userColumns,true))$db->exec(file_get_contents($argv[1].'/database/migrations/20261016_usuarios_auth_version.sql'));
 $columns=$db->query('SHOW COLUMNS FROM mensajes_contacto')->fetchAll(PDO::FETCH_COLUMN);if(!in_array('revision',$columns,true))$db->exec(file_get_contents($argv[1].'/database/migrations/20261015_mensajes_revision.sql'));
 $db->exec("INSERT INTO roles(id,nombre)VALUES(1,'Administrador'),(2,'Editor'),(3,'Visitante')");
 $s=$db->prepare("INSERT INTO usuarios(id,rol_id,nombre,correo,password_hash,estado)VALUES(?,?,?,?,?,'activo')");foreach([1=>'admin',2=>'editor',3=>'visitante']as$id=>$label)$s->execute([$id,$id,'Usuario sintetico '.$label,$label.'@example.invalid',password_hash($a['password'],PASSWORD_DEFAULT)]);
 $s=$db->prepare('INSERT INTO mensajes_contacto(id,nombre_completo,correo,asunto,mensaje,fecha_recepcion)VALUES(?,?,?,?,?,?)');
 for($i=1;$i<=45;$i++)$s->execute([$i,'TEMP AISLADO '.$i,'persona'.$i.'@example.invalid',$i===45?'Prueba <img src=x onerror=alert(1)>':'Grupo '.$i,$i===45?"BODY_PRIVATE <script>alert(1)</script>\nSegunda linea ".str_repeat('X',200):'Mensaje temporal sin datos personales','2026-10-01 12:00:00']);
 }catch(Throwable$e){$p->exec('DROP DATABASE `'.$name.'`');throw $e;}
 echo json_encode(['snapshot'=>$before]);exit;
}
if($a['action']==='cleanup'){$p->exec('DROP DATABASE `'.$name.'`');$s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);echo json_encode(['removed'=>$s->fetchColumn()==0,'snapshot'=>snapshot($p),'alive'=>$p->query('SELECT 1')->fetchColumn()]);exit;}
putenv('DB_NAME='.$name);$db=obtener_conexion();
if($a['action']==='auth_version'){$db->beginTransaction();require $argv[1].'/admin/usuarios/includes/functions.php';usuarios_bloquear_cambio($db,1,2,'Editor','activo');usuarios_incrementar_auth_version($db,2);$db->commit();echo 'true';}
if($a['action']==='auth_password'){$db->beginTransaction();require $argv[1].'/admin/usuarios/includes/functions.php';usuarios_bloquear_cambio($db,1,2,'Editor','activo');$s=$db->prepare('UPDATE usuarios SET password_hash=? WHERE id=2');$s->execute([usuarios_password_hash($a['password'])]);usuarios_incrementar_auth_version($db,2);$db->commit();echo 'true';}
if($a['action']==='auth_state'){$db->beginTransaction();require $argv[1].'/admin/usuarios/includes/functions.php';usuarios_bloquear_cambio($db,1,2,'Editor',$a['state']);$s=$db->prepare('UPDATE usuarios SET estado=? WHERE id=2');$s->execute([$a['state']]);usuarios_incrementar_auth_version($db,2);$db->commit();echo 'true';}
if($a['action']==='auth_session'){
 if(!preg_match('/\A[a-zA-Z0-9,-]{16,128}\z/',$a['sid']))throw new RuntimeException();
 session_name('MUNI_ADMIN_SESSID');session_save_path(__DIR__.'/sessions');session_id($a['sid']);session_start();
 if($a['mode']==='past'){$_SESSION['admin_started_at']=time()-120;$_SESSION['admin_last_human_at']=time()-60;}
 if($a['mode']==='idle'){$_SESSION['admin_started_at']=time()-3600;$_SESSION['admin_last_human_at']=time()-1800;}
 if($a['mode']==='absolute'){$_SESSION['admin_started_at']=time()-43200;$_SESSION['admin_last_human_at']=time()-10;}
 if($a['mode']==='legacy')unset($_SESSION['admin_auth_version']);
 echo json_encode(['last'=>$_SESSION['admin_last_human_at']??null,'id'=>$_SESSION['admin_user_id']??null]);session_write_close();
}
if($a['action']==='row'){$s=$db->prepare('SELECT * FROM mensajes_contacto WHERE id=?');$s->execute([45]);echo json_encode($s->fetch());}
if($a['action']==='row_id'){$s=$db->prepare('SELECT * FROM mensajes_contacto WHERE id=?');$s->execute([$a['id']]);echo json_encode($s->fetch());}
if($a['action']==='count')echo json_encode($db->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn());
if($a['action']==='fail_count'){$db->exec('RENAME TABLE mensajes_contacto TO mensajes_contacto_unavailable');echo 'true';}
if($a['action']==='restore_count'){$db->exec('RENAME TABLE mensajes_contacto_unavailable TO mensajes_contacto');echo 'true';}
'''
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args): return None

def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
with tempfile.TemporaryDirectory(prefix='messages-http-') as temporary:
    folder=Path(temporary).resolve();assert folder.name.startswith('messages-http-')
    helper=folder/'bridge.php';helper.write_text(BRIDGE,encoding='utf-8')
    sessions=folder/'sessions';sessions.mkdir()
    env=os.environ.copy();env['MESSAGES_TEST_DB']='tmp_messages_http_'+secrets.token_hex(8)
    server=None;created=False
    def db(action,**kwargs):
        p=subprocess.run([PHP,str(helper),str(ROOT)],input=json.dumps(dict(action=action,**kwargs)).encode(),capture_output=True,env=env,timeout=30)
        assert p.returncode==0,'Error del helper aislado; detalles omitidos.'
        return json.loads(p.stdout)
    try:
        password=secrets.token_urlsafe(24);before=db('setup',password=password);created=True
        # Facilita recuperar una limpieza si un ejecutor externo termina abruptamente la prueba.
        (folder/'owner.json').write_text(json.dumps({'database':env['MESSAGES_TEST_DB'],'source_snapshot':before['snapshot']}),encoding='utf-8')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        server_env=env.copy();server_env['DB_NAME']=env['MESSAGES_TEST_DB'];server_env['CONTACT_STATE_DIR']=str(folder/'contact-state');server_env['AUTH_STATE_DIR']=str(folder/'auth-state')
        server=subprocess.Popen([PHP,'-d','session.save_path='+str(sessions),'-S',f'127.0.0.1:{port}','-t',str(ROOT)],env=server_env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        base=f'http://127.0.0.1:{port}'
        admin,editor,visitor,anonymous=client(),client(),client(),client()
        def request(c,path,data=None,method=None):
            req=urllib.request.Request(base+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,method=method)
            try:r=c.open(req,timeout=15)
            except urllib.error.HTTPError as e:r=e
            with r:return r.status,r.read().decode('utf-8'),dict(r.headers)
        for _ in range(40):
            try:request(anonymous,'/admin/login.php');break
            except urllib.error.URLError:time.sleep(.1)
        def csrf(body):return re.search(r'name="csrf_token" value="([^"]+)"',body)[1]
        def revision(body):return re.search(r'name="revision" value="([0-9]+)"',body)[1]
        def login(c,label):
            s,b,_=request(c,'/admin/login.php');assert s==200
            assert request(c,'/admin/login.php',{'csrf_token':csrf(b),'correo':label+'@example.invalid','contrasena':password})[0]==303
        for path in ['/admin/mensajes/index.php','/admin/mensajes/ver.php?id=45','/admin/mensajes/notificaciones.php']:
            s,b,h=request(anonymous,path);assert s==303 and h['Location']=='../login.php' and 'BODY_PRIVATE' not in b
        for c,label in [(admin,'admin'),(editor,'editor'),(visitor,'visitante')]:login(c,label)
        for path in ['/admin/mensajes/index.php','/admin/mensajes/ver.php?id=45','/admin/mensajes/notificaciones.php']:
            assert request(visitor,path)[0]==403
        def notification(c,expected):
            s,b,h=request(c,'/admin/mensajes/notificaciones.php')
            assert s==200 and json.loads(b)=={'nuevos':expected} and 'no-store' in h['Cache-Control'] and h['Content-Type'].startswith('application/json')
            assert not any(x in b for x in ['BODY_PRIVATE','persona','@','nombre','correo'])
        for c in [admin,editor]:
            notification(c,45)
            s,b,_=request(c,'/admin/index.php');assert s==200 and 'Hay 45 mensajes nuevos pendientes' in b and 'mensajes/index.php?estado=nuevo' in b
            assert 'data-message-new-count' in b and 'data-message-notifications-url="mensajes/notificaciones.php"' in b
            assert request(c,'/admin/mensajes/notificaciones.php',{},method='POST')[0]==405
        for c in [admin,editor]:
            s,b,h=request(c,'/admin/mensajes/index.php');assert s==200 and b.count('href="ver.php?id=')==20 and 'no-store' in h['Cache-Control'] and 'noindex' in h['X-Robots-Tag']
            assert 'Mensajes de contacto' in b and ('usuarios/index.php' in b)==(c is admin) and '<img src=x onerror=alert(1)>' not in b
            s,b,_=request(c,'/admin/mensajes/index.php?pagina=3');assert s==200 and b.count('href="ver.php?id=')==5
            for q in ['persona45@','TEMP AISLADO 45','Prueba <img']:
                s,b,_=request(c,'/admin/mensajes/index.php?'+urllib.parse.urlencode({'q':q}));assert s==200 and b.count('href="ver.php?id=')==1
            assert request(c,'/admin/mensajes/index.php?desde=2026-02-30')[0]==400
            assert request(c,'/admin/mensajes/index.php?estado=eliminado')[0]==400
            s,b,_=request(c,'/admin/mensajes/index.php?desde=2026-10-02');assert s==200 and b.count('href="ver.php?id=')==0
        print('PASS permisos reales Admin/Editor, anonimo, otro rol, filtros, búsqueda, paginación y privacidad')
        s,b,_=request(admin,'/admin/mensajes/ver.php?id=45');assert s==200 and revision(b)=='0' and '&lt;script&gt;alert(1)&lt;/script&gt;<br>' in b and db('row')['estado']=='nuevo'
        stale=revision(b);ta=csrf(b)
        s,b,_=request(editor,'/admin/mensajes/ver.php?id=45');te=csrf(b)
        def post(c,state,rev,token=None,action='estado',**extra):return request(c,'/admin/mensajes/ver.php?id=45',dict(csrf_token=token or te,accion=action,estado=state,revision=str(rev),**extra))
        assert post(editor,'atendido',0,'invalid')[0]==400
        assert post(editor,'eliminado',0)[0]==400
        assert post(editor,'atendido',0,action='eliminar')[0]==400
        assert post(admin,'atendido',0,ta,action='eliminar')[0]==400
        assert request(editor,'/admin/mensajes/ver.php?id=45',method='DELETE')[0]==405
        assert request(admin,'/admin/mensajes/index.php',{})[0]==405
        assert request(editor,'/admin/mensajes/eliminar.php')[0]==403
        assert db('row')['revision']==0 and db('count')==45
        assert post(editor,'en_seguimiento',0)[0]==303
        notification(admin,44);notification(editor,44)
        assert post(admin,'atendido',stale,ta)[0]==409 and db('row')['estado']=='en_seguimiento'
        assert post(editor,'atendido',1,atendido_por='1')[0]==303
        row=db('row');assert row['atendido_por']==2 and row['atendido_at'] is not None and row['revision']==2
        assert post(admin,'atendido',2,ta)[0]==303 and db('row')==row
        # La bandeja general y su búsqueda incluyen atendidos para ambos roles.
        for c in [admin,editor]:
            s,b,_=request(c,'/admin/mensajes/index.php?q=TEMP+AISLADO+45')
            assert s==200 and 'ver.php?id=45' in b and 'Atendido' in b
            assert re.search(r'href="[^"]*mensajes/index.php"',b)
            assert 'ver.php?id=45' not in request(c,'/admin/mensajes/index.php?estado=nuevo&q=TEMP+AISLADO+45')[1]
            assert 'ver.php?id=45' in request(c,'/admin/mensajes/index.php?estado=atendido&q=TEMP+AISLADO+45')[1]
        # Cerrar e iniciar sesión no cambia la visibilidad ni la persistencia.
        assert request(editor,'/admin/logout.php',dict(csrf_token=te))[0]==303
        login(editor,'editor')
        s,b,_=request(editor,'/admin/mensajes/index.php?q=TEMP+AISLADO+45')
        assert s==200 and 'ver.php?id=45' in b and 'Atendido' in b
        context=urllib.parse.urlencode(dict(q='TEMP AISLADO 45',estado='atendido',desde='2026-10-01',hasta='2026-10-01',pagina='2'),quote_via=urllib.parse.quote)
        detail='/admin/mensajes/ver.php?id=45&'+context
        s,b,_=request(editor,detail);te=csrf(b)
        assert s==200 and 'Volver a mensajes' in b and 'pagina=2' in b
        s,_,h=request(editor,detail,dict(csrf_token=te,accion='estado',estado='atendido',revision='2'))
        assert s==303 and h['Location']=='ver.php?id=45&'+context and db('row')==row
        s,b,_=request(editor,'/admin/mensajes/ver.php?id=45');te=csrf(b)
        print('PASS atendidos persistentes: búsqueda global, filtros explícitos, logout/login y navegación conservada')

        assert post(editor,'en_seguimiento',2)[0]==303
        row=db('row');assert row['atendido_por'] is None and row['atendido_at'] is None and row['revision']==3
        assert post(admin,'nuevo',3,ta)[0]==303
        assert post(editor,'atendido',0)[0]==409 and db('row')['estado']=='nuevo'
        assert db('row')['revision']==4
        notification(admin,45)
        for path in ['/admin/mensajes/ver.php?id=0','/admin/mensajes/ver.php?id[]=45','/admin/mensajes/ver.php?id=999']:
            assert request(editor,path)[0]==404
        assert request(anonymous,'/includes/contact_repository.php?id=45')[1]==''
        assert 'BODY_PRIVATE' not in request(anonymous,'/pages/contacto.php?id=45')[1]
        print('PASS CSRF, acciones manipuladas, acción de estado cerrada, atención/reapertura, no-op y conflicto A-B-A 409')
        race_code = r'''
require $argv[1].'/config/database.php';require $argv[1].'/admin/mensajes/includes/functions.php';
$p=obtener_conexion();if(!str_starts_with($p->query('SELECT DATABASE()')->fetchColumn(),'tmp_messages_http_'))exit(2);
$actor=['id'=>(int)$argv[2],'rol'=>$argv[2]==='1'?'Administrador':'Editor'];
try{mensajes_cambiar_estado($p,44,'atendido',0,$actor);echo 'updated';}
catch(DomainException){echo 'conflict';}
'''
        def race(actor):
            result=subprocess.run([PHP,'-r',race_code,str(ROOT),str(actor)],env=server_env,capture_output=True,timeout=20)
            assert result.returncode==0 and not result.stderr
            return result.stdout.decode()
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            race_results=list(pool.map(race,[1,2]))
        assert sorted(race_results)==['conflict','updated']
        notification(admin,44)
        print('PASS concurrencia real: dos procesos PDO, una actualización y un conflicto sin sobrescritura')
        # Sin nuevos: solo se modifica la base temporal propia, sin tocar datos municipales.
        clear_code=r'''
require $argv[1].'/config/database.php';$p=obtener_conexion();if(!str_starts_with($p->query('SELECT DATABASE()')->fetchColumn(),'tmp_messages_http_'))exit(2);
$p->exec("UPDATE mensajes_contacto SET estado='en_seguimiento',revision=revision+1 WHERE estado='nuevo'");
'''
        result=subprocess.run([PHP,'-r',clear_code,str(ROOT)],env=server_env,capture_output=True,timeout=20)
        assert result.returncode==0
        notification(editor,0)
        s,b,_=request(admin,'/admin/index.php');assert s==200 and 'No hay mensajes nuevos.' in b and b.count('data-message-new-count aria-hidden="true" hidden')==2
        # Recuperar únicamente los estados sintéticos para la revisión visual, en la base aislada.
        reset_code=clear_code.replace("estado='en_seguimiento',revision=revision+1 WHERE estado='nuevo'","estado='nuevo',revision=revision+1 WHERE estado='en_seguimiento'")
        assert subprocess.run([PHP,'-r',reset_code,str(ROOT)],env=server_env,capture_output=True,timeout=20).returncode==0
        db('fail_count')
        s,b,_=request(editor,'/admin/mensajes/notificaciones.php');assert s==503 and 'error' in json.loads(b) and 'SQL' not in b and 'nuevos' not in json.loads(b)
        s,b,_=request(admin,'/admin/index.php');assert s==200 and 'El conteo de mensajes nuevos no está disponible' in b
        db('restore_count');notification(editor,44)
        print('PASS notificaciones: roles, JSON sin datos privados, enlaces, cambios de estado y cero discreto')

        # Eliminación individual exclusivamente de fixtures en esta base aislada.
        def delete_post(c,ident,rev,token,confirm='si'):
            return request(c,'/admin/mensajes/eliminar.php',dict(id=str(ident),revision=str(rev),csrf_token=token,confirmacion=confirm))
        row=db('row_id',id=43);rev=row['revision']
        s,b,_=request(admin,'/admin/mensajes/ver.php?id=43');assert s==200 and 'Eliminar mensaje' in b
        s,b,_=request(editor,'/admin/mensajes/ver.php?id=43');assert s==200 and 'Eliminar mensaje' not in b
        te=csrf(b)
        for c in [editor,visitor]:
            assert request(c,'/admin/mensajes/eliminar.php?id=43&revision='+str(rev))[0]==403
            assert delete_post(c,43,rev,te)[0]==403
        assert request(anonymous,'/admin/mensajes/eliminar.php?id=43&revision='+str(rev))[0]==303
        assert delete_post(anonymous,43,rev,'invalid')[0]==303
        path='/admin/mensajes/eliminar.php?id=43&revision='+str(rev)
        s,b,_=request(admin,path);assert s==200
        assert '¿Está seguro de que desea eliminar este mensaje? Esta acción es permanente y no podrá deshacerse' in b
        assert 'Cancelar' in b and 'Sí, eliminar mensaje' in b and 'method="post" action="eliminar.php"' in b
        ta=csrf(b)
        assert db('row_id',id=43)==row and db('count')==45
        assert request(admin,'/admin/mensajes/ver.php?id=43')[0]==200 and db('row_id',id=43)==row
        assert delete_post(admin,43,rev,'invalid')[0]==400 and db('row_id',id=43)==row
        assert delete_post(admin,43,rev,ta,'no')[0]==400 and db('row_id',id=43)==row
        assert request(admin,'/admin/mensajes/eliminar.php?id[]=43&revision=0')[0]==400
        assert request(admin,path,method='DELETE')[0]==405
        s,_,h=delete_post(admin,43,rev,ta);assert s==303 and h['Location']=='index.php'
        assert db('row_id',id=43) is False and db('count')==44
        s,b,_=request(admin,'/admin/mensajes/index.php');assert s==200 and 'El mensaje fue eliminado correctamente.' in b and 'ver.php?id=43' not in b
        assert 'El mensaje fue eliminado correctamente.' not in request(admin,'/admin/mensajes/index.php')[1]
        notification(admin,43);notification(editor,43)
        s,b,_=delete_post(admin,43,rev,ta);assert s==409 and 'ya no está disponible' in b and 'El mensaje fue eliminado correctamente.' not in b
        print('PASS eliminar: confirmacion GET sin escrituras, cancelar, CSRF, roles, POST individual, PRG, aviso unico y contador')
        row=db('row_id',id=42);old=row['revision']
        s,b,_=request(editor,'/admin/mensajes/ver.php?id=42')
        assert request(editor,'/admin/mensajes/ver.php?id=42',dict(csrf_token=csrf(b),accion='estado',estado='en_seguimiento',revision=str(old)))[0]==303
        assert delete_post(admin,42,old,ta)[0]==409 and db('row_id',id=42)['estado']=='en_seguimiento'
        assert request(admin,'/admin/mensajes/eliminar.php?id=42&revision='+str(old))[0]==409
        assert delete_post(admin,42,old+1,ta)[0]==303 and db('count')==43
        notification(admin,42)
        # Carrera real en dos conexiones PDO: una eliminación, un conflicto, sin reintentos.
        delete_code=r"""
require $argv[1].'/config/database.php';require $argv[1].'/admin/mensajes/includes/functions.php';
$p=obtener_conexion();if(!str_starts_with($p->query('SELECT DATABASE()')->fetchColumn(),'tmp_messages_http_'))exit(2);
try{mensajes_eliminar($p,41,(int)$argv[2],['id'=>1,'rol'=>'Administrador']);echo 'deleted';}
catch(OutOfBoundsException){echo 'conflict';}
"""
        current=db('row_id',id=41)['revision']
        def delete_race(_):
            r=subprocess.run([PHP,'-r',delete_code,str(ROOT),str(current)],env=server_env,capture_output=True,timeout=20)
            assert r.returncode==0 and not r.stderr
            return r.stdout.decode()
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:out=list(pool.map(delete_race,[1,2]))
        assert sorted(out)==['conflict','deleted'] and db('count')==42
        notification(admin,41)
        print('PASS eliminar: revision obsoleta 409, cambios preservados, dos procesos concurrentes y una sola eliminacion')

        # Seguridad de autenticación real: todas las cuentas y sesiones son fixtures aislados.
        def sid(c):
            jar=next(h.cookiejar for h in c.handlers if isinstance(h,urllib.request.HTTPCookieProcessor))
            return next(k.value for k in jar if k.name=='MUNI_ADMIN_SESSID')
        probe=client();login(probe,'editor')
        past=db('auth_session',sid=sid(probe),mode='past')
        assert request(probe,'/admin/mensajes/notificaciones.php')[0]==200
        assert db('auth_session',sid=sid(probe),mode='read')['last']==past['last']
        assert request(probe,'/admin/mensajes/index.php')[0]==200
        assert db('auth_session',sid=sid(probe),mode='read')['last']>past['last']
        for mode in ['idle','absolute','legacy']:
            db('auth_session',sid=sid(probe),mode=mode)
            assert request(probe,'/admin/mensajes/notificaciones.php')[0]==303
            login(probe,'editor')
        db('auth_version');assert request(probe,'/admin/mensajes/index.php')[0]==303
        login(probe,'editor')
        new_password=secrets.token_urlsafe(24)
        db('auth_password',password=new_password);assert request(probe,'/admin/mensajes/index.php')[0]==303
        s,b,_=request(probe,'/admin/login.php')
        s,b,_=request(probe,'/admin/login.php',dict(csrf_token=csrf(b),correo='editor@example.invalid',contrasena=new_password));assert s==303
        db('auth_password',password=password);assert request(probe,'/admin/mensajes/index.php')[0]==303
        login(probe,'editor')
        untouched=client();login(untouched,'editor')
        db('auth_state',state='inactivo');assert request(probe,'/admin/mensajes/index.php')[0]==303
        db('auth_state',state='activo');assert request(probe,'/admin/mensajes/index.php')[0]==303
        assert request(untouched,'/admin/mensajes/index.php')[0]==303
        login(probe,'editor');old_sid=sid(probe);login(probe,'admin');assert sid(probe)!=old_sid
        assert 'Administrador' in request(probe,'/admin/mensajes/index.php')[1]
        assert request(probe,'/admin/logout.php')[0]==400
        s,b,_=request(probe,'/admin/index.php');token=csrf(b)
        assert request(probe,'/admin/logout.php',dict(csrf_token='invalid'))[0]==400
        assert request(probe,'/admin/logout.php',dict(csrf_token=token))[0]==303
        assert request(probe,'/admin/mensajes/notificaciones.php')[0]==303
        failed=client()
        for i in range(8):
            s,b,_=request(failed,'/admin/login.php');assert s==200
            s,b,_=request(failed,'/admin/login.php',dict(csrf_token=csrf(b),correo='editor@example.invalid',contrasena='incorrecta-temporal'))
            assert s==200 and 'No se pudo iniciar sesión.' in b
        s,b,_=request(failed,'/admin/login.php')
        s,b,_=request(failed,'/admin/login.php',dict(csrf_token=csrf(b),correo='editor@example.invalid',contrasena=password))
        assert s==200 and 'No se pudo iniciar sesión.' in b
        # Otro correo de la misma IP conserva acceso: no hay bloqueo global de la cuenta/IP por ocho errores.
        login(failed,'admin')
        print('PASS auth: login válido/inválido, versión revocada, cuenta inactiva, legado, caducidad, sondeo, logout y límite localizado')

        if '--preview' in sys.argv:
            flag=folder/'finish.flag'
            print('PREVIEW_URL='+base+'/admin/login.php',flush=True)
            print('TEST_PASSWORD='+password,flush=True)
            print('FINISH_FLAG='+str(flag),flush=True)
            deadline=time.time()+240
            while not flag.exists() and time.time()<deadline:time.sleep(.5)
        assert db('count')==42
    finally:
        if server is not None:server.terminate();server.wait(timeout=10)
        if created:
            result=db('cleanup');assert result['removed'] and result['snapshot']==before['snapshot'] and result['alive']==1
            print('PASS limpieza: fixtures restantes, usuarios y base temporal eliminados; tablas municipales intactas')
print('PASS limpieza de archivos y sesiones temporales')
