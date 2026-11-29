<?php
declare(strict_types=1);
require __DIR__.'/domain.php';
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
$configPath = dirname(__DIR__).'/config.php';
if (!is_file($configPath)) { http_response_code(503); exit('Configurazione mancante. Segui README.md per attivare il sito.'); }
$config = require $configPath;
session_start(['use_strict_mode'=>true,'cookie_httponly'=>true,'cookie_secure'=>$config['secure_cookie'],'cookie_samesite'=>'Lax']);
i18n_init($config);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
try { $db = new PDO($config['dsn'], $config['user'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); }
catch (PDOException $e) { error_log('Blood Bowl: database connection failed'); http_response_code(503); exit('Database non disponibile. Controllare la configurazione del server.'); }
function query(string $sql, array $params=[]): PDOStatement { global $db; $s=$db->prepare($sql); $s->execute($params); return $s; }
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function field(string $key, int $max=80): string { $v=trim((string)($_POST[$key]??'')); if ($v==='' || mb_strlen($v)>$max) throw new DomainException('Controlla il campo '.$key.'.'); return $v; }
function token(): string { return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function redirect(string $url='index.php'): never { header('Location: '.$url, true, 303); exit; }
require __DIR__.'/remember-login.php';
remember_restore();
$me = isset($_SESSION['uid']) ? query('SELECT id,name,email,password FROM users WHERE id=?',[$_SESSION['uid']])->fetch() : false;
if ($me && isset($_SESSION['password_fingerprint']) && !hash_equals($_SESSION['password_fingerprint'],hash('sha256',$me['password']))) {
    remember_forget(); unset($_SESSION['uid'],$_SESSION['password_fingerprint']);
    session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32)); $me=false;
}
if ($me && remember_ready() && !isset($_SESSION['remember_selector'])) remember_issue((int)$me['id']);
if ($me) unset($me['password']);
$rosters = json_decode(file_get_contents(__DIR__.'/rosters.json'),true,512,JSON_THROW_ON_ERROR);
