"""Isolated HTTP integration test. Uses only a disposable test_bb_* database."""
import pathlib,tempfile,shutil,subprocess,urllib.request,urllib.parse,urllib.error,http.cookiejar,re,time,json,html,os
root=pathlib.Path(__file__).resolve().parents[1]
config_source=pathlib.Path(os.environ.get('BB_TEST_CONFIG',root/'config.php'))
tmp=pathlib.Path(tempfile.mkdtemp(prefix='bb-match-'));server=None
try:
 for name in ['src','public','locales']:shutil.copytree(root/name,tmp/name)
 setup=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$name='test_bb_'.bin2hex(random_bytes(6));$d->exec('CREATE DATABASE '.$name);file_put_contents($argv[3].'/database',$name);$d->exec('USE '.$name);$d->exec(file_get_contents($argv[2]));$c['dsn']=preg_replace('/dbname=[^;]+/','dbname='.$name,$c['dsn']);$c['secure_cookie']=false;file_put_contents($argv[3].'/config.php','<?php return '.var_export($c,true).';');chmod($argv[3].'/config.php',0600);
 require $argv[3].'/src/team-domain.php';
 $q=$d->prepare('INSERT INTO users(name,password) VALUES (?,?)');foreach(['Organizzatore test','Coach casa','Coach ospite','Spettatore'] as $n)$q->execute([$n,password_hash('Long-Test-Password',PASSWORD_DEFAULT)]);
 $d->exec("INSERT INTO teams(user_id,name,roster) VALUES (2,'Orchi di casa','Orc'),(3,'Orchi ospiti','Orc'),(2,'Orchi Star','Orc'),(3,'Orchi senza Star','Orc'),(2,'Orchi modalità','Orc'),(3,'Orchi modalità ospiti','Orc'),(2,'Orchi incentivi','Orc'),(3,'Orchi incentivo ospiti','Orc'),(2,'Orchi master','Orc'),(3,'Orchi master ospiti','Orc')");
 $d->exec("INSERT INTO leagues(owner_id,name,description,status,settlement_mode,share_code) VALUES (1,'Lega test referto','Test isolato','active','master','MAT001'),(1,'Lega auto','Test isolato','active','auto','MAT002'),(1,'Lega manuale','Test isolato','active','master','MAT003'),(1,'Lega Star','Test isolato','active','auto','MAT004'),(1,'Lega modalità','Test isolato','active','auto','MAT005'),(1,'Lega postuma','Test isolato','active','master','MAT006'),(1,'Lega incentivi','Test isolato','active','auto','MAT007'),(1,'Lega senza conferme','Test isolato','active','auto','MAT008')");
 $d->exec('INSERT INTO entries(league_id,team_id,user_id) VALUES (1,1,2),(1,2,3),(4,3,2),(4,4,3),(5,5,2),(5,6,3),(6,5,2),(6,6,3),(7,7,2),(7,8,3),(8,9,2),(8,10,3)');
 $d->exec('INSERT INTO matches(league_id,round_no,home_id,away_id) VALUES (1,1,1,2),(1,2,2,1),(2,1,1,2),(3,1,1,2),(4,1,3,4),(5,1,5,6),(6,1,5,6),(7,1,7,8),(8,1,9,10)');
 $r=roster_data()['Orc'];$s=new_team_state();for($i=1;$i<=11;$i++)$s=team_apply($s,$r,'hire',['position'=>0,'name'=>'Orc '.$i,'number'=>$i],true,false);$s['phase']='ready';$s['players'][11]['status']='mng';
 $q=$d->prepare('INSERT INTO team_state(team_id,revision,state) VALUES (?,1,?)');foreach([1,2,4,5,6,8] as $id)$q->execute([$id,json_encode($s)]);
 $lowCash=$s;$lowCash['treasury']=0;foreach([9,10] as $id)$q->execute([$id,json_encode($lowCash)]);
 $star=star_data()['akhorne_the_squirrel'];$withStar=$s;$withStar['treasury']=0;$withStar['stars']['akhorne_the_squirrel']=['name'=>$star['name'],'cost'=>$star['cost'],'slots'=>$star['slots']];foreach([3,7] as $id)$q->execute([$id,json_encode($withStar)]);
 '''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',setup,str(config_source),str(root/'database/schema.sql'),str(tmp)],check=True)
 port=int(os.environ.get('BB_TEST_PORT','18090'));base=f'http://127.0.0.1:{port}'
 server=subprocess.Popen(['php','-d','extension=pdo_mysql','-d','opcache.enable_cli=0','-S',f'127.0.0.1:{port}','-t',str(tmp/'public')],stdout=subprocess.DEVNULL,stderr=open(tmp/'server.log','w'))
 def client():return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def get(c,path='/index.php'):return c.open(base+path).read().decode()
 anon=client()
 for _ in range(40):
  try:get(anon);break
  except OSError:time.sleep(.1)
 def login(name):
  c=client();page=get(c);csrf=re.search(r'name="csrf" value="([^"]+)"',page)[1]
  c.open(base+'/index.php',urllib.parse.urlencode(dict(action='login',name=name,password='Long-Test-Password',csrf=csrf)).encode()).read();return c
 owner=login('Organizzatore test');home=login('Coach casa');away=login('Coach ospite');spectator=login('Spettatore')
 def config(c,mid=1):return json.loads(html.unescape(re.search(r'data-config="([^"]+)"',get(c,f'/match.php?id={mid}'))[1]))
 def post(c,data,mid=1):
  req=urllib.request.Request(base+f'/match.php?id={mid}',json.dumps(data).encode(),{'Content-Type':'application/json'})
  try:r=c.open(req);return r.status,json.loads(r.read())
  except urllib.error.HTTPError as e:return e.code,json.loads(e.read())
 def send(c,action,doc=None,extra=None,mid=1):
  cf=config(c,mid);data=dict(csrf=cf['csrf'],revision=cf['revision'],document=doc if doc is not None else cf['document'],action=action,team_revisions=cf['teamRevisions']);data.update(extra or {});return post(c,data,mid)
 def lock_both(mid=1,first=None,second=None):
  first=first or home;second=second or away
  assert send(first,'lock_roster',extra={'side':'h'},mid=mid)[0]==200
  assert send(second,'lock_roster',extra={'side':'a'},mid=mid)[0]==200
 def expense_fields():
  return {side+'_'+key:value for side in ['h','a'] for key,value in [('expenses_d6','6'),('expenses_d3','1'),('safe_d6_1','1'),('safe_d6_2','1')]}
 def side_expenses(side):return {key:value for key,value in expense_fields().items() if key.startswith(side+'_')}
 try:get(spectator,'/match.php?id=1');assert False,'Spectator must receive 403'
 except urllib.error.HTTPError as ex:assert ex.code==403
 assert post(anon,dict(action='save'))[0]==422
 cf=config(home);assert post(home,dict(action='save',csrf='bad',revision=0,document={}))[0]==422
 assert send(home,'save',doc={})[1]['phase']=='scheduled','An empty save at step one must not block opening the report'
 assert send(home,'begin')[1]['phase']=='pre'
 assert send(home,'save',{'h_fans_d3':'2'})[0]==200,'Incomplete drafts allowed'
 assert send(home,'start')[0]==422,'Incomplete pre rejected'
 code,res=send(home,'roll',extra={'step':'fans'});assert code==200,(code,res)
 assert send(home,'roll',extra={'step':'fans'})[0]==422,'Automated roll cannot be repeated'
 assert send(home,'roll',extra={'step':'weather'})[0]==200
 assert send(home,'roll',extra={'step':'kick'})[0]==200
 cf=config(home);d=cf['document']
 assert 1<=int(d['h_fans_d3'])<=3 and d['h_kick_d6']!=d['a_kick_d6']
 d.update(kicking='h',h_spend='0',a_spend='0',h_inducement_total='0',a_inducement_total='0',h_journey='0',a_journey='0')
 stale=dict(csrf=cf['csrf'],revision=cf['revision'],action='start',document=d,team_revisions=cf['teamRevisions'])
 code,res=post(home,stale);assert code==200 and res['phase']=='live',(code,res)
 assert post(home,stale)[0]==409,'No duplicate start'
 assert send(away,'begin',mid=2)[0]==422,'No overlapping match'
 team=get(home,'/team.php?id=1');csrf=re.search(r'name="csrf" value="([^"]+)"',get(home))[1]
 page=home.open(base+'/team.php?id=1',urllib.parse.urlencode(dict(csrf=csrf,revision=2,action='rename',player_id=1,name='Wrong',number=1,note='Test')).encode()).read().decode()
 assert 'Squadra impegnata' in page,'Roster locked during match'
 old=config(home);assert send(away,'save',dict(d,live_notes='Prima nota'))[0]==200
 assert post(home,dict(csrf=old['csrf'],revision=old['revision'],action='save',document=dict(d,live_notes='Conflict')))[0]==409
 cf=config(home);d=cf['document']
 for side in ['h','a']:
  d.update({side+'_score':'1' if side=='h' else '0',side+'_stall':'0'})
  for pid in [*range(1,11),12]:
   for stat in ['td','cas','completions','throws','landings','interceptions']:d[f'{side}_p{pid}_{stat}']='0'
 d['h_p1_td']='1';d['h_p1_cas']='1'
 code,res=send(home,'finish_live',d);assert code==200 and res['phase']=='post',(code,res)
 d=config(home)['document']
 for side in ['h','a']:
  for pid in [*range(1,11),12]:d[f'{side}_p{pid}_injury_count']='0'
  for die in range(1,7):d[f'{side}_mvp_{die}']=str(die)
 d['h_p12_injury_count']='1';d['h_p12_injury_d16']='9'
 assert send(home,'save',d)[0]==200
 page=get(home,'/match.php?id=1')
 assert '1–8 · Ferito gravemente' in page and '4 · Braccio rotto — +1 PA' in page,'Translated casualty bands and characteristic effect'
 assert 'data-casualty-outcome' in page and 'data-casualty-detail' in page and 'name="h_p12_healed"' not in page,'Cascading casualty controls without medical field'
 selected=re.search(r'<select name="h_p12_injury_d16"[^>]*>(.*?)</select>',page,re.S)
 assert selected and selected[1].count('9–10 · Ferita seria')==1 and 'value="9" selected' in selected[1] and 'value="seriously_hurt"' not in selected[1],'Legacy D16 retains its value without a duplicate option'
 assert 'data-casualty-legacy-band="seriously_hurt"' in page,'Legacy band is available to the cascading control'
 player_summary=re.search(r'<details class="match-player" data-casualty-player="h_p12"><summary>(.*?)</summary>',page,re.S)
 assert player_summary and '(9–10 · Ferita seria)' in player_summary[1],'Saved casualty outcome appears beside the player name'
 assert send(home,'roll',extra={'step':'casualties'})[0]==200
 casualty=config(home)['document']['h_p12_injury_d16']
 assert casualty in {'badly_hurt','seriously_hurt','serious_injury','lasting_injury','dead'},'Automatic casualty stores a final band'
 assert send(home,'roll',extra={'step':'casualties'})[0]==422
 assert send(home,'roll',extra={'step':'mvp'})[0]==200
 assert send(home,'roll',extra={'step':'fans_post'})[0]==200
 advdoc=dict(config(home)['document'],h_p1_advance_1_type='random',h_p1_advance_1_category='G')
 assert send(home,'save',advdoc)[0]==200
 assert send(home,'roll',extra={'step':'advance_h_1_1'})[0]==200
 cf=config(home);assert 'advance_h_1_1' in cf['rollLog']
 advdoc=cf['document'];a=int(advdoc['h_p1_advance_1_d6_1_1']);b=int(advdoc['h_p1_advance_1_d6_1_2']);advdoc['h_p1_advance_1_skill']=cf['skillRollTable']['G'][(0 if a<=3 else 6)+b-1]
 assert send(home,'save',advdoc)[0]==200
 assert send(home,'save',dict(config(home)['document'],h_p1_advance_1_d6_1_1=str(7-a)))[0]==422,'Automated advancement dice cannot change'
 assert send(home,'roll',extra={'step':'expenses'})[0]==422,'Costly Mistakes must wait for roster choices'
 assert send(away,'save',dict(config(away)['document'],h_hire_1_position='0'))[0]==422,'Away coach cannot buy for home'
 assert send(home,'lock_roster',extra={'side':'a'})[0]==422,'Coach cannot lock the other roster'
 lock_both()
 assert send(home,'roll',extra={'step':'expenses'})[0]==200
 assert send(owner,'confirm')[0]==422,'Only coaches confirm'
 code,res=send(home,'confirm');assert code==200 and res['phase']=='post',(code,res)
 assert send(home,'reset')[0]==422,'A coach cannot erase a report after the first confirmation'
 changed=dict(config(away)['document'],post_notes='Correzione dopo la prima conferma')
 assert send(away,'save',changed)[0]==200
 assert get(home,'/match.php?id=1').count('In attesa di conferma')==1,'Shared notes must not revoke a coach confirmation'
 assert send(home,'confirm')[0]==422,'A coach cannot confirm twice'
 code,res=send(away,'confirm');assert code==200 and res['phase']=='review',(code,res)
 assert 'In attesa del master' in get(owner,'/index.php?league=1')
 review_page=get(owner,'/match.php?id=1')
 assert 'Il risultato e gli SPP saranno applicati alle squadre quando il master convalida il referto.' in review_page
 assert 'data-go="final">Continua al riepilogo' in review_page,'Master can continue from confirmations to summary'
 assert review_page.count('data-action="automate_assignment"')==1,'Master settlement control appears only once'
 assert 'data-action="automate_assignment"' not in review_page.split('data-step="review"',1)[1].split('data-step="final"',1)[0],'No settlement control in the confirmation section'
 assert re.search(r'data-step="final".*?data-action="automate_assignment">Convalida referto e aggiorna squadre',review_page,re.S),'Master can settle directly from the report summary'
 assert 'data-action="automate_assignment"' not in get(home,'/match.php?id=1'),'Coaches cannot see the master settlement control'
 assert send(home,'automate_assignment')[0]==422
 assert send(owner,'reopen')[1]['phase']=='post'
 assert 'Conferma scelte di rosa' in get(owner,'/match.php?id=1'),'Reopened report must unlock post-match choices'
 lock_both()
 assert send(home,'confirm')[1]['phase']=='post'
 assert send(away,'confirm')[1]['phase']=='review'
 code,res=send(owner,'automate_assignment');assert code==200 and res['phase']=='closed',(code,res)
 assert send(owner,'automate_assignment')[0]==422
 assert 'match-events' in get(anon,'/index.php?league=1')
 assert 'Referto definitivo' in get(home,'/match.php?id=1')
 check=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);$s=json_decode($d->query('SELECT state FROM team_state WHERE team_id=1')->fetchColumn(),true);if($s['players'][11]['status']!=='active'||count($s['players'][1]['advances'])!==1)throw new Exception('State application error');if($d->query('SELECT COUNT(*) FROM result_log')->fetchColumn()!=1)throw new Exception('Duplicate result');echo 'OK stato persistito e risultato singolo'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',check,str(tmp/'config.php')],check=True)
 code,res=send(home,'begin',mid=3);assert code==200 and res['phase']=='pre',(code,res)
 pre={'h_fans_d3':'2','a_fans_d3':'2','h_weather_d6':'2','a_weather_d6':'3','h_kick_d6':'1','a_kick_d6':'2','kicking':'a','h_spend':'0','a_spend':'0','h_inducement_total':'0','a_inducement_total':'0','h_journey':'0','a_journey':'0'}
 code,res=send(home,'start',pre,mid=3);assert code==200 and res['phase']=='live',(code,res)
 live=config(home,3)['document']
 for side in ['h','a']:
  live[side+'_score']='0';live[side+'_stall']='0'
  for pid in range(1,12):
   for stat in ['td','cas','completions','throws','landings','interceptions']:live[f'{side}_p{pid}_{stat}']='0'
 code,res=send(home,'finish_live',live,mid=3);assert code==200 and res['phase']=='post',(code,res)
 postdoc=config(home,3)['document']
 for side in ['h','a']:
  postdoc[side+'_fans_post_d6']='6'
  for pid in range(1,12):postdoc[f'{side}_p{pid}_injury_count']='0'
  if side=='h':
   postdoc[side+'_mvp_d6']='1'
   for face in range(1,7):postdoc[f'{side}_mvp_{face}']=str(face)
 assert send(home,'save',postdoc,mid=3)[0]==200
 assert send(home,'lock_roster',extra={'side':'h'},mid=3)[0]==200
 assert 'name="h_expenses_d6"' in get(home,'/match.php?id=3'),'Own Costly Mistakes become available before the opponent locks their roster'
 home_expenses=side_expenses('h')
 code,res=send(home,'confirm',dict(config(home,3)['document'],**home_expenses),mid=3);assert code==200 and res['phase']=='post',(code,res)
 assert config(home,3)['document']['h_expenses_d6']=='6','First coach can confirm their report independently'
 away_report=dict(config(away,3)['document'],a_mvp_d6='1')
 for face in range(1,7):away_report[f'a_mvp_{face}']=str(face)
 assert send(away,'save',away_report,mid=3)[0]==200
 assert get(home,'/match.php?id=3').count('In attesa di conferma')==1,'Opponent completion must preserve the first confirmation'
 assert send(away,'lock_roster',extra={'side':'a'},mid=3)[0]==200
 away_expenses=side_expenses('a')
 code,res=send(away,'confirm',dict(config(away,3)['document'],**away_expenses),mid=3);assert code==200 and res['phase']=='closed',(code,res)
 check_auto=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);if((int)$d->query('SELECT COUNT(*) FROM result_log')->fetchColumn()!==2)throw new Exception('Auto result not logged');if((int)$d->query('SELECT home_score FROM matches WHERE id=3')->fetchColumn()!==0)throw new Exception('Auto result not published');echo 'OK assegnazione automatica dopo due conferme'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',check_auto,str(tmp/'config.php')],check=True)
 code,res=send(home,'begin',mid=4);assert code==200 and res['phase']=='pre',(code,res)
 code,res=send(home,'start',pre,mid=4);assert code==200 and res['phase']=='live',(code,res)
 live=config(home,4)['document']
 for side in ['h','a']:
  live[side+'_score']='0';live[side+'_stall']='0'
  for pid in range(1,12):
   for stat in ['td','cas','completions','throws','landings','interceptions']:live[f'{side}_p{pid}_{stat}']='0'
 code,res=send(home,'finish_live',live,mid=4);assert code==200 and res['phase']=='post',(code,res)
 postdoc=config(home,4)['document']
 for side in ['h','a']:
  postdoc.update({side+'_mvp_d6':'1',side+'_fans_post_d6':'6'})
  for pid in range(1,12):postdoc[f'{side}_p{pid}_injury_count']='0'
  for face in range(1,7):postdoc[f'{side}_mvp_{face}']=str(face)
 assert send(home,'save',postdoc,mid=4)[0]==200
 lock_both(4)
 assert send(home,'confirm',dict(config(home,4)['document'],**side_expenses('h')),mid=4)[1]['phase']=='post'
 assert send(away,'confirm',dict(config(away,4)['document'],**side_expenses('a')),mid=4)[1]['phase']=='review'
 before_revision=config(owner,4)['teamRevisions']
 code,res=send(owner,'manual_close',mid=4);assert code==422,(code,res)
 assert config(owner,4)['phase']=='review','Unsafe manual close must leave the report pending'
 assert 'Rosa bloccata fino alla conclusione della partita.' in get(home,'/team.php?id=1')
 code,res=send(owner,'automate_assignment',mid=4);assert code==200 and res['phase']=='closed',(code,res)
 assert all(after>before for before,after in zip(before_revision.values(),config(owner,4)['teamRevisions'].values())),'Master settlement must persist both teams'
 assert 'Star Player sotto contratto' in get(home,'/team.php?id=3')
 reserved=r'''require $argv[1].'/bootstrap.php';require $argv[1].'/match-store.php';$s=match_reserved_stars(4,[4]);if(($s['akhorne_the_squirrel']??'')!=='Orchi Star')throw new Exception('Star ownership unavailable');echo 'OK Star Player riservato alla squadra della lega'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',reserved,str(tmp/'src')],check=True)
 code,res=send(home,'begin',mid=5);assert code==200 and res['phase']=='pre',(code,res)
 code,res=send(home,'start',pre,mid=5);assert code==200 and res['phase']=='live',(code,res)
 live=config(home,5)['document']
 for side in ['h','a']:
  live[side+'_score']='1' if side=='h' else '0';live[side+'_stall']='0'
  for pid in [*range(1,11),12]:
   for stat in ['td','cas','completions','throws','landings','interceptions']:live[f'{side}_p{pid}_{stat}']='0'
 live['h_star_akhorne_the_squirrel_td']='1';live['h_star_akhorne_the_squirrel_cas']='0'
 code,res=send(home,'finish_live',live,mid=5);assert code==200 and res['phase']=='post',(code,res)
 assert 'data-step="stars"' in get(home,'/match.php?id=5')
 postdoc=config(home,5)['document']
 for side in ['h','a']:
  postdoc.update({side+'_mvp_d6':'1',side+'_fans_post_d6':'6'})
  for pid in [*range(1,11),12]:postdoc[f'{side}_p{pid}_injury_count']='0'
  for face in range(1,7):postdoc[f'{side}_mvp_{face}']=str(face)
 assert send(home,'save',postdoc,mid=5)[0]==200
 lock_both(5)
 postdoc=dict(config(home,5)['document'],**side_expenses('h'));postdoc['h_star_akhorne_the_squirrel_decision']='keep'
 code,res=send(home,'confirm',postdoc,mid=5);assert code==200 and res['phase']=='post',(code,res)
 code,res=send(away,'confirm',dict(config(away,5)['document'],**side_expenses('a')),mid=5);assert code==200 and res['phase']=='closed',(code,res)
 assert 'Fondi insufficienti: ha lasciato la rosa' in get(home,'/match.php?id=5')
 assert 'Akhorne the Squirrel' in get(anon,'/index.php?league=4'),'Star Player event must appear in calendar'
 verify_star=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);$s=json_decode($d->query('SELECT state FROM team_state WHERE team_id=3')->fetchColumn(),true);if(!empty($s['stars']) || $s['treasury']!==50000)throw new Exception('Star Player not released on insufficient funds');echo 'OK contratto Star Player e rilascio automatico'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',verify_star,str(tmp/'config.php')],check=True)
 def complete_mode(c,mid):
  doc=dict(config(c,mid)['document'],**pre)
  assert send(c,'start',doc,mid=mid)[1]['phase']=='live'
  page=get(c,f'/match.php?id={mid}')
  assert 'Termina la fase di gioco per sbloccare gli acquisti post-partita.' in page,'Roster lock explains the live-phase transition'
  if mid==6:
   management=re.search(r'<section class="panel wizard-step" data-step="management" data-phase="post">(.*?)</section>',page,re.S)
   assert management and re.search(r'</h2><fieldset>.*?data-action="finish_live"',management[1],re.S),'Finish-game button must not be inside a disabled fieldset'
   assert re.search(r'class="match-roster-side".*?<fieldset disabled>',management[1],re.S),'Roster purchases stay locked until post-match'
  active={side:[int(pid) for pid in re.findall(r'name="'+side+r'_p([0-9]+)_td"',page)] for side in ['h','a']}
  doc=config(c,mid)['document']
  for side in ['h','a']:
   doc.update({side+'_score':'0',side+'_stall':'0'})
   for pid in active[side]:
    for stat in ['td','cas','completions','throws','landings','interceptions']:doc[f'{side}_p{pid}_{stat}']='0'
  if mid==9:doc['h_p1_completions']='7'
  code,res=send(c,'finish_live',doc,mid=mid);assert code==200 and res['phase']=='post',(code,res)
  doc=config(c,mid)['document']
  for side in ['h','a']:
   doc.update({side+'_mvp_d6':'1',side+'_fans_post_d6':'6'})
   for pid in active[side]:doc[f'{side}_p{pid}_injury_count']='0'
   for face in range(1,7):doc[f'{side}_mvp_{face}']=str(face)
  assert send(c,'save',doc,mid=mid)[0]==200
 assert send(home,'begin',extra={'mode':'free'},mid=6)[1]['phase']=='pre'
 assert config(home,6)['mode']=='free'
 free_page=get(home,'/match.php?id=6')
 assert re.search(r'data-step="review" data-phase="post".*?<fieldset(?! disabled).*?name="post_notes"',free_page,re.S),'Free report notes should be editable before the post phase'
 assert 'Rosa bloccata fino alla conclusione della partita.' in get(home,'/team.php?id=5')
 assert send(home,'save',{'live_notes':'Nota compilata prima della pre-partita','post_notes':'Promemoria post-partita'},mid=6)[0]==200
 complete_mode(home,6)
 post_page=get(home,'/match.php?id=6')
 assert 'data-step="advancements"' in post_page and 'data-step="management"' in post_page and 'data-journey-price="h_12"' in post_page,'Post-match controls missing'
 assert 'id="h-roster-money"' in post_page and 'id="a-roster-money"' in post_page,'Both teams show their post-match cash account'
 assert re.search(r'<select name="h_staff_apothecary"[^>]*>.*?<option value="1"',post_page,re.S),'Apothecary has an explicit purchase choice'
 assert 'class="match-team-grid match-casualty-teams"' in post_page and 'class="match-team-grid match-advancement-teams"' in post_page,'Both post-match steps use the shared team layout'
 assert 'SPP prima della partita' not in post_page,'Advancement labels must show current SPP only'
 assert re.search(r'data-advance-player="h_p1"[^>]*>\s*<summary>.*?<span data-current-spp>4</span> SPP',post_page,re.S),'Current SPP includes this match’s MVP award'
 assert send(home,'save',dict(config(home,6)['document'],h_fans_d3='1'),mid=6)[0]==422,'Free mode cannot rewrite completed pre-match'
 roster=dict(config(home,6)['document'],h_mvp_1='12',h_p12_advance_1_type='random',h_p12_advance_1_category='G',h_p12_advance_1_d6_1_1='1',h_p12_advance_1_d6_1_2='1',h_p12_advance_1_d6_2_1='1',h_p12_advance_1_d6_2_2='2',h_p12_advance_1_skill='Dauntless',h_hire_1_position='0',h_hire_1_name='Nuovo Orc',h_hire_1_number='13',h_staff_assistants='1',h_journey_keep_12='keep')
 assert send(home,'save',roster,mid=6)[0]==200
 lock_both(6)
 assert send(home,'save',dict(config(home,6)['document'],h_hire_1_number='14'),mid=6)[0]==422,'Confirmed roster cannot change'
 assert '#conferme' in get(home,'/team.php?id=5')
 assert send(home,'confirm',dict(config(home,6)['document'],**side_expenses('h')),mid=6)[1]['phase']=='post'
 assert send(away,'confirm',dict(config(away,6)['document'],**side_expenses('a')),mid=6)[1]['phase']=='closed'
 roster_check=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password']);$s=json_decode($d->query('SELECT state FROM team_state WHERE team_id=5')->fetchColumn(),true);if(($s['players'][13]['name']??'')!=='Nuovo Orc'||isset($s['players'][12]['journeyman'])||$s['assistants']!==1||$s['treasury']!==360000||$s['players'][12]['spp']!==1||($s['players'][12]['advances'][0]['skill']??'')!=='Dauntless')throw new Exception('Post-match roster choices: '.json_encode([$s['players'][13]['name']??null,$s['players'][12]['journeyman']??null,$s['assistants'],$s['treasury'],$s['players'][12]['spp']??null]));echo 'OK acquisto, avanzamento Journeyman, staff ed economia post-partita'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',roster_check,str(tmp/'config.php')],check=True)
 assert 'Rosa bloccata fino alla conclusione della partita.' not in get(home,'/team.php?id=5')
 assert send(home,'begin',extra={'mode':'posthumous'},mid=7)[0]==422
 assert send(owner,'begin',extra={'mode':'posthumous'},mid=7)[1]['phase']=='pre'
 assert config(owner,7)['mode']=='posthumous'
 assert send(home,'save',{'live_notes':'Tentativo allenatore'},mid=7)[0]==422
 assert send(home,'reset',mid=7)[0]==422,'Only the master can reset a posthumous report'
 complete_mode(owner,7)
 assert send(home,'confirm',mid=7)[0]==422
 lock_both(7,owner,owner)
 assert send(owner,'save',dict(config(owner,7)['document'],**expense_fields()),mid=7)[0]==200
 posthumous_page=get(owner,'/match.php?id=7')
 assert 'data-go="final">Continua al riepilogo' in posthumous_page
 assert posthumous_page.count('data-action="master_confirm"')==1 and re.search(r'data-step="final".*?data-action="master_confirm"',posthumous_page,re.S),'Posthumous validation appears only in the summary'
 assert send(owner,'master_confirm',mid=7)[1]['phase']=='closed'
 assert send(owner,'master_confirm',mid=7)[0]==422,'Master cannot settle twice'
 assert send(home,'begin',mid=8)[1]['phase']=='pre'
 page=get(home,'/match.php?id=8')
 assert 'name="a_ind_bribes"' in page and 'name="a_merc_1_position"' in page,'Structured inducement controls visible'
 inducement=dict(pre,a_merc_1_position='0',a_spend='50000')
 assert send(home,'start',dict(inducement,a_ind_bribes='4'),mid=8)[0]==422,'Roster inducement limit enforced'
 assert send(home,'start',dict(inducement,a_merc_1_skill='Teleport'),mid=8)[0]==422,'Invalid Mercenary skill rejected'
 code,res=send(home,'start',inducement,mid=8);assert code==200 and res['phase']=='live',(code,res)
 page=get(home,'/match.php?id=8')
 assert 'name="a_p13_td"' in page,'Mercenary participates in live report'
 assert page.count('class="match-team-column match-report-team"')==2 and 'class="match-team-grid match-report-teams"' in page,'Both sides appear in the shared report grid'
 assert '<option value="0" selected>' in page.split('name="a_merc_1_position"',1)[1].split('</select>',1)[0],'Mercenary selection survives reload'
 assert send(owner,'begin',mid=9)[1]['phase']=='pre'
 complete_mode(owner,9)
 assert send(owner,'master_confirm',mid=9)[0]==422,'Master must complete roster choices first'
 lasting=dict(config(owner,9)['document'],h_p2_injury_count='1',h_p2_injury_d16='lasting_injury',h_p2_injury_d6='4')
 assert send(owner,'save',lasting,mid=9)[0]==200,'Lasting Injury and characteristic D6 must save together'
 reloaded=get(owner,'/match.php?id=9')
 selected_d6=re.search(r'<select name="h_p2_injury_d6"[^>]*>(.*?)</select>',reloaded,re.S)
 assert config(owner,9)['document']['h_p2_injury_d6']=='4' and selected_d6 and 'value="4" selected' in selected_d6[1],'Characteristic D6 survives a fresh page load'
 advancement=dict(config(owner,9)['document'],h_p1_advance_1_type='selected',h_p1_advance_1_skill='Dauntless',h_p1_advance_2_type='random',h_p1_advance_2_category='G')
 assert send(owner,'save',advancement,mid=9)[0]==200
 assert send(owner,'roll',extra={'step':'advance_h_1_2'},mid=9)[0]==200
 cf=config(owner,9);doc=cf['document'];table=cf['skillRollTable']['G']
 first=table[(0 if int(doc['h_p1_advance_2_d6_1_1'])<=3 else 6)+int(doc['h_p1_advance_2_d6_1_2'])-1]
 second=table[(0 if int(doc['h_p1_advance_2_d6_2_1'])<=3 else 6)+int(doc['h_p1_advance_2_d6_2_2'])-1]
 doc['h_p1_advance_1_skill']=first;doc['h_p1_advance_2_skill']=second
 code,res=send(owner,'save',doc,mid=9)
 assert code==422 and res.get('step')=='advancements','An earlier skill change cannot invalidate a later automated roll'
 inject_legacy=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$r=$d->query('SELECT document FROM match_reports WHERE match_id=9')->fetchColumn();$doc=json_decode($r,true);$doc['h_p1_advance_1_skill']=$argv[2];$doc['h_p1_advance_2_skill']=$argv[3];$q=$d->prepare('UPDATE match_reports SET document=?,revision=revision+1 WHERE match_id=9');$q->execute([json_encode($doc),]);'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',inject_legacy,str(tmp/'config.php'),first,second],check=True)
 code,res=send(owner,'lock_roster',extra={'side':'h'},mid=9)
 assert code==422 and res.get('step')=='advancements' and 'avanzamento 2' in res['error'],(code,res)
 broken_page=get(owner,'/match.php?id=9')
 assert 'data-action="repair_advance_roll" data-side="h"' in broken_page,'Affected player has a repair control'
 code,res=send(owner,'repair_advance_roll',extra={'side':'h'},mid=9);assert code==200,(code,res)
 repaired=config(owner,9);assert len(repaired['rollLog']['advance_h_1_2']['repairs'])==1,'Original automated dice are retained in audit history'
 doc=repaired['document'];choices=[]
 for attempt in [1,2]:
  a=int(doc[f'h_p1_advance_2_d6_{attempt}_1']);b=int(doc[f'h_p1_advance_2_d6_{attempt}_2']);choices.append(table[(0 if a<=3 else 6)+b-1])
 doc['h_p1_advance_2_skill']=next(skill for skill in choices if skill!=first)
 assert send(owner,'save',doc,mid=9)[0]==200
 lock_both(9,owner,owner)
 override_page=get(owner,'/match.php?id=9')
 assert 'data-go="final">Continua al riepilogo' in override_page
 assert override_page.count('data-action="master_confirm"')==1 and re.search(r'data-step="final".*?data-action="master_confirm"',override_page,re.S),'Master override appears only in the summary before coaches confirm'
 assert 'name="h_expenses_d6"' not in get(owner,'/match.php?id=9') and 'Nessun tiro necessario' in get(owner,'/match.php?id=9'),'Costly Mistakes inputs are hidden below the treasury threshold'
 assert send(home,'master_confirm',mid=9)[0]==422,'Only league master can override confirmations'
 before_master=config(owner,9)['teamRevisions']
 code,res=send(owner,'master_confirm',mid=9)
 assert code==200 and res['phase']=='closed',(code,res)
 assert 'Il master ha convalidato il referto senza attendere le conferme degli allenatori.' in get(owner,'/match.php?id=9')
 assert send(owner,'master_confirm',mid=9)[0]==422,'Master cannot settle twice'
 assert all(after>before for before,after in zip(before_master.values(),config(owner,9)['teamRevisions'].values()))
 verify_override=r'''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$r=$d->query('SELECT phase,home_confirmed_at,away_confirmed_at,outcome FROM match_reports WHERE match_id=9')->fetch();$o=json_decode($r['outcome'],true);if($r['phase']!=='closed'||$r['home_confirmed_at']!==null||$r['away_confirmed_at']!==null||($o['confirmation']??'')!=='master')throw new Exception('Master override state incorrect');if((int)$d->query('SELECT COUNT(*) FROM result_log WHERE match_id=9')->fetchColumn()!==1)throw new Exception('Duplicate master settlement');$state=json_decode($d->query('SELECT state FROM team_state WHERE team_id=9')->fetchColumn(),true);if(($state['players'][2]['changes']['pa']??null)!==1||($state['players'][2]['status']??null)!=='mng')throw new Exception('Lasting Injury characteristic was not applied');echo 'OK convalida master senza conferme e infortunio permanente'.PHP_EOL;'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',verify_override,str(tmp/'config.php')],check=True)
 assert send(owner,'reset',mid=9)[0]==422,'A settled report cannot be reset'
 page=get(home,'/match.php?id=8')
 assert page.count('data-action="reset"')==2 and page.count('data-save-now')==2,'Coach reset and save must be available in toolbar and footer before confirmation'
 spent=config(owner,8)['preview']['a']['treasury']
 assert send(home,'reset',doc={'invalid key':'reset bypasses broken draft'},mid=8)[1]['phase']=='scheduled'
 reset=config(owner,8)
 assert not reset['document'] and not reset['rollLog'] and reset['phase']=='scheduled' and reset['preview']['a']['treasury']==spent+50000,'Reset must clear the report and refund spending once'
 assert send(home,'reset',mid=8)[0]==422,'A blank report cannot be reset twice'
 assert send(owner,'begin',mid=8)[1]['phase']=='pre','Reset match can be opened again'
 assert send(owner,'reset',mid=8)[1]['phase']=='scheduled','Pre-match draft can be reset'
 start_page=get(owner,'/match.php?id=8')
 assert start_page.count('data-action="reset"')==2 and 'id="save-now" data-save-now disabled' in start_page,'Reset must be visible beside the disabled draft save at step one'
 assert 'id="reset-report"' in get(home,'/match.php?id=8'),'Coach can clear local state at step one'
 print('OK HTTP: permessi, CSRF, bozze, conflitti, fasi, blocco rosa/partite, modalità libera e postuma, dadi automatici immutabili, doppia conferma e convalida master senza allenatori.')
 if os.environ.get('BB_KEEP_TEST')=='1':
  print('PREVIEW '+str(tmp)+' '+base,flush=True)
  input('Invio per pulire il test: ')
finally:
 if server:server.terminate();server.wait()
 if (tmp/'database').exists():
  subprocess.run(['php','-d','extension=pdo_mysql','-r','$c=require $argv[1];$d=new PDO($c["dsn"],$c["user"],$c["password"]);$n=trim(file_get_contents($argv[2]));if(preg_match("/^test_bb_[a-f0-9]+$/",$n))$d->exec("DROP DATABASE ".$n);',str(config_source),str(tmp/'database')],check=True)
 shutil.rmtree(tmp)
