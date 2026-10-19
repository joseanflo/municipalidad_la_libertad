"""Opt-in Apache error-policy check; no DB, accounts, PDFs or submitted forms.

Creates two exclusive, synthetic PHP files and always removes exactly those files.
All probe routes require a loopback address and a random request header. The PHP
parse-error include is inside HTTP-denied tests/. Private logs are never printed.
"""
import json
import os
from pathlib import Path
import secrets
import sys
import urllib.error
import urllib.request

if __name__ != '__main__' or '--local' not in sys.argv:
    print('OMITIDA: requiere --local para verificar Apache local.')
    raise SystemExit(0)

root = Path(__file__).resolve().parents[1]
run = secrets.token_hex(16)
token = secrets.token_hex(32)
probe = root / ('m2-probe-' + run + '.php')
broken = root / 'tests' / ('.m2-parse-' + run + '.php')
log = Path(r'C:\xampp\private\municipalidad_la_libertad\php-errors\php-error.log')
base = 'http://127.0.0.1/municipalidad_la_libertad/'
made = []


def request(relative, authorized=False):
    req = urllib.request.Request(base + relative)
    if authorized:
        req.add_header('X-M2-Token', token)
    try:
        response = urllib.request.urlopen(req, timeout=20)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        return response.status, response.read().decode('utf-8', errors='replace')


try:
    payload = '''<?php
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)
    || !hash_equals('TOKEN', $_SERVER['HTTP_X_M2_TOKEN'] ?? '')) { http_response_code(404); exit; }
header('Cache-Control: no-store');
$mode = $_GET['mode'] ?? 'ini';
if ($mode === 'warning') { trigger_error('M2_WARNING_RUN', E_USER_WARNING); echo 'M2_OK'; exit; }
if ($mode === 'fatal') { throw new RuntimeException('M2_FATAL_RUN'); }
if ($mode === 'parse') { require __DIR__.'/tests/BROKEN'; }
header('Content-Type: application/json');
$out=['sapi'=>PHP_SAPI];
foreach(['display_errors','display_startup_errors','log_errors','error_log','error_reporting','zend.exception_ignore_args'] as $k) $out[$k]=ini_get($k);
echo json_encode($out, JSON_THROW_ON_ERROR);
'''.replace("'TOKEN'", "'" + token + "'").replace('RUN', run).replace('BROKEN', broken.name)
    # Create the guarded entry point only after the non-public include exists.
    for file, content in [(broken, '<?php function m2_synthetic_parse_error( {'), (probe, payload)]:
        with file.open('x', encoding='utf-8', newline='\n') as handle:
            made.append(file)
            handle.write(content)
    assert request(probe.name)[0] == 404, 'Probe authorization'
    status, body = request(probe.name, True)
    assert status == 200, 'Probe must execute under Apache'
    ini = json.loads(body)
    assert ini['sapi'] == 'apache2handler', 'Unexpected PHP handler'
    assert ini['display_errors'] in ['', '0', 'Off'], 'display_errors'
    assert ini['display_startup_errors'] in ['', '0', 'Off'], 'display_startup_errors'
    assert ini['log_errors'] == '1', 'log_errors'
    assert ini['zend.exception_ignore_args'] == '1', 'exception arguments'
    assert int(ini['error_reporting']) == 32767, 'error_reporting'
    assert os.path.normcase(os.path.normpath(ini['error_log'])) == os.path.normcase(str(log)), 'Private log destination'
    assert request(probe.name + '?mode=warning', True) == (200, 'M2_OK'), 'Warning exposed'
    for mode in ['fatal', 'parse']:
        status, body = request(probe.name + '?mode=' + mode, True)
        assert status == 500, mode + ' status'
        assert run not in body and 'C:\\' not in body and 'Stack trace' not in body and 'Fatal error' not in body and 'Parse error' not in body, mode + ' exposed'
    private_log = log.read_text(encoding='utf-8', errors='replace')
    assert 'M2_WARNING_' + run in private_log, 'Warning not logged'
    assert 'M2_FATAL_' + run in private_log, 'Exception not logged'
    assert broken.name in private_log, 'Parse error not logged'
    print('PASS: Apache settings, authorized probe, warning, exception and parse error hidden and privately logged.')
    for relative in ['index.php','pages/servicios.php','pages/programas.php','admin/login.php','assets/css/styles.css','assets/js/main.js','assets/img/logo_municipalidad.jpeg']:
        assert request(relative)[0] == 200, 'Public regression: ' + relative
    for relative in ['.git/HEAD','database/schema.sql','tests/contact_http_test.py','tests/' + broken.name]:
        assert request(relative)[0] in [403,404], 'Internal resource exposed'
    print('PASS: seven public/assets/login routes and four internal-denial routes.')
finally:
    for file in reversed(made):
        file.unlink()  # No recursive cleanup and no globbing.
    assert all(not file.exists() for file in made), 'Probe cleanup failed'
    print('CLEANUP: both synthetic PHP files removed.')
