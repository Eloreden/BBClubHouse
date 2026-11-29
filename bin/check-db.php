<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$path=dirname(__DIR__).'/config.php';
if (!is_file($path)) { fwrite(STDERR,"Configurazione assente: crea config.php seguendo README.md.\n"); exit(1); }
try {
 $c=require $path;
 $db=new PDO($c['dsn'],$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 foreach(['users','teams','leagues','entries','matches','result_log','login_attempts'] as $table) $db->query('SELECT 1 FROM '.$table.' LIMIT 1');
 echo "Connessione MySQL e tabelle: OK.\n";
} catch (Throwable $e) {
 fwrite(STDERR,"Database non pronto: controlla servizio MariaDB, credenziali e importazione schema.\n"); exit(1);
}
