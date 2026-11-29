<?php
require dirname(__DIR__).'/src/remember-login.php';
function verify_remember(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$secret=bin2hex(random_bytes(32));$selector=bin2hex(random_bytes(12));$password=password_hash('test-password',PASSWORD_DEFAULT);
$row=['expires_at'=>100+REMEMBER_LIFETIME,'token_hash'=>hash('sha256',$secret),'password_fingerprint'=>hash('sha256',$password),'password'=>$password];
verify_remember(REMEMBER_LIFETIME===7776000,'90 days');
verify_remember(remember_parts($selector.'.'.$secret)===[$selector,$secret],'Cookie format');
foreach([null,[], 'email:password',$selector.'.short'] as $bad)verify_remember(remember_parts($bad)===null,'Reject malformed cookie');
verify_remember(remember_valid($row,$secret,101),'Valid token');
verify_remember(!remember_valid($row,str_repeat('0',64),101),'Wrong token');
verify_remember(!remember_valid($row,$secret,$row['expires_at']),'Expiry boundary');
$row['password']=password_hash('changed-password',PASSWORD_DEFAULT);
verify_remember(!remember_valid($row,$secret,101),'Password reset invalidates token');
echo "OK: 90 giorni, formato, hash, scadenza, token errato e cambio password.\n";
