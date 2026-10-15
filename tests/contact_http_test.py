"""Prueba HTTP aislada, sin SMTP ni MariaDB. Python stdlib y PHP CLI."""
import concurrent.futures
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
PHP = shutil.which("php") or r"C:\xampp\php\php.exe"

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

with tempfile.TemporaryDirectory(prefix="contact-http-") as temporary:
    base = Path(temporary)
    state = base / "state"
    state.mkdir()
    sessions = base / "sessions"
    sessions.mkdir()
    env = os.environ.copy()
    env["CONTACT_STATE_DIR"] = str(state)
    env["CONTACT_MAIL_TRANSPORT"] = "simulated"
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen([PHP, "-d", 'session.save_path="' + sessions.as_posix() + '"' , "-S", f"127.0.0.1:{port}", "-t", str(ROOT)], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0))
    url = f"http://127.0.0.1:{port}/pages/contacto.php"
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), NoRedirect())
    def request(data=None, method=None):
        req = urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, method=method)
        try:
            with opener.open(req, timeout=10) as result:
                return result.status, result.headers, result.read().decode("utf-8")
        except urllib.error.HTTPError as error:
            return error.code, error.headers, error.read().decode("utf-8")
    try:
        for _ in range(50):
            try:
                status, headers, body = request()
                break
            except urllib.error.URLError:
                time.sleep(0.1)
        else:
            raise AssertionError("Servidor no disponible")
        assert status == 200 and "Modo de prueba" in body, (status, body[:1200])
        assert "httponly" in headers.get("Set-Cookie", "").lower()
        assert "samesite=lax" in headers.get("Set-Cookie", "").lower()
        token = re.search(r'name="csrf" value="([a-f0-9]+)"', body)[1]
        data = dict(csrf=token, sitio_web="", nombre="Prueba sintética", correo="test@example.invalid", asunto="Consulta sintética", mensaje="Este mensaje no contiene datos personales.")
        time.sleep(3.1)
        status, headers, body = request(data)
        assert status == 303 and headers["Location"] == "contacto.php#contact-form-title"
        status, headers, body = request()
        assert status == 200 and "Prueba aceptada: no se envió ningún correo real" in body
        status, headers, body = request()
        assert "Prueba aceptada:" not in body
        oldstate = (state / "limits.json").read_bytes()
        assert request(data)[0] == 303
        assert (state / "limits.json").read_bytes() == oldstate
        assert "formulario venció" in request()[2]
        assert request(method="PUT")[0] == 405
        assert request(dict(mensaje="x" * 33000))[0] == 303
        assert "tamaño permitido" in request()[2]
        assert "test@example.invalid" not in (state / "limits.json").read_text()
        print("PASS HTTP: POST/303/GET, cookies, aviso de prueba, refresh, duplicado, CSRF, 405 y tamaño")
        # Procesos diferentes con el mismo token: solo uno puede reservarlo.
        code = "require $argv[1]; echo contacto_reservar($argv[2], '192.0.2.99', 'concurrent', 'same-token', 2000000000);"
        command = [PHP, "-r", code, str(ROOT / "includes/contact_rate_limit.php"), str(state)]
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
            results = list(pool.map(lambda _: subprocess.run(command, capture_output=True, text=True, check=True).stdout, range(4)))
        assert results.count("reserved") == 1 and results.count("duplicate") == 3, results
        print("PASS concurrencia: una reserva, tres duplicados, sin envío")
    finally:
        server.terminate()
        server.wait(timeout=10)
print("PASS limpieza de archivos y sesiones temporales")
