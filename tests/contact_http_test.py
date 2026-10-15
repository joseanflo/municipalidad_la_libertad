"""Integración HTTP optativa: recepción en MariaDB temporal, sin escrituras municipales."""
import concurrent.futures
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

if __name__ != '__main__':
    raise SystemExit('Ejecutar como script de prueba.')
if '--isolated' not in sys.argv:
    print('OMITIDA: requiere --isolated y permiso para crear/eliminar una base MariaDB temporal.')
    raise SystemExit(0)
ROOT = Path(__file__).resolve().parents[1]
PHP = shutil.which('php') or r'C:\xampp\php\php.exe'
BRIDGE = r'''<?php
require $argv[1].'/config/database.php';
$a=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$name=getenv('CONTACT_TEST_DB');
if(!preg_match('/\Atmp_contact_http_[a-f0-9]{16}\z/',$name))throw new RuntimeException('Base temporal invalida');
$p=obtener_conexion();if($p->query('SELECT DATABASE()')->fetchColumn()!=='municipalidad_la_libertad')throw new RuntimeException('Origen inesperado');
function source_snapshot($p){return hash('sha256',json_encode([$p->query('SHOW CREATE TABLE mensajes_contacto')->fetch(PDO::FETCH_NUM)[1],$p->query('SELECT COUNT(*) FROM mensajes_contacto')->fetchColumn()]));}
if($a['action']==='setup'){
 $s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);if($s->fetchColumn()!=0)throw new RuntimeException('Base preexistente');
 $snapshot=source_snapshot($p);$ddl=$p->query('SHOW CREATE TABLE mensajes_contacto')->fetch(PDO::FETCH_NUM)[1];if(!str_contains($ddl,'uq_mensajes_contacto_envio'))throw new RuntimeException('Migracion requerida');
 $p->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 try{putenv('DB_NAME='.$name);$q=obtener_conexion();foreach(['roles','usuarios','mensajes_contacto']as$t){$ddl=$p->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1];if(str_contains($ddl,'`municipalidad_la_libertad`.'))throw new RuntimeException('Referencia externa');$q->exec($ddl);}}
 catch(Throwable $e){$p->exec('DROP DATABASE `'.$name.'`');throw $e;}
 echo json_encode(['snapshot'=>$snapshot]);exit;
}
if($a['action']==='cleanup'){$p->exec('DROP DATABASE `'.$name.'`');$s=$p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$s->execute([$name]);echo json_encode(['removed'=>$s->fetchColumn()==0,'snapshot'=>source_snapshot($p),'alive'=>$p->query('SELECT 1')->fetchColumn()]);exit;}
putenv('DB_NAME='.$name);$q=obtener_conexion();
if($a['action']==='rows')echo json_encode($q->query('SELECT * FROM mensajes_contacto ORDER BY id')->fetchAll());
if($a['action']==='fail')$q->exec('RENAME TABLE mensajes_contacto TO mensajes_contacto_unavailable');
if($a['action']==='restore')$q->exec('RENAME TABLE mensajes_contacto_unavailable TO mensajes_contacto');
'''

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

with tempfile.TemporaryDirectory(prefix='contact-http-') as temporary:
    base = Path(temporary).resolve()
    # TemporaryDirectory crea una ubicación propia; nunca limpiar rutas suministradas por el formulario.
    assert base.name.startswith('contact-http-')
    state = base/'state'; state.mkdir()
    sessions = base/'sessions'; sessions.mkdir()
    helper = base/'bridge.php'; helper.write_text(BRIDGE,encoding='utf-8')
    env = os.environ.copy()
    name = 'tmp_contact_http_'+os.urandom(8).hex()
    env['CONTACT_TEST_DB'] = name
    env['CONTACT_STATE_DIR'] = str(state)
    server = None
    created = False
    def db(action):
        result = subprocess.run([PHP,str(helper),str(ROOT)],input=json.dumps({'action':action}).encode(),stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env,timeout=30)
        assert result.returncode == 0, 'Fallo del helper aislado; detalles omitidos.'
        return json.loads(result.stdout) if result.stdout else None
    def client():
        jar = http.cookiejar.CookieJar()
        return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar),NoRedirect()),jar
    try:
        baseline = db('setup'); created = True
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
        server_env=env.copy();server_env['DB_NAME']=name
        server=subprocess.Popen([PHP,'-d','session.save_path='+str(sessions),'-S',f'127.0.0.1:{port}','-t',str(ROOT)],env=server_env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,creationflags=getattr(subprocess,'CREATE_NO_WINDOW',0))
        url=f'http://127.0.0.1:{port}/pages/contacto.php'
        opener,jar=client()
        def request(data=None,method=None,who=None,path=None,cookie=None):
            req=urllib.request.Request(path or url,data=urllib.parse.urlencode(data).encode() if data is not None else None,method=method)
            if cookie: req.add_header('Cookie',cookie)
            try: result=(who or opener).open(req,timeout=15)
            except urllib.error.HTTPError as e:result=e
            with result:return result.status,result.headers,result.read().decode('utf-8')
        def get_token(who=None):
            status,headers,body=request(who=who)
            assert status==200 and 'Modo de prueba' not in body
            return re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1],body,headers
        def payload(token):
            return dict(csrf=token,sitio_web='',nombre='TEMP HTTP AISLADO',correo='test@example.invalid',asunto='Consulta sintetica',mensaje='BODY_PRIVATE_'+name)
        for _ in range(50):
            try:token,body,headers=get_token();break
            except urllib.error.URLError:time.sleep(.1)
        else:raise AssertionError('Servidor no disponible')
        assert 'httponly' in headers['Set-Cookie'].lower() and 'samesite=lax' in headers['Set-Cookie'].lower()
        data=payload(token)
        assert request(data)[0]==303
        assert 'Espere unos segundos' in get_token()[1] and db('rows')==[]
        assert request(dict(data,sitio_web='spam'))[0]==303
        assert 'validar el envío' in get_token()[1]
        assert request(dict(data,csrf='invalid'))[0]==303
        assert 'formulario venció' in get_token()[1]
        assert request(dict(data,correo='bad'))[0]==303
        # La espera mínima puede preceder a la validación de campos en este punto.
        get_token();assert db('rows')==[]
        time.sleep(3.1)
        cookie='; '.join(c.name+'='+c.value for c in jar)
        def double_click(_):return request(data,who=urllib.request.build_opener(NoRedirect()),cookie=cookie)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:results=list(pool.map(double_click,range(2)))
        assert all(s==303 and h['Location']=='contacto.php#contact-form-title' for s,h,_ in results)
        rows=db('rows');assert len(rows)==1 and rows[0]['estado']=='nuevo' and rows[0]['mensaje']==data['mensaje'] and rows[0]['nombre_completo']==data['nombre']
        new_token,body,_=get_token();assert new_token!=token and 'Su mensaje fue recibido correctamente' in body
        assert get_token()[0]==new_token and 'Su mensaje fue recibido correctamente' not in get_token()[1]
        before=(state/'limits.json').read_bytes()
        assert request(data)[0]==303 and 'Su mensaje fue recibido correctamente' in get_token()[1]
        assert len(db('rows'))==1 and (state/'limits.json').read_bytes()==before
        assert request(dict(data,mensaje='Contenido cambiado de prueba'))[0]==303
        assert 'ya fue utilizado' in get_token()[1] and len(db('rows'))==1
        assert data['mensaje'] not in body and rows[0]['envio_hash'] not in body and 'test@example.invalid' not in body
        assert request(path=url+'?id='+str(rows[0]['id'])+'&envio_hash='+rows[0]['envio_hash'])[0]==200
        assert data['mensaje'] not in request(path=url+'?id='+str(rows[0]['id']))[2]
        assert request(path=f'http://127.0.0.1:{port}/includes/contact_repository.php?id=1')[2]==''
        time.sleep(3.1)
        assert request(payload(new_token))[0]==303
        assert 'Su mensaje fue recibido correctamente' in get_token()[1] and len(db('rows'))==2
        print('PASS HTTP: recepcion MariaDB, doble clic, reenvio posterior a PRG, refresh y consulta legitima identica')
        other,_=client();failure_token,_,_=get_token(other);failure_data=payload(failure_token);time.sleep(3.1)
        db('fail')
        assert request(failure_data,who=other)[0]==303
        same_token,error_body,_=get_token(other)
        assert same_token==failure_token and 'No se pudo confirmar la recepción' in error_body and 'Su mensaje fue recibido correctamente' not in error_body
        assert all(word not in error_body for word in ['SQLSTATE','SELECT envio_hash','mensajes_contacto_unavailable'])
        db('restore');assert len(db('rows'))==2
        assert request(failure_data,who=other)[0]==303
        assert 'Su mensaje fue recibido correctamente' in get_token(other)[1] and len(db('rows'))==3
        print('PASS HTTP: fallo real SQL sin confirmacion, misma clave tras error y recuperacion sin duplicado')
        assert request(method='PUT')[0]==405
        assert request(dict(mensaje='x'*33000))[0]==303
        assert 'tamaño permitido' in get_token()[1]
        raw=(state/'limits.json').read_text();assert all(x not in raw for x in ['test@example.invalid','TEMP HTTP AISLADO','BODY_PRIVATE_', '127.0.0.1'])
        print('PASS HTTP: CSRF, honeypot, espera minima, cookies, 405, tamaño y ausencia de consulta publica')
        # Límite independiente: toda reserva previa exitosa o fallida consume su cuota.
        token,_body,_=get_token(other);time.sleep(3.1)
        assert request(payload(token),who=other)[0]==303
        assert 'Su mensaje fue recibido correctamente' in get_token(other)[1] and len(db('rows'))==4
        third,_=client();token,_body,_=get_token(third);time.sleep(3.1)
        assert request(payload(token),who=third)[0]==303
        assert 'límite temporal' in get_token(third)[1] and len(db('rows'))==4
        print('PASS HTTP: cuota IP incluye persistencia fallida y bloquea nuevas escrituras')
    finally:
        if server is not None:server.terminate();server.wait(timeout=10)
        if created:
            result=db('cleanup')
            assert result['removed'] and result['snapshot']==baseline['snapshot'] and result['alive']==1
            print('PASS limpieza: base temporal eliminada; estructura/conteo municipales intactos; MariaDB disponible')
print('PASS limpieza: estado, sesiones, helper y archivos temporales eliminados')
