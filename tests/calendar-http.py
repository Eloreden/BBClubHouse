"""Calendar constraints and reset integration test; uses only a disposable test_bb_* database."""
import html.parser
import http.cookiejar
import json
import os
import pathlib
import re
import shutil
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

root = pathlib.Path(__file__).resolve().parents[1]
source_config = pathlib.Path(os.environ.get('BB_TEST_CONFIG', root / 'config.php'))
tmp = pathlib.Path(tempfile.mkdtemp(prefix='bb-calendar-http-'))
server = None
php = ['php', '-d', 'extension=pdo_mysql']

class Forms(html.parser.HTMLParser):
    def __init__(self, text):
        super().__init__(); self.forms = []; self.current = None; self.feed(text)
    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form':
            self.current = {'action': attrs.get('action', ''), 'fields': {}}
            self.forms.append(self.current)
        if tag == 'input' and self.current is not None and 'name' in attrs:
            self.current['fields'][attrs['name']] = attrs.get('value', '')
    def handle_endtag(self, tag):
        if tag == 'form': self.current = None

try:
    for name in ['src', 'public', 'locales']: shutil.copytree(root / name, tmp / name)
    setup = r'''
    $c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $name='test_bb_'.bin2hex(random_bytes(6));$d->exec('CREATE DATABASE '.$name);file_put_contents($argv[3].'/database',$name);
    $d->exec('USE '.$name);$d->exec(file_get_contents($argv[2]));
    $c['dsn']=preg_replace('/dbname=[^;]+/','dbname='.$name,$c['dsn']);$c['secure_cookie']=false;
    file_put_contents($argv[3].'/config.php','<?php return '.var_export($c,true).';');chmod($argv[3].'/config.php',0600);
    require $argv[3].'/src/team-domain.php';
    $q=$d->prepare('INSERT INTO users(name,password) VALUES (?,?)');
    for($i=1;$i<=6;$i++)$q->execute(['Coach '.$i,password_hash('Calendar-Test-Password',PASSWORD_DEFAULT)]);
    $s=new_team_state();$r=roster_data()['Orc'];
    for($i=1;$i<=11;$i++)$s=team_apply($s,$r,'hire',['position'=>0,'name'=>'Orc '.$i,'number'=>$i],true,false);
    $s['phase']='ready';
    for($i=1;$i<=5;$i++){
      $d->prepare('INSERT INTO teams(user_id,name,roster) VALUES (?,?,?)')->execute([$i+1,'Team <'.$i.'>','Orc']);
      $d->prepare('INSERT INTO team_state(team_id,revision,state) VALUES (?,1,?)')->execute([$i,json_encode($s)]);
    }
    for($l=1;$l<=3;$l++){
      $d->prepare('INSERT INTO leagues(owner_id,name,description,share_code) VALUES (1,?,?,?)')->execute(['Calendar '.$l,'Isolated test',sprintf('CAL%03d',$l)]);
      for($i=1;$i<=($l===1?5:4);$i++)$d->prepare('INSERT INTO entries(league_id,team_id,user_id) VALUES (?,?,?)')->execute([$l,$i,$i+1]);
    }
    '''
    subprocess.run(php + ['-r', setup, str(source_config), str(root / 'database/schema.sql'), str(tmp)], check=True)
    port = int(os.environ.get('BB_TEST_PORT', '18092'))
    base = f'http://127.0.0.1:{port}'
    log = open(tmp / 'server.log', 'w')
    server = subprocess.Popen(php + ['-S', f'127.0.0.1:{port}', '-t', str(tmp / 'public')], stdout=log, stderr=log)
    def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def get(c, path='/index.php'): return c.open(base + path).read().decode()
    def post(c, path, data): return c.open(base + path, urllib.parse.urlencode(data).encode()).read().decode()
    def db(code):
        result = subprocess.run(php + ['-r', "$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);" + code, str(tmp / 'config.php')], check=True, capture_output=True, text=True)
        return result.stdout
    anon = client()
    for _ in range(40):
        try: get(anon); break
        except OSError: time.sleep(.1)
    def login(name):
        c = client(); csrf = re.search(r'name="csrf" value="([^"]+)"', get(c))[1]
        post(c, '/index.php', dict(action='login', name=name, password='Calendar-Test-Password', csrf=csrf)); return c
    owner = login('Coach 1'); other = login('Coach 2')
    for c in [anon, other]:
        try: get(c, '/calendar.php?league=1'); raise AssertionError('Unauthorized preview')
        except urllib.error.HTTPError as error: assert error.code == 403
    def constraint_form(league=1):
        csrf = re.search(r'name="csrf" value="([^"]+)"', get(owner, f'/calendar.php?league={league}'))[1]
        return {'csrf': csrf, 'constraints[0][round]': '3', 'constraints[0][home]': '4', 'constraints[0][away]': '1', 'constraints[1][round]': '1', 'constraints[1][home]': '1', 'constraints[1][away]': '2'}
    def preview(league, form):
        page = post(owner, f'/calendar.php?league={league}', form)
        forms = [f for f in Forms(page).forms if 'schedule_digest' in f['fields']]
        assert len(forms) == 1, page
        return page, forms[0]
    form = constraint_form(); before = db("echo json_encode($d->query('SELECT * FROM team_state ORDER BY team_id')->fetchAll());")
    assert 'Sessione scaduta' in post(owner, '/calendar.php?league=1', dict(form, csrf='invalid'))
    bad = dict(form); bad['constraints[1][round]'] = '3'
    assert 'una sola volta' in post(owner, '/calendar.php?league=1', bad)
    added = post(owner, '/calendar.php?league=1', dict(form, edit_action='add'))
    assert 'constraints[2][home]' in added and 'schedule_digest' not in added
    removed = post(owner, '/calendar.php?league=1', dict(form, remove='0'))
    assert 'constraints[1][home]' not in removed and 'value="2" selected' in removed
    page, confirm = preview(1, form)
    assert 'Team &lt;1&gt;' in page and 'Riposa:' in page and 'Abbinamento obbligato' in page
    assert 'home_score' not in page and 'away_score' not in page
    assert db('echo $d->query("SELECT COUNT(*) FROM matches")->fetchColumn();') == '0', 'Preview must not write'
    tampered = dict(confirm['fields']); tampered['constraints[0][home]'], tampered['constraints[0][away]'] = tampered['constraints[0][away]'], tampered['constraints[0][home]']
    assert 'Genera nuovamente' in post(owner, '/' + confirm['action'], tampered)
    unauthorized = dict(confirm['fields']); unauthorized['csrf'] = re.search(r'name="csrf" value="([^"]+)"', get(other))[1]
    assert 'riservata all’organizzatore' in post(other, '/' + confirm['action'], unauthorized)
    assert db('echo $d->query("SELECT COUNT(*) FROM matches")->fetchColumn();') == '0'
    _, stale = preview(2, constraint_form(2))
    db("$d->exec('INSERT INTO entries(league_id,team_id,user_id) VALUES (2,5,6)');")
    assert 'Genera nuovamente' in post(owner, '/' + stale['action'], stale['fields'])
    crafted = dict(confirm['fields']); crafted['constraints[0][home_score]'] = '4'; crafted['constraints[0][away_score]'] = '0'
    post(owner, '/' + confirm['action'], crafted)
    games = json.loads(db('echo json_encode($d->query("SELECT * FROM matches WHERE league_id=1 ORDER BY round_no,id")->fetchAll());'))
    assert len(games) == 10
    assert any((g['round_no'], g['home_id'], g['away_id']) == (3, 4, 1) for g in games)
    assert any((g['round_no'], g['home_id'], g['away_id']) == (1, 1, 2) for g in games)
    assert all(g['home_score'] is None and g['away_score'] is None for g in games), 'No scores, including forged requests'
    original_fixtures = [(g['id'], g['league_id'], g['round_no'], g['home_id'], g['away_id']) for g in games]
    team_page = get(other, '/team.php?id=1')
    assert 'class="quiet team-name-edit"' in team_page
    assert 'team-name-edit' not in get(owner, '/team.php?id=1')
    rename_csrf = re.search(r'name="csrf" value="([^"]+)"', team_page)[1]
    rename = dict(action='rename_team', csrf=rename_csrf, current_name='Team <1>', name='Renamed & Ready')
    assert 'Modifica riservata al proprietario' in post(owner, '/team.php?id=1', dict(rename, csrf=form['csrf']))
    assert 'Sessione scaduta' in post(other, '/team.php?id=1', dict(rename, csrf='bad'))
    assert 'Inserisci un nome squadra valido' in post(other, '/team.php?id=1', dict(rename, name='   '))
    assert 'Nome squadra aggiornato' in post(other, '/team.php?id=1', rename)
    assert 'Il nome della squadra è cambiato' in post(other, '/team.php?id=1', dict(rename, name='Stale update'))
    assert 'Renamed &amp; Ready' in get(owner, '/index.php?league=1')
    fixtures_after = json.loads(db('echo json_encode($d->query("SELECT * FROM matches WHERE league_id=1 ORDER BY round_no,id")->fetchAll());'))
    assert [(g['id'], g['league_id'], g['round_no'], g['home_id'], g['away_id']) for g in fixtures_after] == original_fixtures
    assert db('echo $d->query("SELECT name FROM teams WHERE id=1")->fetchColumn();') == 'Renamed & Ready'
    team_match = next(g for g in games if 1 in (g['home_id'], g['away_id']))
    assert 'Renamed &amp; Ready' in get(owner, f"/match.php?id={team_match['id']}")
    assert db("echo json_encode($d->query('SELECT * FROM team_state ORDER BY team_id')->fetchAll());") == before
    assert db('echo $d->query("SELECT COUNT(*) FROM result_log")->fetchColumn();') == '0'
    assert 'Calendario già generato' in post(owner, '/' + confirm['action'], confirm['fields'])
    reset = dict(action='reset_calendar', league_id='1', csrf=form['csrf'], confirm_reset='yes')
    assert 'Azzera calendario' in get(owner, '/index.php?league=1')
    assert 'Azzera calendario' not in get(other, '/index.php?league=1')
    assert 'Sessione scaduta' in post(owner, '/index.php?league=1', dict(reset, csrf='bad'))
    assert 'riservata all’organizzatore' in post(other, '/index.php?league=1', dict(reset, csrf=unauthorized['csrf']))
    assert 'Conferma la rimozione' in post(owner, '/index.php?league=1', dict(reset, confirm_reset=''))
    assert db('echo $d->query("SELECT COUNT(*) FROM matches WHERE league_id=1")->fetchColumn();') == '10'
    post(owner, '/index.php?league=1', reset)
    assert db('echo $d->query("SELECT COUNT(*) FROM matches WHERE league_id=1")->fetchColumn();') == '0'
    assert db('echo $d->query("SELECT status FROM leagues WHERE id=1")->fetchColumn();') == 'open'
    assert db('echo $d->query("SELECT COUNT(*) FROM entries WHERE league_id=1")->fetchColumn();') == '5'
    assert db("echo json_encode($d->query('SELECT * FROM team_state ORDER BY team_id')->fetchAll());") == before
    try: get(owner, '/match.php?id=' + str(games[0]['id'])); raise AssertionError('Old fixture remains available')
    except urllib.error.HTTPError as error: assert error.code == 404
    _, regenerated = preview(1, form)
    post(owner, '/' + regenerated['action'], regenerated['fields'])
    mid = int(db('echo $d->query("SELECT MIN(id) FROM matches WHERE league_id=1")->fetchColumn();'))
    for column in ['home_score', 'away_score']:
        db(f'$d->exec("UPDATE matches SET {column}=0 WHERE id={mid}");')
        assert 'non può essere azzerato' in post(owner, '/index.php?league=1', reset)
        db(f'$d->exec("UPDATE matches SET {column}=NULL WHERE id={mid}");')
    db(f'$d->exec("INSERT INTO result_log(match_id,actor_id,new_home,new_away) VALUES ({mid},1,0,0)");')
    assert 'non può essere azzerato' in post(owner, '/index.php?league=1', reset)
    db(f'$d->exec("DELETE FROM result_log WHERE match_id={mid}");')
    # A concurrent report transaction gets the league lock first: reset must wait, then refuse.
    racing = r"""$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $d->beginTransaction();$d->query('SELECT id FROM leagues WHERE id=1 FOR UPDATE')->fetch();
    $d->exec("INSERT INTO match_reports(match_id,phase,document,snapshot,outcome,updated_by) VALUES (".(int)$argv[3].",'pre','{}','{}','{}',1)");
    touch($argv[2]);usleep(700000);$d->commit();"""
    signal = tmp / 'report-locked'
    process = subprocess.Popen(php + ['-r', racing, str(tmp / 'config.php'), str(signal), str(mid)])
    for _ in range(100):
        if signal.exists(): break
        time.sleep(.01)
    assert signal.exists()
    assert 'non può essere azzerato' in post(owner, '/index.php?league=1', reset)
    assert process.wait() == 0
    assert db('echo $d->query("SELECT COUNT(*) FROM matches WHERE league_id=1")->fetchColumn();') == '10'
    db(f'$d->exec("DELETE FROM match_reports WHERE match_id={mid}");')
    # Opening the actual manual/posthumous workflow also disables reset before any score exists.
    config = json.loads(__import__('html').unescape(re.search(r'data-config="([^"]+)"', get(owner, f'/match.php?id={mid}'))[1]))
    data = dict(csrf=config['csrf'], revision=config['revision'], document={}, action='begin', mode='posthumous', team_revisions=config['teamRevisions'])
    request = urllib.request.Request(base + f'/match.php?id={mid}', json.dumps(data).encode(), {'Content-Type': 'application/json'})
    assert json.loads(owner.open(request).read())['phase'] == 'pre'
    assert 'non può essere azzerato' in post(owner, '/index.php?league=1', reset)
    assert 'Azzera calendario' not in get(owner, '/index.php?league=1')
    _, stale_format = preview(3, constraint_form(3))
    format_change = dict(action='schedule_format', league_id='3', schedule_format='double', csrf=form['csrf'])
    assert 'riservata all’organizzatore' in post(other, '/index.php?league=3', dict(format_change, csrf=unauthorized['csrf']))
    post(owner, '/index.php?league=3', format_change)
    assert db('echo $d->query("SELECT schedule_format FROM leagues WHERE id=3")->fetchColumn();') == 'double'
    assert 'Genera nuovamente' in post(owner, '/' + stale_format['action'], stale_format['fields'])
    played_constraints = {'csrf': form['csrf'], 'constraints[0][round]': '1', 'constraints[0][home]': '1', 'constraints[0][away]': '4',
                          'constraints[1][round]': '1', 'constraints[1][home]': '2', 'constraints[1][away]': '3',
                          'constraints[2][round]': '2', 'constraints[2][home]': '3', 'constraints[2][away]': '1'}
    invalid_played = dict(played_constraints); invalid_played['constraints[0][round]'] = '4'
    assert 'Numero della giornata non valido' in post(owner, '/calendar.php?league=3', invalid_played)
    double_page, double_confirm = preview(3, played_constraints)
    assert double_page.count('class="match"') == 12
    post(owner, '/' + double_confirm['action'], double_confirm['fields'])
    return_games = json.loads(db('echo json_encode($d->query("SELECT * FROM matches WHERE league_id=3 ORDER BY round_no,id")->fetchAll());'))
    assert len(return_games) == 12
    for expected in [(1, 1, 4), (1, 2, 3), (2, 3, 1)]:
        assert any((g['round_no'], g['home_id'], g['away_id']) == expected for g in return_games)
    assert all(g['home_score'] is None and g['away_score'] is None for g in return_games)
    assert all((first['round_no'] + 3, first['away_id'], first['home_id']) ==
               (second['round_no'], second['home_id'], second['away_id'])
               for first, second in zip(return_games[:6], return_games[6:]))
    assert 'non può essere cambiato' in post(owner, '/index.php?league=3', format_change)
    _, blocked = preview(2, constraint_form(2))
    db("$d->exec(\"UPDATE team_state SET state=JSON_SET(state,'$.phase','draft') WHERE team_id=1\");")
    assert 'confermare il roster' in post(owner, '/' + blocked['action'], blocked['fields'])
    assert db('echo $d->query("SELECT COUNT(*) FROM matches WHERE league_id=2")->fetchColumn();') == '0'
    print('OK HTTP: constraints, preview, permissions, CSRF, reset, double round robin, preserved teams and manual reports.')

finally:
    if server: server.terminate(); server.wait()
    if (tmp / 'database').exists():
        cleanup = r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);$name=trim(file_get_contents($argv[2]));if(preg_match('/^test_bb_[a-f0-9]+$/',$name))$d->exec('DROP DATABASE '.$name);'''
        subprocess.run(php + ['-r', cleanup, str(source_config), str(tmp / 'database')], check=True)
    shutil.rmtree(tmp)
