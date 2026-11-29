import pathlib,tempfile,shutil,subprocess,urllib.request,urllib.parse,http.cookiejar,re,time
root=pathlib.Path(__file__).resolve().parents[1];tmp=pathlib.Path(tempfile.mkdtemp(prefix='bb-remember-'));server=None
try:
 for name in ['src','public','locales']:shutil.copytree(root/name,tmp/name)
 setup='''$c=require $argv[1];$d=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$name='test_bb_'.bin2hex(random_bytes(6));$d->exec('CREATE DATABASE '.$name);$d->exec('USE '.$name);$d->exec(file_get_contents($argv[2]));$c['dsn']=preg_replace('/dbname=[^;]+/','dbname='.$name,$c['dsn']);$c['secure_cookie']=false;file_put_contents($argv[3].'/config.php','<?php return '.var_export($c,true).';');chmod($argv[3].'/config.php',0600);file_put_contents($argv[3].'/database',$name);'''
 subprocess.run(['php','-d','extension=pdo_mysql','-r',setup,str(root/'config.php'),str(root/'database/schema.sql'),str(tmp)],check=True)
 server=subprocess.Popen(['php','-d','extension=pdo_mysql','-d','opcache.enable_cli=0','-S','127.0.0.1:18089','-t',str(tmp/'public')],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
 jar=http.cookiejar.CookieJar();client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));base='http://127.0.0.1:18089/index.php'
 def get():return client.open(base).read().decode()
 for _ in range(30):
  try:page=get();break
  except OSError:time.sleep(.1)
 def post(data):
  page=get();data['csrf']=re.search(r'name="csrf" value="([^"]+)"',page)[1]
  return client.open(base,urllib.parse.urlencode(data).encode()).read().decode()
 page=post(dict(action='register',name='Remember test',password='Long-Test-Password',password_confirmation='Long-Test-Password'))
 assert 'Remember test' in page
 remember=next(c for c in jar if c.name=='clubhouse_remember');assert remember.expires>time.time()+89*86400
 assert remember.has_nonstandard_attr('HttpOnly') and remember.get_nonstandard_attr('SameSite')=='Lax'
 for c in list(jar):
  if c.name!='clubhouse_remember':jar.clear(c.domain,c.path,c.name)
 assert 'Remember test' in get(),'Restore without PHP session'
 old=remember.value
 post(dict(action='logout'));assert 'Remember test' not in get(),'Logout'
 remember.value=old;jar.set_cookie(remember)
 for c in list(jar):
  if c.name!='clubhouse_remember':jar.clear(c.domain,c.path,c.name)
 assert 'Remember test' not in get(),'Revoked token cannot restore'
 page=post(dict(action='login',name='  REMEMBER TEST  ',password='Long-Test-Password'))
 assert 'Remember test' in page, 'Case-insensitive nickname login'
 post(dict(action='logout'))
 page=post(dict(action='login',name='Remember test',password='wrong-password'))
 assert 'Nickname o password non corretti.' in page
 for nickname in ['Remember test','REMEMBER TEST','  Remember test  ']:
  page=post(dict(action='register',name=nickname,password='Long-Test-Password',password_confirmation='Long-Test-Password'))
  assert 'Nickname già utilizzato.' in page, nickname
 page=post(dict(action='register',name='Another coach',password='Long-Test-Password',password_confirmation='Long-Test-Password'))
 assert 'Another coach' in page, 'Registration without email'
 print('OK HTTP: nickname senza email, login case insensitive, password errata, duplicati normalizzati;')
 print('OK HTTP: registrazione, cookie 90 giorni HttpOnly/SameSite, ripristino senza sessione, logout e rifiuto token revocato.')
finally:
 if server:server.terminate();server.wait()
 if (tmp/'database').exists():
  subprocess.run(['php','-d','extension=pdo_mysql','-r','$c=require $argv[1];$d=new PDO($c["dsn"],$c["user"],$c["password"]);$n=trim(file_get_contents($argv[2]));if(preg_match("/^test_bb_[a-f0-9]+$/",$n))$d->exec("DROP DATABASE ".$n);',str(tmp/'config.php'),str(tmp/'database')],check=True)
 shutil.rmtree(tmp)
