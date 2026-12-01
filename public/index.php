<?php
require dirname(__DIR__).'/src/bootstrap.php';
require dirname(__DIR__).'/src/match-store.php';
require dirname(__DIR__).'/src/calendar-store.php';
require dirname(__DIR__).'/src/league-sharing.php';
require dirname(__DIR__).'/src/actions.php';
$leagueRequested=isset($_GET['code']) || isset($_GET['league']);
$league=$leagueRequested ? league_by_get($_GET['code']??null,$_GET['league']??null,$me) : false;
if($league && isset($_GET['code']))$_SESSION['league_access'][(int)$league['id']]=true;
if ($leagueRequested && !$league) http_response_code(404);
$myTeams=$me ? query('SELECT * FROM teams WHERE user_id=? ORDER BY id DESC',[$me['id']])->fetchAll() : [];
?>
<!doctype html><html lang="<?=e(app_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e(t("Clubhouse · Blood Bowl"))?></title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="restyle.css?v=3"><script src="register.js" defer></script><?php if($league):?><script src="league.js?v=1" defer></script><?php endif ?></head><body>
<?php $navSection=$league?'leagues':(in_array($_GET['view']??'home',['home','leagues','teams'],true)?($_GET['view']??'home'):'home');require dirname(__DIR__).'/src/site-header.php'; ?>
<main>
<?php if(isset($error)): ?><p class="notice error" role="alert"><?=e(t($error))?></p><?php endif ?>
<?php if(isset($_SESSION['flash'])): ?><p class="notice" role="status"><?=e(t($_SESSION['flash']))?></p><?php unset($_SESSION['flash']); endif ?>
<?php if($leagueRequested && !$league): ?><h1><?=e(t("Lega non trovata"))?></h1><a href="index.php?view=leagues"><?=e(t("Torna alle leghe"))?></a>
<?php elseif($league):
$teams=query('SELECT t.*,u.name AS coach FROM entries e JOIN teams t ON t.id=e.team_id JOIN users u ON u.id=t.user_id WHERE e.league_id=? ORDER BY t.name',[$league['id']])->fetchAll();
$matches=query('SELECT m.*,h.name AS home_name,a.name AS away_name,h.user_id AS home_user,a.user_id AS away_user FROM matches m JOIN teams h ON h.id=m.home_id JOIN teams a ON a.id=m.away_id WHERE m.league_id=? ORDER BY m.round_no,m.id',[$league['id']])->fetchAll();
$reportsReady=match_storage_ready();
foreach($matches as &$match){
 $match['report']=$reportsReady?match_read((int)$match['id']):['phase'=>'scheduled','document'=>[],'snapshot'=>[]];
 if($match['report']['phase']==='closed' && $match['report']['snapshot']){
  $casualties=match_report_casualties($match['report']);
  $match['home_cas_for']=$casualties['h']['for'];$match['home_cas_against']=$casualties['h']['against'];
  $match['away_cas_for']=$casualties['a']['for'];$match['away_cas_against']=$casualties['a']['against'];
 }
}
unset($match);
$owner=$me && (int)$me['id']===(int)$league['owner_id'];
?>
<a class="back" href="index.php?view=leagues"><?=e(t("← Tutte le leghe"))?></a><section class="hero"><p class="eyebrow"><?= $league['status']==='open'?'ISCRIZIONI APERTE':'STAGIONE IN CORSO' ?></p><h1><?=e($league['name'])?></h1><p><?=nl2br(e($league['description']))?></p><p>Organizzatore: <?=e($league['coach'])?> · <?=count($teams)?> squadre</p><p><?=e(t('Formato'))?>: <?=e(t(($league['schedule_format']??'single')==='double'?'Andata e ritorno':'Sola andata'))?></p><p><?=e(t('Assegnazione a fine partita'))?>: <?=e(t(($league['settlement_mode']??'master')==='auto'?'Automatica dopo la conferma di entrambi':'Convalida del master'))?></p></section>
<?php if($owner):?><section class="panel"><h2><?=e(t('Condivisione della lega'))?></h2><p><?=e(t('Codice lega'))?>: <strong class="league-share-code"><?=e($league['share_code'])?></strong></p><p><a href="index.php?code=<?=e($league['share_code'])?>"><?=e(t('Link da condividere'))?></a></p><form method="post"><?=token()?><input type="hidden" name="action" value="visibility"><input type="hidden" name="league_id" value="<?=(int)$league['id']?>"><label><?=e(t('Visibilità'))?><select name="is_public"><option value="1"<?=((int)$league['is_public']===1)?' selected':''?>><?=e(t('Pubblica'))?></option><option value="0"<?=((int)$league['is_public']===0)?' selected':''?>><?=e(t('Privata'))?></option></select></label><button><?=e(t('Salva visibilità'))?></button></form><small><?=e(t('Le leghe private si aprono tramite codice o link condiviso.'))?></small></section><?php endif ?>
<?php if($owner && $league['status']==='open' && !$matches):?><section class="panel"><h2><?=e(t('Formato del campionato'))?></h2><form method="post"><?=token()?><input type="hidden" name="action" value="schedule_format"><input type="hidden" name="league_id" value="<?=(int)$league['id']?>"><label><?=e(t('Formato'))?><select name="schedule_format"><option value="single"<?=($league['schedule_format']??'single')==='single'?' selected':''?>><?=e(t('Sola andata'))?></option><option value="double"<?=($league['schedule_format']??'single')==='double'?' selected':''?>><?=e(t('Andata e ritorno'))?></option></select></label><button><?=e(t('Salva formato'))?></button></form></section><?php endif ?>
<div class="grid"><section class="panel"><h2><?=e(t("Squadre iscritte"))?></h2><?php if(!$teams): ?><p class="muted"><?=e(t("La prima squadra potrebbe essere la tua."))?></p><?php endif ?><?php foreach($teams as $t): ?><div class="item"><strong><a href="team.php?id=<?=e($t['id'])?>"><?=e($t['name'])?> →</a></strong><span><?=e($t['roster'])?> · <?=e($t['coach'])?></span></div><?php endforeach ?>
<?php if($me && $league['status']==='open'): ?><form method="post"><?=token()?><input type="hidden" name="action" value="join"><input type="hidden" name="league_id" value="<?=e($league['id'])?>"><label><?=e(t("Iscrivi una tua squadra"))?><select name="team_id" required><option value=""><?=e(t("Scegli squadra"))?></option><?php foreach($myTeams as $t): ?><option value="<?=e($t['id'])?>"><?=e($t['name'])?></option><?php endforeach ?></select></label><button><?=e(t("Iscrivi squadra"))?></button><small><?=e(t("Una squadra per allenatore in ogni lega."))?></small></form><?php endif ?>
<?php if($owner && $league['status']==='open'): ?><form method="post"><?=token()?><input type="hidden" name="action" value="start"><input type="hidden" name="league_id" value="<?=e($league['id'])?>"><p><?=e(t(($league['schedule_format']??'single')==='double'?'Avviando la stagione chiudi le iscrizioni e generi il calendario di andata e ritorno.':'Avviando la stagione chiudi le iscrizioni e generi il calendario di sola andata.'))?></p><button <?=count($teams)<2?'disabled':''?>><?=e(t("Avvia stagione"))?></button></form><p><a class="button quiet" href="calendar.php?league=<?=(int)$league['id']?>"><?=e(t('Configura abbinamenti obbligati'))?></a></p><?php endif ?><?php if($owner && $league['status']==='active'): ?>
<?php if(match_storage_ready() && !calendar_has_activity((int)$league['id'])): ?>
<details><summary><?=e(t('Reset del calendario'))?></summary><p><?=e(t('Il reset elimina tutte le giornate e riapre le iscrizioni. Le squadre restano iscritte; potrai configurare nuovi abbinamenti e rigenerare il calendario.'))?></p>
<form method="post"><?=token()?><input type="hidden" name="action" value="reset_calendar"><input type="hidden" name="league_id" value="<?=(int)$league['id']?>"><label><input type="checkbox" name="confirm_reset" value="yes" required> <?=e(t('Confermo la rimozione di tutte le giornate.'))?></label><button><?=e(t('Azzera calendario'))?></button></form></details>
<?php else: ?><p class="muted"><?=e(t('Reset non disponibile: un referto è già stato aperto o un risultato è stato registrato.'))?></p><?php endif;endif ?>
</section>
<section class="panel"><h2><?=e(t("Classifica"))?></h2><p class="muted"><?=e(t("Vittoria 3 · Pareggio 1 · Sconfitta 0"))?></p><div class="scroll"><table><thead><tr><th><?=e(t("Squadra"))?></th><th title="<?=e(t("Partite giocate"))?>">G</th><th><?=e(t("Punti"))?></th><th><?=e(t("TD fatti"))?></th><th><?=e(t("TD subiti"))?></th><th title="<?=e(t('Casualty inferte'))?>">CAS +</th><th title="<?=e(t('Casualty subite'))?>">CAS −</th></tr></thead><tbody><?php foreach(standings($teams,$matches) as $row): ?><tr><td><?=e($row['name'])?></td><td><?=$row['played']?></td><td><strong><?=$row['points']?></strong></td><td><?=$row['for']?></td><td><?=$row['against']?></td><td><?=$row['cas_for']===null?'—':$row['cas_for']?></td><td><?=$row['cas_against']===null?'—':$row['cas_against']?></td></tr><?php endforeach ?></tbody></table></div><small><?=e(t("Ordine: punti, differenza touchdown, touchdown fatti. A parità, visualizzazione alfabetica."))?> <?=e(t('CAS +: ferite attribuite ai giocatori, inclusi gli Star Player. CAS −: ferite subite dai giocatori nel post-partita. Il trattino indica una partita senza referto dettagliato.'))?></small></section></div>
<section class="panel league-schedule"><h2><?=e(t("Calendario e risultati"))?></h2>
<?php if(!$matches): ?><p class="muted"><?=e(t("Il calendario apparirà all’avvio della stagione."))?></p><?php endif ?>
<div class="round-grid">
<?php $round=0; foreach($matches as $m):
 $matchReport=$m['report'];
 $canOpen=$me && in_array((int)$me['id'],[(int)$league['owner_id'],(int)$m['home_user'],(int)$m['away_user']],true);
 $hasEvents=$matchReport['phase']==='closed' && $matchReport['snapshot'];
 if($round!==(int)$m['round_no']):
  if($round!==0): ?></div></section><?php endif;
  $round=(int)$m['round_no']; ?>
<section class="round-card" aria-labelledby="round-<?=$round?>"><h3 id="round-<?=$round?>"><?=e(t('Giornata {number}',['number'=>$round]))?></h3><div class="round-matches">
<?php endif ?>
<div class="round-match">
 <div class="round-match-main">
  <div class="round-match-teams"><span class="round-match-names"><strong><?=e($m['home_name'])?></strong><span class="vs">vs</span><strong><?=e($m['away_name'])?></strong></span><?php if($hasEvents):?><button type="button" class="round-match-toggle" aria-label="<?=e(t('Dettagli della partita'))?>" aria-controls="match-events-<?=(int)$m['id']?>" aria-expanded="false"></button><?php endif ?></div>
  <?php if($canOpen):?><a class="button quiet round-match-link" href="match.php?id=<?=(int)$m['id']?>"><?=e(t('Apri partita e referto'))?></a><?php endif ?>
  <strong class="round-match-score"><?=$m['home_score']===null?e(t(['scheduled'=>'Da giocare','pre'=>'Pre-partita','live'=>'In gioco','post'=>'Post-partita','review'=>'In attesa del master'][$matchReport['phase']]??'Da giocare')):e($m['home_score']).' : '.e($m['away_score'])?></strong>
 </div>
 <?php if($hasEvents):?><div class="match-events" id="match-events-<?=(int)$m['id']?>" hidden><?php foreach(['h'=>'home_name','a'=>'away_name'] as $side=>$teamName):$events=[];foreach($matchReport['snapshot'][$side]['state']['players'] as $pid=>$player):$prefix=$side.'_p'.$pid;$td=(int)($matchReport['document'][$prefix.'_td']??0);$cas=(int)($matchReport['document'][$prefix.'_cas']??0);if($td||$cas)$events[]='#'.$player['number'].' '.$player['name'].' · TD '.$td.' · CAS '.$cas;endforeach;foreach($matchReport['snapshot'][$side]['stars']??[] as $starId=>$star){$prefix=$side.'_star_'.$starId;$td=(int)($matchReport['document'][$prefix.'_td']??0);$cas=(int)($matchReport['document'][$prefix.'_cas']??0);if($td||$cas)$events[]=$star['name'].' · Star Player · TD '.$td.' · CAS '.$cas;}?><p><strong><?=e($m[$teamName])?></strong>: <?=e($events?implode('; ',$events):t('Nessun evento registrato'))?></p><?php endforeach ?></div><?php endif ?>
</div>
<?php endforeach; if($round!==0): ?></div></section><?php endif ?>
</div></section>
<?php if($owner): $logs=query('SELECT r.*,h.name AS home_name,a.name AS away_name FROM result_log r JOIN matches m ON m.id=r.match_id JOIN teams h ON h.id=m.home_id JOIN teams a ON a.id=m.away_id WHERE m.league_id=? ORDER BY r.id DESC LIMIT 50',[$league['id']])->fetchAll(); ?><details class="panel"><summary><?=e(t("Storico risultati · ultime 50 modifiche"))?></summary><?php foreach($logs as $r): ?><p><?=e($r['created_at'])?> · <?=e($r['home_name'])?> / <?=e($r['away_name'])?>: <?=$r['old_home']===null?'non registrato':e($r['old_home']).':'.e($r['old_away'])?> → <?=e($r['new_home'])?>:<?=e($r['new_away'])?></p><?php endforeach ?></details><?php endif ?>
<?php else: require dirname(__DIR__).'/src/dashboard-view.php'; ?>
<?php endif ?></main><footer><?=e(t("CLUBHOUSE · Progetto amatoriale indipendente, non affiliato a Games Workshop."))?> <span><?=e(t("Prima versione · PHP + MySQL"))?></span></footer></body></html>
