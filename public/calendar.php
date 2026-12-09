<?php
require dirname(__DIR__).'/src/bootstrap.php';
$leagueId=filter_var($_GET['league']??null,FILTER_VALIDATE_INT);
$league=$leagueId?query('SELECT * FROM leagues WHERE id=?',[$leagueId])->fetch():false;
if(!$league || !$me || (int)$league['owner_id']!==(int)$me['id']){
    http_response_code($league?403:404);exit(e(t('Calendario riservato all’organizzatore della lega.')));
}
$teams=query('SELECT t.id,t.name FROM entries e JOIN teams t ON t.id=e.team_id WHERE e.league_id=? ORDER BY t.id',[$leagueId])->fetchAll();
$ids=array_column($teams,'id');$names=array_column($teams,'name','id');$count=count($teams);
$format=$league['schedule_format']??'single';$rounds=$count%2?$count:$count-1;
$plan=null;$error=null;$limit=intdiv($count*($count-1),2);
$available=$league['status']==='open' && !query('SELECT id FROM matches WHERE league_id=? LIMIT 1',[$leagueId])->fetch();
function calendar_value(mixed $value):string{return is_scalar($value)?(string)$value:'';}
$rows=is_array($_POST['constraints']??null)?array_values($_POST['constraints']):[[]];
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new DomainException(t('Sessione scaduta. Ricarica la pagina.'));
        if(!$available)throw new DomainException(t('Calendario già generato.'));
        if(count($rows)>$limit)throw new DomainException(t('Abbinamenti non validi.'));
        if(isset($_POST['remove'])){
            $remove=filter_var($_POST['remove'],FILTER_VALIDATE_INT);
            if($remove!==false)unset($rows[$remove]);$rows=array_values($rows);
        }elseif(($_POST['edit_action']??'')==='add'){
            if(count($rows)<$limit)$rows[]=[];
        }else $plan=schedule_with_constraints($ids,$_POST['constraints']??[],$format);
    }catch(DomainException $ex){$error=$ex->getMessage();}
}
?>
<!doctype html><html lang="<?=e(app_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e(t('Abbinamenti obbligati'))?></title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="restyle.css?v=6"></head><body>
<?php $navSection='leagues';require dirname(__DIR__).'/src/site-header.php'; ?><main>
<a class="back" href="index.php?league=<?=(int)$leagueId?>"><?=e(t('Torna alla lega'))?></a>
<section class="hero"><p class="eyebrow"><?=e($league['name'])?></p><h1><?=e(t('Abbinamenti obbligati'))?></h1><p><?=e(t($format==='double'?'Fissa gli incontri già giocati nell’andata. Completeremo le giornate mancanti e genereremo poi il ritorno con casa e trasferta invertite.':'Scegli gli incontri da fissare nelle giornate del campionato. Completeremo automaticamente il calendario di sola andata.'))?></p></section>
<?php if($error):?><p class="notice error" role="alert"><?=e($error)?></p><?php endif ?>
<?php if(!$available):?><p class="notice"><?=e(t('Calendario già generato.'))?></p>
<?php elseif($count<2):?><p class="notice"><?=e(t('Iscrivi almeno due squadre prima di generare il calendario.'))?></p>
<?php else:?>
<section class="panel"><h2><?=e(t('Configura gli incontri'))?></h2>
<p><?=e(t($format==='double'?'Puoi fissare partite o giornate già disputate nell’andata. Il ritorno viene generato automaticamente dopo l’ultima giornata di andata.':'Puoi fissare anche un solo incontro o più incontri in giornate diverse. Casa e trasferta saranno rispettate; ogni coppia si incontrerà una sola volta.'))?></p>
<p><?=e(t($format==='double'?'Se l’andata è già iniziata, inserisci gli incontri disputati nelle rispettive giornate. Dopo l’avvio compilerai manualmente i referti e il post-partita, in ordine cronologico per ogni squadra.':'Per un campionato già in corso, inserisci tutti gli abbinamenti già disputati nelle rispettive giornate. Dopo l’avvio compilerai manualmente i referti e il post-partita, in ordine cronologico per ogni squadra.'))?></p>
<form method="post"><?=token()?>
<?php foreach($rows as $i=>$value):$row=is_array($value)?$value:[];?>
<fieldset><legend><?=e(t('Incontro {number}',['number'=>$i+1]))?></legend><div class="grid">
<label><?=e(t('Numero della giornata'))?><input type="number" name="constraints[<?=$i?>][round]" min="1" max="<?=$rounds?>" value="<?=e(calendar_value($row['round']??''))?>"></label>
<?php foreach(['home'=>'Squadra di casa','away'=>'Squadra ospite'] as $key=>$label):?><label><?=e(t($label))?><select name="constraints[<?=$i?>][<?=$key?>]"><option value=""><?=e(t('Scegli squadra'))?></option><?php foreach($teams as $team):?><option value="<?=(int)$team['id']?>"<?=calendar_value($row[$key]??'')===(string)$team['id']?' selected':''?>><?=e($team['name'])?></option><?php endforeach ?></select></label><?php endforeach ?>
</div><button class="quiet" name="remove" value="<?=$i?>" formnovalidate><?=e(t('Rimuovi abbinamento'))?></button></fieldset><?php endforeach ?>
<p><?=e(t('Lascia vuote tutte le righe per un calendario senza vincoli.'))?></p>
<?php if(count($rows)<$limit):?><button class="quiet" name="edit_action" value="add" formnovalidate><?=e(t('Aggiungi abbinamento'))?></button><?php endif ?>
<button name="edit_action" value="preview"><?=e(t('Genera anteprima'))?></button></form></section>
<?php if($plan):$byRound=[];$fixed=[];foreach($plan['games'] as $game)$byRound[$game[0]][]=$game;foreach($plan['constraints'] as $row)$fixed[$row['home'].'-'.$row['away']]=true;?>
<section class="panel"><h2><?=e(t('Anteprima del calendario'))?></h2>
<p><?=e(t('La conferma chiude le iscrizioni e avvia la lega. Tutte le partite saranno da compilare tramite referto e post-partita.'))?></p>
<?php foreach($byRound as $number=>$games):?><h3><?=e(t('Giornata {number}',['number'=>$number]))?></h3><?php $busy=[];foreach($games as [,$home,$away]):$busy[]=$home;$busy[]=$away;?><div class="match"><span><?=e($names[$home])?> <span class="vs">vs</span> <?=e($names[$away])?></span><strong><?=e(t(isset($fixed[$home.'-'.$away])?'Abbinamento obbligato':'Da giocare'))?></strong></div><?php endforeach ?><?php foreach(array_diff($ids,$busy) as $bye):?><p class="muted"><?=e(t('Riposa: {team}',['team'=>$names[$bye]]))?></p><?php endforeach;endforeach ?>
<form method="post" action="index.php?league=<?=(int)$leagueId?>"><?=token()?>
<input type="hidden" name="action" value="start"><input type="hidden" name="league_id" value="<?=(int)$leagueId?>"><input type="hidden" name="calendar_mode" value="constrained"><input type="hidden" name="schedule_digest" value="<?=e(schedule_plan_digest($ids,$plan,$_SESSION['csrf']))?>">
<?php foreach($plan['constraints'] as $i=>$row):foreach($row as $key=>$value):?><input type="hidden" name="constraints[<?=$i?>][<?=e($key)?>]" value="<?=e($value)?>"><?php endforeach;endforeach ?>
<button><?=e(t('Conferma calendario e avvia lega'))?></button></form></section>
<?php endif;endif ?></main></body></html>
