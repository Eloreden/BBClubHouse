<?php
require dirname(__DIR__).'/src/i18n.php';
function check_i18n(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
check_i18n(t('Giocatori')==='Giocatori','Italian default');
$GLOBALS['app_locale']='en';
check_i18n(t('Giocatori')==='Giocatori','Missing English fallback');
check_i18n(t('Ciao {name}',['name'=>'Dodge'])==='Ciao Dodge','Named parameters');
foreach(['Block','Dodge','Pro','Throw Team-mate','Loner (4+)'] as $name)check_i18n(localized_skill($name)['name']===$name,'Canonical names preserved');
check_i18n(skill_description('Unknown')===null,'No invented descriptions');
check_i18n(i18n_catalog('../../config')===[],'Locale path whitelist');
$_SESSION=[];$_GET=['lang'=>'en'];i18n_init(['locales'=>['it']]);check_i18n(app_locale()==='it','Disabled languages not selected');
i18n_init(['locales'=>['it','en']]);check_i18n(app_locale()==='en','Enabled language selected');
echo "OK: lingua, fallback, parametri, nomi originali e cataloghi separati.\n";
