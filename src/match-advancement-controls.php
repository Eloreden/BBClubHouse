<?php
// Included once per player from the post-match advancement step.
$advancementSlots=max(0,6-count($p['advances']));
$groups=advancement_skill_groups($p,$r);
if($p['pending'] && $p['pending']['type']==='random'){
 $unfiltered=$p;$unfiltered['pending']=null;$laterGroups=advancement_skill_groups($unfiltered,$r);
}else $laterGroups=$groups;
$position=$r['positions'][(int)$p['position']];
$sppPrefix=$side.'_p'.$pid;
$brutes=str_contains($r['special'],"Brawlin' Brutes");
$tdSpp=$brutes?2:3;$casSpp=$brutes?3:2;
$completionSpp=in_array(10,$report['snapshot'][$side]['inducements']['items']['prayers']['rolls']??[],true)?2:1;
$mvpFace=(int)($d[$side.'_mvp_d6']??0);
$mvpPlayer=match_mvp_mode($d,$side)==='direct'?($d[$side.'_mvp_player']??''):($d[$side.'_mvp_'.$mvpFace]??'');
$mvpSpp=(string)$mvpPlayer===(string)$pid?4:0;
$currentSpp=(int)$p['spp']+(int)($d[$sppPrefix.'_td']??0)*$tdSpp+(int)($d[$sppPrefix.'_cas']??0)*$casSpp
 +(int)($d[$sppPrefix.'_completions']??0)*$completionSpp+(int)($d[$sppPrefix.'_throws']??0)
 +(int)($d[$sppPrefix.'_interceptions']??0)*2+(int)($d[$sppPrefix.'_landings']??0)
 +(int)($d[$sppPrefix.'_prayer_spp']??0)+$mvpSpp;
?>
<details class="match-player match-advancement-player" data-advance-player="<?=$sppPrefix?>" data-spp-base="<?=(int)$p['spp']?>" data-spp-id="<?=(int)$pid?>" data-spp-td="<?=$tdSpp?>" data-spp-cas="<?=$casSpp?>" data-spp-completion="<?=$completionSpp?>">
 <summary>#<?=(int)$p['number']?> <?=e($p['name'])?> · <span data-current-spp><?=$currentSpp?></span> SPP</summary>
 <?php if($advancementSlots===0):?><p><?=e(t('Numero massimo di avanzamenti raggiunto.'))?></p><?php else:?>
 <p class="muted"><?=e(t('Gli SPP guadagnati nel referto sono disponibili ora. Puoi conservarli, salvo quando bastano per un aumento di caratteristica: in quel caso devi scegliere un avanzamento.'))?></p>
 <?php for($slot=1;$slot<=$advancementSlots;$slot++):
  $prefix=$side.'_p'.$pid.'_advance_'.$slot.'_';
  $hasPending=$slot===1 && $p['pending']!==null;
  $type=(string)($d[$prefix.'type']??($hasPending?'pending':'none'));
  $hidden=$slot>1 && $type==='none';
  $costs=[[3,6,10,14],[4,8,12,16],[6,12,16,20],[8,16,20,24],[10,20,24,28],[15,30,34,38]][count($p['advances'])+$slot-1]??null;
  $skillGroups=$slot===1?$groups:$laterGroups;
 ?>
 <div class="match-advance-row" data-advance-row data-prefix="<?=$prefix?>" <?php if($hasPending && $p['pending']['type']==='random'):?>data-pending-options="<?=e(json_encode($p['pending']['options'],JSON_THROW_ON_ERROR))?>"<?php elseif($hasPending):?>data-pending-die="<?=(int)$p['pending']['roll']?>"<?php endif ?> <?=$hidden?'hidden':''?>><fieldset <?=$hidden?'disabled':''?>>
  <h4><?=e(t('Avanzamento {number}',['number'=>$slot]))?></h4>
  <?php if($costs):?><p class="muted"><?=e(t('Primaria casuale: {random} SPP · Primaria scelta: {primary} SPP · Secondaria scelta: {secondary} SPP · Caratteristica: {stat} SPP',['random'=>$costs[0],'primary'=>$costs[1],'secondary'=>$costs[2],'stat'=>$costs[3]]))?></p><?php endif ?>
  <label><?=e(t('Tipo di avanzamento'))?><select name="<?=$prefix?>type" data-advance-type><?php foreach($hasPending?['pending'=>t('Completa il tiro precedente')]:['none'=>t('Conserva gli SPP'),'selected'=>t('Scegli abilità'),'random'=>t('Abilità primaria casuale'),'stat'=>t('Aumento di caratteristica')] as $value=>$label):?><option value="<?=$value?>" <?=$type===$value?'selected':''?>><?=e($label)?></option><?php endforeach ?></select></label>
  <div data-advance-show="skill"><label><?=e(t('Abilità'))?><select name="<?=$prefix?>skill" data-advance-skill><option value=""><?=e(t('Seleziona abilità'))?></option><?php foreach($skillGroups as $group=>$skills):if(!$skills)continue;?><optgroup label="<?=e(t($group==='primary'?'Primarie':'Secondarie'))?>"><?php foreach($skills as $skill):?><option value="<?=e($skill)?>" <?=($d[$prefix.'skill']??'')===$skill?'selected':''?>><?=e($skill)?></option><?php endforeach ?></optgroup><?php endforeach ?></select></label></div>
  <div data-advance-show="category"><label><?=e(t('Categoria primaria per abilità casuali'))?><select name="<?=$prefix?>category"><?php foreach(str_split($position['primary']) as $category):?><option value="<?=e($category)?>" <?=($d[$prefix.'category']??'')===$category?'selected':''?>><?=e(['A'=>t('Agilità'),'D'=>t('Subdole'),'G'=>t('Generali'),'M'=>t('Mutazioni'),'P'=>t('Passaggio'),'S'=>t('Forza')][$category]??$category)?> (<?=e($category)?>)</option><?php endforeach ?></select></label></div>
  <div class="stat-grid" data-advance-show="random-dice"><?php foreach([1,2] as $attempt):foreach([1,2] as $die):$key=$prefix.'d6_'.$attempt.'_'.$die;?><label><?=e(t('Abilità {attempt} · D6 {die}',['attempt'=>$attempt,'die'=>$die]))?><input type="number" name="<?=$key?>" min="1" max="6" value="<?=e($d[$key]??'')?>"></label><?php endforeach;endforeach ?></div>
  <div data-advance-show="stat-die"><?php mn($prefix.'d8','Risultato D8',1,8,'',false);?></div>
  <div data-advance-show="stat-choice"><label><?=e(t('Caratteristica'))?><select name="<?=$prefix?>stat"><option value=""><?=e(t('Oppure scegli un’abilità'))?></option><?php foreach(['ma','st','ag','pa','av'] as $stat):?><option value="<?=$stat?>" <?=($d[$prefix.'stat']??'')===$stat?'selected':''?>><?=strtoupper($stat)?></option><?php endforeach ?></select></label></div>
  <?php if($hasPending):?><p class="muted"><?=e($p['pending']['type']==='random'?t('Abilità estratte: {skills}',['skills'=>implode(' / ',$p['pending']['options'])]):t('Risultato D8 già registrato: {die}',['die'=>$p['pending']['roll']]))?></p><?php endif ?>
  <output data-advance-result aria-live="polite"></output>
  <button type="button" class="quiet" data-advance-show="roll-button" data-roll="advance_<?=$side?>_<?=$pid?>_<?=$slot?>"><?=e(t('Automatizza questo tiro'))?></button>
 </fieldset></div>
 <?php endfor ?>
 <?php if($advancementSlots>1):?><button type="button" class="quiet" data-add-advance><?=e(t('Aggiungi un avanzamento'))?></button><?php endif ?>
 <?php endif ?>
</details>
