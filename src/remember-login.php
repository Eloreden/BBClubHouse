<?php
declare(strict_types=1);
const REMEMBER_COOKIE = 'clubhouse_remember';
const REMEMBER_LIFETIME = 90 * 24 * 60 * 60;
function remember_ready(): bool {
    static $ready;
    return $ready ??= (bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='remembered_logins'")->fetchColumn();
}
function remember_parts(mixed $value): ?array {
    return is_string($value) && preg_match('/\A([a-f0-9]{24})\.([a-f0-9]{64})\z/',$value,$m) ? [$m[1],$m[2]] : null;
}
function remember_cookie(string $value,int $expires): void {
    global $config;
    setcookie(REMEMBER_COOKIE,$value,['expires'=>$expires,'path'=>'/','secure'=>(bool)$config['secure_cookie'],'httponly'=>true,'samesite'=>'Lax']);
}
function remember_valid(array $row,string $token,int $now): bool {
    return (int)$row['expires_at']>$now
        && hash_equals($row['token_hash'],hash('sha256',$token))
        && hash_equals($row['password_fingerprint'],hash('sha256',$row['password']));
}
function remember_forget(): void {
    $parts=remember_parts($_COOKIE[REMEMBER_COOKIE]??null);
    if(remember_ready()) {
        // Only revoke a token proved by its secret or by the authenticated session.
        if($parts)query('DELETE FROM remembered_logins WHERE selector=? AND token_hash=?',[$parts[0],hash('sha256',$parts[1])]);
        if(isset($_SESSION['remember_selector'],$_SESSION['uid']))query('DELETE FROM remembered_logins WHERE selector=? AND user_id=?',[$_SESSION['remember_selector'],$_SESSION['uid']]);
    }
    unset($_SESSION['remember_selector'],$_COOKIE[REMEMBER_COOKIE]);
    remember_cookie('',time()-3600);
}
function remember_issue(int $uid): void {
    if(!remember_ready())return;
    remember_forget();
    $password=query('SELECT password FROM users WHERE id=?',[$uid])->fetchColumn();
    if(!$password)return;
    $selector=bin2hex(random_bytes(12));$secret=bin2hex(random_bytes(32));$now=time();
    query('INSERT INTO remembered_logins(selector,user_id,token_hash,password_fingerprint,expires_at,renewed_at) VALUES (?,?,?,?,?,?)',[$selector,$uid,hash('sha256',$secret),hash('sha256',$password),$now+REMEMBER_LIFETIME,$now]);
    $_SESSION['remember_selector']=$selector;
    $_SESSION['password_fingerprint']=hash('sha256',$password);
    $_COOKIE[REMEMBER_COOKIE]=$selector.'.'.$secret;
    remember_cookie($_COOKIE[REMEMBER_COOKIE],$now+REMEMBER_LIFETIME);
    query('DELETE FROM remembered_logins WHERE expires_at<=?',[$now]);
}
function remember_restore(): void {
    if(!remember_ready())return;
    $parts=remember_parts($_COOKIE[REMEMBER_COOKIE]??null);
    if(!$parts) {
        // An existing, valid PHP session may continue without the persistent cookie.
        if(isset($_COOKIE[REMEMBER_COOKIE]))remember_cookie('',time()-3600);
        return;
    }
    $row=query('SELECT r.*,u.password FROM remembered_logins r JOIN users u ON u.id=r.user_id WHERE r.selector=?',[$parts[0]])->fetch();
    $now=time();
    if(!$row || !remember_valid($row,$parts[1],$now)) {
        if(($_SESSION['remember_selector']??null)===$parts[0]) {
            unset($_SESSION['uid'],$_SESSION['remember_selector'],$_SESSION['password_fingerprint']);
            session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));
        }
        unset($_COOKIE[REMEMBER_COOKIE]);remember_cookie('',time()-3600);return;
    }
    if(isset($_SESSION['uid']) && (int)$_SESSION['uid']!==(int)$row['user_id'])return;
    if(!isset($_SESSION['uid'])) {
        session_regenerate_id(true);$_SESSION['uid']=(int)$row['user_id'];$_SESSION['csrf']=bin2hex(random_bytes(32));
    }
    $_SESSION['remember_selector']=$parts[0];$_SESSION['password_fingerprint']=$row['password_fingerprint'];
    // Sliding window: each authenticated request keeps the next 90 days available.
    query('UPDATE remembered_logins SET expires_at=?,renewed_at=? WHERE selector=?',[$now+REMEMBER_LIFETIME,$now,$parts[0]]);
    remember_cookie($parts[0].'.'.$parts[1],$now+REMEMBER_LIFETIME);
}
