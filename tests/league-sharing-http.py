"""League sharing integration test against a disposable test_bb_* database."""
import http.cookiejar
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

root = Path(__file__).resolve().parents[1]
tmp = Path(tempfile.mkdtemp(prefix='bb-league-sharing-'))
source_config = Path(os.environ.get('BB_TEST_CONFIG', root / 'config.php'))
server = None
database = None
port = int(os.environ.get('BB_TEST_PORT', '18095'))

def run_php(script, *args):
    return subprocess.run(['php', '-d', 'extension=pdo_mysql', '-r', script, *map(str, args)],
                          check=True, capture_output=True, text=True).stdout.strip()

def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

def request(browser, path='/index.php', data=None):
    target = f'http://127.0.0.1:{port}{path}'
    payload = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = browser.open(target, payload)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.read().decode()

def csrf(browser):
    return re.search(r'name="csrf" value="([^"]+)"', request(browser)[1])[1]

def post(browser, fields, path='/index.php'):
    return request(browser, path, dict(fields, csrf=csrf(browser)))

try:
    for name in ('src', 'public', 'locales'):
        shutil.copytree(root / name, tmp / name)
    database = run_php('''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $n='test_bb_'.bin2hex(random_bytes(6));$d->exec('CREATE DATABASE '.$n);$d->exec('USE '.$n);
        $d->exec(file_get_contents($argv[2]));$c['dsn']=preg_replace('/dbname=[^;]+/','dbname='.$n,$c['dsn']);
        $c['secure_cookie']=false;file_put_contents($argv[3].'/config.php','<?php return '.var_export($c,true).';');
        chmod($argv[3].'/config.php',0600);echo $n;''', source_config, root / 'database/schema.sql', tmp)
    server = subprocess.Popen(['php', '-d', 'extension=pdo_mysql', '-S', f'127.0.0.1:{port}', '-t', str(tmp / 'public')],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    anon = client()
    for _ in range(40):
        try:
            request(anon)
            break
        except OSError:
            time.sleep(.1)
    owner, visitor = client(), client()
    for browser, name in ((owner, 'League owner'), (visitor, 'League visitor')):
        status, page = post(browser, dict(action='register', name=name, password='Long-Test-Password',
                                         password_confirmation='Long-Test-Password'))
        assert status == 200 and name in page
    for name, public, format_name in (('Public league', '1', 'single'), ('Secret league', '0', 'double')):
        status, page = post(owner, dict(action='league', name=name, description='',
                                        settlement_mode='master', is_public=public, schedule_format=format_name))
        assert status == 200 and name in page
    rows = run_php('''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);
        echo json_encode($d->query('SELECT id,name,is_public,share_code,schedule_format FROM leagues ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));''', tmp / 'config.php')
    import json
    public_league, private_league = json.loads(rows)
    assert public_league['schedule_format'] == 'single'
    assert private_league['schedule_format'] == 'double'
    assert re.fullmatch('[A-Z0-9]{6}', public_league['share_code'])
    assert re.fullmatch('[A-Z0-9]{6}', private_league['share_code'])
    assert public_league['share_code'] != private_league['share_code']
    private_id, code = private_league['id'], private_league['share_code']
    assert 'Secret league' not in request(anon, '/index.php?view=leagues')[1]
    assert 'Ricerca Lega' in request(anon, '/index.php?view=leagues')[1]
    assert 'Public league' in request(anon, '/index.php?view=leagues')[1]
    assert request(anon, f'/index.php?league={private_id}')[0] == 404
    assert request(visitor, f'/index.php?league={private_id}')[0] == 404
    assert request(anon, '/index.php?code=BAD!')[0] == 404
    status, page = request(anon, f'/index.php?code={code.lower()}')
    assert status == 200 and 'Secret league' in page and code not in page
    status, page = request(owner, f'/index.php?league={private_id}')
    assert status == 200 and code in page and f'index.php?code={code}' in page
    status, page = post(visitor, dict(action='join', league_id=private_id, team_id=999))
    assert 'Apri prima il link condiviso della lega.' in page
    assert 'Secret league' in request(visitor, f'/index.php?code={code}')[1]
    status, page = post(visitor, dict(action='join', league_id=private_id, team_id=999))
    assert 'Puoi iscrivere solo una tua squadra.' in page
    status, page = post(visitor, dict(action='visibility', league_id=private_id, is_public='1'))
    assert 'riservata all’organizzatore' in page
    assert 'Secret league' not in request(anon, '/index.php?view=leagues')[1]
    post(owner, dict(action='visibility', league_id=private_id, is_public='1'))
    assert 'Secret league' in request(anon, '/index.php?view=leagues')[1]
    post(owner, dict(action='visibility', league_id=private_id, is_public='0'))
    assert 'Secret league' not in request(anon, '/index.php?view=leagues')[1]
    assert request(anon, f'/index.php?league={private_id}')[0] == 404
    assert request(anon, f'/index.php?code={code}')[0] == 200
    print('OK HTTP: codici univoci, ricerca e link, visibilità, accesso privato e iscrizione.')
finally:
    if server:
        server.terminate()
        server.wait()
    if database and re.fullmatch(r'test_bb_[a-f0-9]{12}', database):
        run_php('''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);$d->exec('DROP DATABASE '.$argv[2]);''',
                source_config, database)
    shutil.rmtree(tmp)
