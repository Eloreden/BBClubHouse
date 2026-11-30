<?php
require dirname(__DIR__).'/src/bootstrap.php';
require dirname(__DIR__).'/src/match-store.php';
$id=(int)($_GET['id']??0);
$team=query('SELECT t.*,u.name AS coach FROM teams t JOIN users u ON u.id=t.user_id WHERE t.id=?',[$id])->fetch();
if(!$team){http_response_code(404);exit('Squadra non trovata.');}
$ready=team_storage_ready();$owner=$me && (int)$me['id']===(int)$team['user_id'];$comm=$me && team_can_manage($id,(int)$me['id']);
$r=roster_data()[$team['roster']]??null;
if(!$r){http_response_code(409);exit('Roster non presente nel catalogo.');}
if($_SERVER['REQUEST_METHOD']==='POST') {
 try {
  team_assert((bool)$me,'Accedi per modificare la squadra.');
  team_assert(hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')),'Sessione scaduta. Ricarica.');
  $action=team_text($_POST,'action');
  if($action==='rename_team'){
   team_assert($owner,'Modifica riservata al proprietario.');
   team_assert(is_string($_POST['name']??null),'Inserisci un nome squadra valido.');
   $name=trim($_POST['name']);
   team_assert($name!=='' && mb_strlen($name)<=80,'Inserisci un nome squadra valido.');
   $db->beginTransaction();
   $current=query('SELECT name FROM teams WHERE id=? FOR UPDATE',[$id])->fetchColumn();
   team_assert($current!==false,'Squadra non trovata.');
   team_assert($current===($_POST['current_name']??null),'Il nome della squadra è cambiato. Ricarica prima di riprovare.');
   if($name!==$current)query('UPDATE teams SET name=? WHERE id=?',[$name,$id]);
   $db->commit();$_SESSION['flash']='Nome squadra aggiornato.';redirect('team.php?id='.$id);
  }
  team_assert($ready,'Aggiornamento database necessario.');
  $db->beginTransaction();
  query('SELECT id FROM teams WHERE id=? FOR UPDATE',[$id])->fetch();
  $row=query('SELECT * FROM team_state WHERE team_id=? FOR UPDATE',[$id])->fetch();
  $revision=$row?(int)$row['revision']:0;
  team_assert($revision===team_int($_POST,'revision',0,PHP_INT_MAX),'La squadra è cambiata in un’altra pagina. Ricarica prima di riprovare.');
  $before=$row?json_decode($row['state'],true,512,JSON_THROW_ON_ERROR):new_team_state();
  $note=team_text($_POST,'note',500);
  $beforeCompetition=!(bool)query('SELECT 1 FROM matches WHERE home_id=? OR away_id=? LIMIT 1',[$id,$id])->fetchColumn();
  $busy=match_team_busy($id);
  team_assert(!$busy,'Squadra impegnata: completa il referto della partita prima di modificarla.');
  team_assert(!$busy || !in_array($action,['record','finance','recover','injury'],true),'SPP, infortuni e tesoreria sono gestiti dal referto della partita in corso.');
  $after=team_apply($before,$r,$action,$_POST,$owner,$comm,$beforeCompetition);
  $json=json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  if($row)query('UPDATE team_state SET state=?,revision=revision+1 WHERE team_id=?',[$json,$id]);
  else query('INSERT INTO team_state(team_id,revision,state) VALUES (?,1,?)',[$id,$json]);
  query('INSERT INTO team_history(team_id,actor_id,action,note,before_state,after_state) VALUES (?,?,?,?,?,?)',[$id,$me['id'],$action,$note,json_encode($before,JSON_THROW_ON_ERROR),$json]);
  $db->commit();$_SESSION['flash']='Squadra aggiornata.';redirect('team.php?id='.$id);
 }catch(DomainException $ex){if($db->inTransaction())$db->rollBack();$error=$ex->getMessage();}
 catch(Throwable $ex){if($db->inTransaction())$db->rollBack();error_log('Team update: '.$ex->getCode());$error='Aggiornamento non riuscito. Nessuna modifica salvata.';}
}
$s=$ready?team_state_read($id):new_team_state();$revision=$ready?(int)query('SELECT revision FROM team_state WHERE team_id=?',[$id])->fetchColumn():0;
$values=team_values($s,$r);$draft=$s['phase']==='draft';
$players=array_values(live_players($s));
usort($players,fn($a,$b)=>$a['number']<=>$b['number']);
$usedNumbers=array_column($players,'number');$nextNumber=1;
while(in_array($nextNumber,$usedNumbers,true))$nextNumber++;
$busy=match_team_busy($id);
$busyMode=$busy?match_report_mode(match_read((int)$busy['match_id'])):null;
$canManage=($owner || $comm) && $ready && !$busy;
$hasCaptain=(bool)array_filter(live_players($s),fn($p)=>$p['captain']);
$beforeCompetition=!(bool)query('SELECT 1 FROM matches WHERE home_id=? OR away_id=? LIMIT 1',[$id,$id])->fetchColumn();

function money(int $n):string{return (app_locale()==='it'?number_format($n,0,',','.'):number_format($n,0,'.',',')).' gp';}
function start_form(string $action,?int $player=null,string $note=''):void {global $revision;echo '<form method="post">'.token().'<input type="hidden" name="revision" value="'.$revision.'"><input type="hidden" name="action" value="'.e($action).'">';if($player!==null)echo '<input type="hidden" name="player_id" value="'.$player.'">';if($note!=='')echo '<input type="hidden" name="note" value="'.e($note).'">';}
function reason():void{echo '<label>'.e(t('Partita / motivo della registrazione')).'<input name="note" maxlength="500" required placeholder="'.e(t('Es. Giornata 1 contro gli Orchi')).'"></label>';}
function skill_chip(string $skill):string {
 $description=skill_description($skill);
 $category=e(skill_category($skill));
 if($description===null)return '<span class="skill-chip" data-category="'.$category.'">'.e($skill).'</span>';
 return '<span class="skill-chip skill-chip-described" data-category="'.$category.'" tabindex="0" data-skill-description="'.e($description).'" data-skill-page="'.e(skill_source_page($skill)??'').'">'.e($skill).'</span>';
}

?>
<!doctype html><html lang="<?=e(app_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($team['name'])?> · Clubhouse</title><link rel="stylesheet" href="style.css?v=roster-5"><link rel="stylesheet" href="restyle.css?v=5"><script defer src="team.js?v=roster-7"></script></head><body>
<?php $navSection='teams';require dirname(__DIR__).'/src/site-header.php'; ?><main>
<?php if(!$ready): ?><p class="notice error"><?=e(t("La gestione è pronta: va applicata la migrazione del database. Esegui"))?> <code><?=e(t("bash bin/migrate-teams.sh"))?></code> <?=e(t("nel terminale del progetto, poi ricarica."))?></p><?php endif ?>
<?php if(isset($error)):?><p role="alert" class="notice error"><?=e(t($error))?></p><?php endif ?>
<?php if(isset($_SESSION['flash'])):?><p role="status" class="notice"><?=e(t($_SESSION['flash']))?></p><?php unset($_SESSION['flash']);endif ?>
<?php if($busy):?><p class="notice" role="status"><strong><?=e(t('Rosa bloccata fino alla conclusione della partita.'))?></strong> <?php if($busyMode==='posthumous'):?><?=e(t('Il master della lega compilerà e convaliderà il referto postumo.'))?><?php else:?><?=e(t('Completa il referto e le conferme per sbloccare la gestione della squadra.'))?><?php endif ?> <a class="button quiet" href="match.php?id=<?=(int)$busy['match_id']?><?=in_array($busy['phase'],['post','review'],true)?'#conferme':''?>"><?=e(t(in_array($busy['phase'],['post','review'],true)?'Vai alla conferma del referto':'Apri il referto'))?></a></p><?php endif ?>
<section class="hero"><div class="roster-hero-status"><span class="status-pill <?=$draft?'status-draft':'status-ready'?>"><?=e(t($draft?'IN ALLESTIMENTO':'ROSTER CONFERMATO'))?></span></div><div class="team-name-heading"><h1><?=e($team['name'])?></h1><?php if($owner):?><button type="button" class="quiet team-name-edit" aria-label="<?=e(t('Modifica nome squadra'))?>" title="<?=e(t('Modifica nome squadra'))?>" aria-controls="team-name-form" aria-expanded="<?=isset($error) && ($_POST['action']??'')==='rename_team'?'true':'false'?>">✎</button><?php endif ?></div><?php if($owner):?><form id="team-name-form" class="team-name-form" method="post" <?=isset($error) && ($_POST['action']??'')==='rename_team'?'':'hidden'?>><?=token()?><input type="hidden" name="action" value="rename_team"><input type="hidden" name="current_name" value="<?=e($team['name'])?>"><label for="team-name-input"><?=e(t('Nome squadra'))?></label><div class="team-name-fields"><input id="team-name-input" name="name" maxlength="80" value="<?=e(isset($error) && ($_POST['action']??'')==='rename_team' && is_string($_POST['name']??null)?$_POST['name']:$team['name'])?>" required><button type="submit"><?=e(t('Salva'))?></button><button type="button" class="quiet team-name-cancel"><?=e(t('Annulla'))?></button></div></form><?php endif ?><p><?=e($team['roster'])?> · Coach <?=e($team['coach'])?></p><small><?=e($r['special'])?></small></section>
<div class="cards"><section class="panel"><span><?=e(t("Tesoreria"))?></span><h2><?=money($s['treasury'])?></h2></section><section class="panel"><span><?=e(t("Valore squadra / corrente"))?></span><h2><?=money($values['tv'])?></h2><small>CTV <?=money($values['ctv'])?></small></section><section class="panel"><span><?=e(t("Rosa"))?></span><h2><?=count(live_players($s))+team_star_slots($s)?> / 16</h2><small><?=$draft?'Almeno 11 per confermare':'MNG e ritiro temporaneo esclusi dal CTV'?></small></section></div>
<?php if($s['stars']??[]):?><section class="panel"><h2><?=e(t('Star Player sotto contratto'))?></h2><p><?=e(t('L’ingaggio intero va anticipato dopo ogni partita per mantenerli nella rosa. Se la tesoreria finale non basta, lo Star Player lascia la squadra.'))?></p><div class="cards"><?php foreach($s['stars'] as $star):?><div><strong><?=e($star['name'])?></strong><p><?=e(t('Prossima riconferma'))?>: <?=money((int)$star['cost'])?></p></div><?php endforeach ?></div></section><?php endif ?>
<section class="panel"><h2><?=e(t("Giocatori"))?></h2>
<?php if(str_contains($r['special'],'Team Captain') && !$hasCaptain):?><p class="notice" role="status"><?php if($beforeCompetition):?>Capitano non assegnato: se vuoi usare Team Captain, nomina un giocatore prima della prima competizione. La scelta è facoltativa; i Big Guy sono esclusi. Il capitano riceve Pro e viene indicato con (Cap).<?php else:?>Nessun capitano nella rosa. Un sostituto può essere nominato dopo la morte del precedente.<?php endif ?></p><?php endif ?>
<?php if(!$canManage):?><p class="muted"><?=$me?'Rosa in sola lettura: puoi consultare i dettagli, ma solo il proprietario può modificare nome e numero.':'Rosa in sola lettura. Accedi con il tuo account per modificare i tuoi giocatori.'?></p><?php endif ?><div class="scroll"><table id="roster-table"><thead><tr><th aria-sort="ascending"><button type="button" class="table-sort" data-sort="number"><?=e(t("Numero"))?> <span class="sort-arrow">↑</span></button></th><th><?=e(t("Nome"))?></th><th aria-sort="none"><button type="button" class="table-sort" data-sort="position"><?=e(t("Posizione"))?> <span class="sort-arrow"></span></button></th><?php foreach(['MA','ST','AG','PA','AV'] as $k):?><th><?=$k?></th><?php endforeach ?><th><?=e(t("Abilità e Tratti"))?></th><th aria-sort="none"><button type="button" class="table-sort" data-sort="spp">SPP <span class="sort-arrow"></span></button></th><th aria-sort="none"><button type="button" class="table-sort" data-sort="value"><?=e(t("Valore"))?> <span class="sort-arrow"></span></button></th><th><?=e(t("Stato"))?></th><th class="edit-column"><?=e(t("Modifica"))?></th></tr></thead>
<?php foreach($players as $p):$pid=$p['id'];$pos=$r['positions'][$p['position']];?>
<tbody class="player-group" data-number="<?=$p['number']?>" data-position="<?=e($pos['name'])?>" data-spp="<?=$p['spp']?>" data-value="<?=player_value($p,$r)?>"><tr><td><?=e($p['number'])?></td><td><button type="button" class="player-toggle" data-player="<?=$pid?>" aria-expanded="false" aria-controls="player-<?=$pid?>"><?=e($p['name'])?><?=$p['captain']?' (Cap)':''?> <span aria-hidden="true">▾</span></button></td><td><?=e($pos['name'])?></td><?php foreach(player_stats($p,$r) as $key=>$v):?><td><?=$v===null?'—':e($v).(in_array($key,['ag','pa','av'])?'+':'')?></td><?php endforeach ?><td><div class="player-skills"><?php $skills=player_skills($p,$r);if(!$skills):?><span class="muted">—</span><?php endif;foreach($skills as $skill):?><?=skill_chip($skill)?><?php endforeach ?></div></td><td><?php if($comm && !$draft && !$busy):?><button type="button" class="player-toggle" data-record-player="<?=$pid?>" aria-controls="player-<?=$pid?>" aria-expanded="false" title="<?=e(t("Registra esperienza e infortuni"))?>"><?=$p['spp']?> SPP</button><?php else:?><?=$p['spp']?><?php endif ?></td><td><?=money(player_value($p,$r))?></td><td><?=e(['active'=>'Disponibile','mng'=>'MNG','tr'=>'Ritiro temporaneo'][$p['status']])?><?=$p['ni']?' · NI '.$p['ni']:''?></td><td class="edit-column"><?php if($owner && $canManage):?><button type="button" class="edit-player quiet" data-edit-player="<?=$pid?>" aria-controls="player-<?=$pid?>" aria-expanded="false" aria-label="Modifica nome e numero di <?=e($p['name'])?>" title="<?=e(t("Modifica nome e numero"))?>">✎ <span><?=e(t("Modifica"))?></span></button><?php elseif(!$me):?><a class="quiet edit-player" href="index.php#accesso" title="<?=e(t("Accedi per modificare la tua squadra"))?>"><?=e(t("✎ Accedi"))?></a><?php else:?><button type="button" class="quiet edit-player" disabled title="<?=e(t("Modifica riservata al proprietario"))?>"><?=e(t("✎ Modifica"))?></button><?php endif ?></td></tr>
<tr class="player-detail" id="player-<?=$pid?>" hidden><td colspan="13"><?php if($canManage):?><template class="player-panel-template"><?php require dirname(__DIR__).'/src/player-controls.php';?></template><div class="player-panel-host"></div><?php else:?><h3><?=e($p['name'])?><?=$p['captain']?' (Cap)':''?></h3><p><?=e($pos['name'])?> · <?=$p['spp']?> SPP · <?=count($p['advances'])?>/6 avanzamenti</p><p>Primarie <?=e($pos['primary'])?> · Secondarie <?=e($pos['secondary'])?></p><div class="player-skills player-skills-detail"><?php foreach(player_skills($p,$r) as $skill):?><?=skill_chip($skill)?><?php endforeach ?></div><p>Infortuni cronici: <?=$p['ni']?></p><?php endif ?></td></tr></tbody><?php endforeach ?>
</table></div><?php if(!$players):?><p class="muted"><?=e(t("Inizia ingaggiando i tuoi giocatori qui sotto."))?></p><?php endif ?></section>
<?php if($owner && $canManage):?><div class="grid"><section class="panel"><h2><?=e(t("Ingaggia un giocatore"))?></h2><?php start_form('hire',null,'Ingaggio giocatore');?><label><?=e(t("Nome"))?><input id="hire-name" name="name" maxlength="80" value="<?=e($r['positions'][0]['name'].' '.$nextNumber)?>" required></label><label><?=e(t("Numero di maglia"))?><input id="hire-number" name="number" type="number" min="1" max="99" value="<?=$nextNumber?>" required></label><label><?=e(t("Posizione"))?><select name="position" id="hire-position"><?php foreach($r['positions'] as $pos):?><option value="<?=$pos['id']?>" data-position-name="<?=e($pos['name'])?>" data-description="<?=e('MA '.$pos['stats']['ma'].' · ST '.$pos['stats']['st'].' · '.implode(', ',$pos['skills']).' | Primarie '.$pos['primary'].' / Secondarie '.$pos['secondary'])?>"><?=e($pos['name'])?> · <?=money($pos['cost'])?> · max <?=$pos['limit']?></option><?php endforeach ?></select></label><p id="position-info" class="muted" aria-live="polite"></p><button><?=e(t("Ingaggia"))?></button></form></section>
<section class="panel"><h2><?=$draft?'Completa il roster':'Gestione della rosa'?></h2><p><?=$draft?'Budget iniziale: 1.000.000 gp. In bozza puoi rimuovere giocatori e staff recuperando il costo. Dopo la conferma, i licenziamenti non danno rimborsi.':'I nuovi reroll costano il doppio, ma contribuiscono al TV al prezzo base. I giocatori licenziati rimangono nello storico.'?></p><?php if($draft):start_form('confirm',null,'Conferma roster iniziale');?><button data-confirm="<?=e(t("Confermare il roster? Termineranno i rimborsi della fase di bozza."))?>"><?=e(t("Conferma rosa iniziale"))?></button></form><?php endif ?><p><?=e(t("Le assegnazioni della partita avvengono dal referto dopo le conferme. Le rettifiche manuali sono riservate al master della lega."))?></p></section></div><?php endif ?>
<section class="panel"><h2><?=e(t("Staff e tifosi"))?></h2><div class="cards"><?php foreach(['rerolls'=>'Re-roll','assistants'=>'Assistenti allenatori','cheerleaders'=>'Cheerleader','apothecary'=>'Medico','fans'=>'Dedicated Fans'] as $key=>$label):?><div><h3><?=e(t($label))?> · <?=$s[$key]?></h3><?php if($owner && $canManage && ($draft || $key!=='fans')): start_form('staff',null,'Modifica '.$label);?><input type="hidden" name="kind" value="<?=$key?>"><button name="delta" value="1"><?=e(t("+ Acquista"))?></button><?php if($draft || $key!=='rerolls'):?><button class="quiet" name="delta" value="-1" data-confirm="<?=e(t("Rimuovere? Dopo la conferma non sono previsti rimborsi."))?>"><?=e(t("− Rimuovi"))?></button><?php endif ?></form><?php endif ?></div><?php endforeach ?></div><small>Prezzi: reroll <?=money($r['reroll']*($draft?1:2))?>, assistenti/cheerleader 10.000 gp, medico 50.000 gp (<?=$r['apothecary']?'ammesso':'non ammesso per questo roster'?>), tifosi 5.000 gp in creazione. Limiti: 8 / 6 / 6 / 1 / 3 in creazione.</small></section>
<?php if($comm && $ready && !$draft && !$busy):?><section class="panel"><h2><?=e(t("Tesoreria e tifosi · organizzatore"))?></h2><p><?=e(t("Registra solo rettifiche motivate o gli effetti di un referto convalidato per la gestione manuale."))?></p><?php start_form('finance');?><label><?=e(t("Movimento oro (negativo per una spesa)"))?><input type="number" name="gold" min="-10000000" max="10000000" step="5000" value="0" required></label><label><?=e(t("Dedicated Fans dopo la partita"))?><input type="number" name="fans" min="1" max="7" value="<?=$s['fans']?>" required></label><?php reason();?><button><?=e(t("Registra movimento"))?></button></form></section><?php endif ?>
<section class="panel"><h2><?=e(t("Archivio giocatori"))?></h2><?php foreach($s['players'] as $p):if(!in_array($p['status'],['dead','fired']))continue;?><p>#<?=$p['number']?> <?=e($p['name'])?> · <?=$p['status']==='dead'?'Morto':'Rimosso'?></p><?php endforeach ?></section>
<?php if(($owner || $comm) && $ready):?><details class="panel"><summary><?=e(t("Storico squadra · ultime 100 operazioni"))?></summary><?php foreach(query('SELECT h.*,u.name AS actor FROM team_history h JOIN users u ON u.id=h.actor_id WHERE h.team_id=? ORDER BY h.id DESC LIMIT 100',[$id])->fetchAll() as $log):?><details><summary><?=e($log['created_at'].' · '.$log['actor'].' · '.$log['note'])?></summary><pre class="scroll"><?=e(json_encode(['prima'=>json_decode($log['before_state'],true),'dopo'=>json_decode($log['after_state'],true)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))?></pre></details><?php endforeach ?></details><?php endif ?>
<footer><?=e(t("I risultati si confermano nel referto della partita."))?></footer></main></body></html>
