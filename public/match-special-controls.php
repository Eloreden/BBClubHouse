<?php
mopen('special','live','Reclutamenti speciali');
?>
<p><?=e(t('Registra il nuovo Lineman dopo un risultato Morto non annullato. Il bersaglio deve comparire tra le ferite del post-partita. Per Plague Ridden la ferita deve essere causata da un’Azione Blocco.'))?></p>
<?php foreach($names as $side=>$name):
 $other=$side==='h'?'a':'h';
 $ownState=$report['snapshot'][$side]['state']??$states[$side];
 $otherState=$report['snapshot'][$other]['state']??$states[$other];
 $linemen=[];foreach($rosters[$side]['positions'] as $ix=>$pos)if($pos['limit']===16 && str_contains($pos['keywords'],'Lineman'))$linemen[$ix]=$pos['name'];
 $allEvents=$report['snapshot']['_special_recruits']??[];
 $events=array_filter($allEvents,fn($event)=>$event['side']===$side);
 $usedSources=array_column(array_filter($events,fn($event)=>$event['kind']==='plague'),'source');
 $plagueSources=[];foreach($ownState['players'] as $pid=>$p)if($p['status']==='active' && !in_array($pid,$usedSources,true) && in_array('Plague Ridden',player_skills($p,$rosters[$side]),true))$plagueSources[$pid]='#'.$p['number'].' '.$p['name'];
 $usedTargets=array_column(array_filter($allEvents,fn($event)=>$event['target_side']===$other),'target');
 $targets=[];foreach($otherState['players'] as $pid=>$p)if($p['status']==='active' && !in_array($pid,$usedTargets,true))$targets[$pid]='#'.$p['number'].' '.$p['name'];
 if(!str_contains($rosters[$side]['special'],'Masters of Undeath') && !$plagueSources && !$events)continue;
?><div class="match-player"><h3><?=e($name)?></h3>
<?php foreach($events as $event):$recruit=$ownState['players'][$event['player_id']]??null;$victim=$otherState['players'][$event['target']]??null;?><p><?=e($recruit['name']??'')?> · <?=e($event['kind']==='undeath'?'Masters of Undeath':'Plague Ridden')?> · <?=e(t('Bersaglio'))?>: <?=e($victim['name']??'')?></p><?php endforeach ?>
<?php if($phase==='live' && $linemen && $targets):foreach(['undeath','plague'] as $kind):
 if($kind==='undeath' && (!str_contains($rosters[$side]['special'],'Masters of Undeath') || array_filter($events,fn($event)=>$event['kind']==='undeath')))continue;
 if($kind==='plague' && !$plagueSources)continue;
 $eligibleTargets=array_filter($targets,function($label,$pid)use($kind,$otherState,$rosters,$other){$p=$otherState['players'][$pid];$traits=player_skills($p,$rosters[$other]);$pos=$rosters[$other]['positions'][$p['position']];return $kind==='undeath' ? (player_stats($p,$rosters[$other])['st']??99)<=4 && !in_array('Stunty',$traits,true) : !str_contains($pos['keywords'],'Big Guy') && !array_intersect(['Decay','Regeneration','Stunty'],$traits);},ARRAY_FILTER_USE_BOTH);
 if(!$eligibleTargets)continue;
 $prefix='special-'.$side.'-'.$kind;
?><details><summary><?=e($kind==='undeath'?'Masters of Undeath':'Plague Ridden')?></summary><div class="stat-grid">
<?php if($kind==='plague'):?><label><?=e(t('Giocatore che ha causato la ferita'))?><select id="<?=$prefix?>-source"><option value=""><?=e(t('Seleziona'))?></option><?php foreach($plagueSources as $pid=>$label):?><option value="<?=$pid?>"><?=e($label)?></option><?php endforeach ?></select></label><?php endif ?>
<label><?=e(t('Giocatore avversario morto'))?><select id="<?=$prefix?>-target"><option value=""><?=e(t('Seleziona'))?></option><?php foreach($eligibleTargets as $pid=>$label):?><option value="<?=$pid?>"><?=e($label)?></option><?php endforeach ?></select></label>
<label><?=e(t('Nuovo Lineman'))?><select id="<?=$prefix?>-position"><?php foreach($linemen as $ix=>$label):?><option value="<?=$ix?>"><?=e($label)?></option><?php endforeach ?></select></label></div>
<button type="button" class="quiet" data-special-recruit="<?=$side?>" data-special-kind="<?=$kind?>"><?=e(t('Aggiungi alle riserve'))?></button></details>
<?php endforeach;endif ?></div><?php endforeach ?>
<?php mclose(); ?>
