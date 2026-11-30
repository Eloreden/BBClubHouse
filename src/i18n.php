<?php
declare(strict_types=1);
/** Explicit lookup only: never run translations over player names or rendered HTML. */
function app_locale(): string {
    return $GLOBALS['app_locale'] ?? 'it';
}
function i18n_catalog(string $locale,string $type='messages'): array {
    static $cache=[];
    if (!in_array($locale,['it','en'],true) || !in_array($type,['messages','skills'],true)) return [];
    $key=$locale.':'.$type;
    if (!isset($cache[$key])) {
        $path=dirname(__DIR__).'/locales/'.$locale.'/'.$type.'.json';
        $cache[$key]=is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
    }
    return $cache[$key];
}
function t(string $key,array $parameters=[]): string {
    $translation=i18n_catalog(app_locale())[$key]??i18n_catalog('it')[$key]??$key;
    if (!is_string($translation) || $translation==='') $translation=i18n_catalog('it')[$key]??$key;
    $replace=[];
    foreach($parameters as $name=>$value)$replace['{'.$name.'}']=(string)$value;
    return strtr($translation,$replace);
}
function skill_description(string $originalName): ?string {
    foreach(array_unique([app_locale(),'it']) as $locale) {
        $text=i18n_catalog($locale,'skills')[$originalName]['description']??null;
        if(is_string($text) && $text!=='')return $text;
    }
    return null;
}
function skill_source_page(string $originalName): ?string {
    $page=i18n_catalog('it','skills')[$originalName]['source_page']??null;
    return is_string($page) && $page!==''?$page:null;
}
function localized_skill(string $originalName): array {
    return ['name'=>$originalName,'description'=>skill_description($originalName)];
}
function i18n_init(array $config): void {
    // Enable a locale only when its catalogue has been reviewed.
    $enabled=array_values(array_intersect($config['locales']??['it'],['it','en']));
    if(!$enabled)$enabled=['it'];
    $default=in_array($config['locale']??'it',$enabled,true)?($config['locale']??'it'):$enabled[0];
    $requested=$_GET['lang']??null;
    if(is_string($requested) && in_array($requested,$enabled,true))$_SESSION['locale']=$requested;
    $saved=$_SESSION['locale']??$default;
    $GLOBALS['app_locale']=is_string($saved) && in_array($saved,$enabled,true)?$saved:$default;
    header('Content-Language: '.app_locale());
}
