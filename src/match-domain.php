<?php
declare(strict_types=1);
require_once __DIR__.'/team-domain.php';
require_once __DIR__.'/inducement-data.php';

function match_document(mixed $input): array {
 team_assert(is_array($input) && count($input)<=1500,'Referto non valido.');
 foreach($input as $k=>$v)team_assert(is_string($k) && preg_match('/^[a-z0-9_]+$/D',$k)===1 && is_string($v) && mb_strlen($v)<=4000,'Campo del referto non valido.');
 return $input;
}
function match_number(array $d,string $key,int $min,int $max): int {
 $n=filter_var($d[$key]??null,FILTER_VALIDATE_INT);
 team_assert($n!==false && $n>=$min && $n<=$max,t('Completa il campo {field} con un valore da {min} a {max}.',['field'=>$key,'min'=>$min,'max'=>$max]));return $n;
}
function match_weather(int $sum):string {return match($sum){2=>'Caldo soffocante',3=>'Molto soleggiato',11=>'Pioggia battente',12=>'Bufera di neve',default=>'Condizioni perfette'};}
function match_journeymen(array $s,array $r,int $position): array {
 $missing=max(0,11-count(array_filter($s['players'],fn($p)=>$p['status']==='active')));
 if(!$missing)return $s;
 return match_add_journeymen($s,$r,$position,$missing);
}
function match_add_journeymen(array $s,array $r,int $position,int $count,bool $riotous=false):array {
 $pos=$r['positions'][$position]??null;
 team_assert($pos && $pos['limit']===16 && str_contains($pos['keywords'],'Lineman'),'Scegli una posizione Lineman 0–16 per i Journeymen.');
 $used=array_column(live_players($s),'number');
 for($i=0;$i<$count;$i++) {
  $number=1;while(in_array($number,$used,true))$number++;$used[]=$number;$id=$s['next_id']++;
  $s['players'][$id]=['id'=>$id,'number'=>$number,'name'=>$pos['name'].' '.$number.($riotous?' (Esordiente Ribelle)':' (Journeyman)'),'position'=>$position,'status'=>'active','spp'=>0,'ni'=>0,'permanent'=>0,'captain'=>false,'changes'=>array_fill_keys(['ma','st','ag','pa','av'],0),'advances'=>[],'pending'=>null,'journeyman'=>true,'riotous'=>$riotous];
 }
 return $s;
}
function match_special_recruit(array $snapshot,array $rosters,string $side,string $kind,int $source,int $target,int $position):array {
 team_assert(in_array($side,['h','a'],true),'Squadra non valida.');
 $other=$side==='h'?'a':'h';$own=$snapshot[$side]['state']??null;$opponent=$snapshot[$other]['state']??null;
 team_assert(is_array($own) && is_array($opponent),'Inizia prima la partita.');
 $roster=$rosters[$side];$targetPlayer=$opponent['players'][$target]??null;
 team_assert($targetPlayer && $targetPlayer['status']==='active','Scegli un giocatore avversario presente in partita.');
 $targetPosition=$rosters[$other]['positions'][$targetPlayer['position']];$targetStats=player_stats($targetPlayer,$rosters[$other]);
 $targetTraits=player_skills($targetPlayer,$rosters[$other]);
 $events=$snapshot['_special_recruits']??[];
 foreach($events as $event)team_assert(!($event['target_side']===$other && $event['target']===$target),'Questo giocatore è già stato usato per un reclutamento speciale.');
 if($kind==='undeath'){
  team_assert(str_contains($roster['special'],'Masters of Undeath'),'La squadra non ha Masters of Undeath.');
  team_assert($source===0,'Sorgente non valida.');
  foreach($events as $event)team_assert(!($event['side']===$side && $event['kind']==='undeath'),'Masters of Undeath si usa una volta per partita.');
  team_assert(($targetStats['st']??99)<=4 && !in_array('Stunty',$targetTraits,true),'Bersaglio non valido per Masters of Undeath.');
 }elseif($kind==='plague'){
  $sourcePlayer=$own['players'][$source]??null;
  team_assert($sourcePlayer && $sourcePlayer['status']==='active' && in_array('Plague Ridden',player_skills($sourcePlayer,$roster),true),'Scegli un giocatore con Plague Ridden presente in partita.');
  foreach($events as $event)team_assert(!($event['side']===$side && $event['kind']==='plague' && $event['source']===$source),'Plague Ridden si usa una volta per giocatore e partita.');
  team_assert(!str_contains($targetPosition['keywords'],'Big Guy') && !array_intersect(['Decay','Regeneration','Stunty'],$targetTraits),'Bersaglio immune a Plague Ridden.');
 }else team_assert(false,'Tipo di reclutamento speciale non valido.');
 $pos=$roster['positions'][$position]??null;
 team_assert($pos && $pos['limit']===16 && str_contains($pos['keywords'],'Lineman'),'Scegli un Lineman del roster.');
 $used=array_column(live_players($own),'number');$number=1;while(in_array($number,$used,true))$number++;
 team_assert($number<=99,'Nessun numero di maglia disponibile.');
 $id=$own['next_id']++;
 $own['players'][$id]=['id'=>$id,'number'=>$number,'name'=>$pos['name'].' '.$number,'position'=>$position,'status'=>'active','spp'=>0,'ni'=>0,'permanent'=>0,'captain'=>false,'changes'=>array_fill_keys(['ma','st','ag','pa','av'],0),'advances'=>[],'pending'=>null,'special_recruit'=>$kind];
 $snapshot[$side]['state']=$own;
 $snapshot['_special_recruits'][]=['side'=>$side,'kind'=>$kind,'source'=>$source,'target_side'=>$other,'target'=>$target,'player_id'=>$id];
 return $snapshot;
}
function match_validate_special_recruits(array $doc,array $snapshot,array $rosters,?string $onlySide=null):void {
 foreach($snapshot['_special_recruits']??[] as $event){
  if($onlySide!==null && $event['side']!==$onlySide)continue;
  $other=$event['target_side'];$target=$event['target'];$player=$snapshot[$other]['state']['players'][$target]??null;
  team_assert($player!==null,'Bersaglio del reclutamento non presente nel referto.');
  $prefix=$other.'_p'.$target;$count=match_number($doc,$prefix.'_injury_count',0,4);$dead=false;
  for($i=1;$i<=$count;$i++){$injury=match_injury($doc,$prefix,$player,$i);if($injury==='ni')$player['ni']++;if($injury==='dead')$dead=true;}
  team_assert($dead,'Il reclutamento speciale richiede una ferita mortale non annullata sul bersaglio.');
  if($event['kind']==='plague')team_assert(match_number($doc,$event['side'].'_p'.$event['source'].'_cas',0,99)>=1,'Plague Ridden richiede una ferita causata dal giocatore indicato.');
 }
}
function match_inducement_choices(array $d,string $side,array $roster,string $rosterName,array &$state):array {
 $catalog=match_inducement_catalog($roster,$rosterName);$items=[];$cost=0;
 foreach($catalog as $id=>$item){$key=$side.'_ind_'.$id;$raw=$d[$key]??'0';$count=filter_var($raw,FILTER_VALIDATE_INT);
  team_assert($count!==false && $count>=0 && $count<=$item['max'],t('Quantità non valida per {name}.',['name'=>$item['name']]));
  if($count){$items[$id]=['name'=>$item['name'],'count'=>$count,'cost'=>$count*$item['cost']];$cost+=$count*$item['cost'];}
 }
 $prayers=$items['prayers']['count']??0;$prayerRolls=[];
 for($i=1;$i<=$prayers;$i++)$prayerRolls[]=match_number($d,$side.'_prayer_'.$i.'_d16',1,16);
 team_assert(count(array_unique($prayerRolls))===count($prayerRolls),'Le Preghiere per Nuffle devono avere risultati diversi.');
 if($prayerRolls)$items['prayers']['rolls']=$prayerRolls;
 if(isset($items['riotous_rookies'])){
  $count=match_number($d,$side.'_rookies_d3_1',1,3)+match_number($d,$side.'_rookies_d3_2',1,3)+1;
  $state=match_add_journeymen($state,$roster,(int)($d[$side.'_journey']??-1),$count,true);
  $items['riotous_rookies']['players']=$count;
 }
 $mercenaries=[];$used=array_column(live_players($state),'number');$roleCounts=[];
 foreach($state['players'] as $p)if($p['status']==='active' && empty($p['riotous']))$roleCounts[$p['position']]=($roleCounts[$p['position']]??0)+1;
 for($slot=1;$slot<=3;$slot++){
  $prefix=$side.'_merc_'.$slot.'_';$position=(string)($d[$prefix.'position']??'');$skill=(string)($d[$prefix.'skill']??'');
  if($position===''){team_assert($skill==='','Scegli la posizione del Mercenario prima dell’abilità.');continue;}
  team_assert(ctype_digit($position) && isset($roster['positions'][(int)$position]),'Posizione del Mercenario non valida.');
  $pos=$roster['positions'][(int)$position];$roleCounts[(int)$position]=($roleCounts[(int)$position]??0)+1;
  team_assert($roleCounts[(int)$position]<=$pos['limit'],'Troppi giocatori per la posizione del Mercenario.');
  $number=1;while(in_array($number,$used,true))$number++;$used[]=$number;$pid=$state['next_id']++;
  $player=['id'=>$pid,'number'=>$number,'name'=>$pos['name'].' '.$number.' (Mercenario)','position'=>(int)$position,'status'=>'active','spp'=>0,'ni'=>0,'permanent'=>0,'captain'=>false,'changes'=>array_fill_keys(['ma','st','ag','pa','av'],0),'advances'=>[],'pending'=>null,'mercenary'=>true];
  if($skill!==''){
   team_assert(isset(skill_data()[$skill]) && str_contains($pos['primary'],skill_data()[$skill]['category']) && eligible_skill($skill,$player,$roster),'Abilità primaria del Mercenario non valida.');
   $player['advances'][]=['skill'=>$skill,'cost'=>0,'value'=>0];
  }
  $state['players'][$pid]=$player;$price=$pos['cost']+30000+($skill!==''?50000:0);$cost+=$price;
  $mercenaries[]=['id'=>$pid,'name'=>$player['name'],'skill'=>$skill,'cost'=>$price];
 }
 if($mercenaries)$items['mercenaries']=['name'=>'Giocatori Mercenari','count'=>count($mercenaries),'cost'=>array_sum(array_column($mercenaries,'cost')),'players'=>$mercenaries];
 return ['items'=>$items,'cost'=>$cost];
}
function match_prepare(array $d,array $states,array $rosters,array $rosterNames=[]):array {
 $snap=[];
 foreach(['h','a'] as $side){
  $s=$states[$side];team_assert($s['phase']==='ready','Entrambe le squadre devono avere il roster confermato.');
  $r=$rosters[$side];$s=match_journeymen($s,$r,(int)($d[$side.'_journey']??-1));
  $snap[$side]=['state'=>$s,'ctv'=>team_values($s,$r)['ctv'],'factor'=>$s['fans']+match_number($d,$side.'_fans_d3',1,3),'weather'=>match_number($d,$side.'_weather_d6',1,6),'kick'=>match_number($d,$side.'_kick_d6',1,6)];
 }
 team_assert($snap['h']['kick']!==$snap['a']['kick'],'Il tiro per scegliere chi calcia è pari: ritirate e inserite i nuovi risultati.');
 team_assert(in_array($d['kicking']??'',['h','a'],true),'Indica la squadra che calcia.');
 foreach(['h','a'] as $side){
  $other=$side==='h'?'a':'h';$bank=match_number($d,$side.'_spend',0,$states[$side]['treasury']);
  team_assert($bank%5000===0,'Usa multipli di 5.000 gp.');
  $diff=$snap[$side]['ctv']-$snap[$other]['ctv'];
  team_assert($diff!==0 || $bank===0,'Con CTV uguali non si spende tesoreria in incentivi.');
  team_assert($diff>=0 || $bank<=50000,'La squadra con CTV inferiore può aggiungere al massimo 50.000 gp.');
  $petty=$diff<0 ? -$diff+match_number($d,$other.'_spend',0,$states[$other]['treasury']):0;
  $selection=match_inducement_choices($d,$side,$r,$rosterNames[$side]??'',$snap[$side]['state']);
  $stars=$states[$side]['stars']??[];$newStarCost=0;
  foreach([1,2] as $slot){$id=(string)($d[$side.'_star_'.$slot]??'');if($id==='')continue;
   $star=star_data()[$id]??null;
   team_assert($star!==null && isset($rosterNames[$side]) && star_allowed($id,$rosterNames[$side],$rosters[$side]),'Star Player non disponibile per questa squadra.');
   team_assert(!isset($stars[$id]),'Lo Star Player è già presente nella rosa.');
   $stars[$id]=['name'=>$star['name'],'cost'=>$star['cost'],'slots'=>$star['slots']];$newStarCost+=$star['cost'];
  }
  team_assert(count($stars)<=2,'Massimo due Star Player per partita.');
  $starSlots=0;foreach($stars as $star)$starSlots+=(int)$star['slots'];
  team_assert(!isset($selection['items']['bugman']) || !isset($stars['josef_bugman']),'Josef Bugman non può essere sia Staff Tecnico sia Star Player.');
  $regularCount=count(array_filter($snap[$side]['state']['players'],fn($p)=>$p['status']==='active' && empty($p['riotous'])));
  team_assert($regularCount+$starSlots<=16,'Massimo 16 giocatori disponibili, inclusi gli Star Player.');
  $used=$selection['cost']+$newStarCost;
  team_assert($used>=$bank,'La spesa dalla tesoreria deve essere usata negli incentivi.');
  team_assert($used<=$bank+$petty,'Il costo degli incentivi supera il budget disponibile.');
  $selection['cost']=$used;
  foreach([1,2] as $slot){$id=(string)($d[$side.'_star_'.$slot]??'');if($id!=='')$selection['items']['star_'.$slot]=['name'=>$stars[$id]['name'],'count'=>1,'cost'=>$stars[$id]['cost']];}
  $snap[$side]['inducements']=$selection;
  $snap[$side]['stars']=$stars;
  $snap[$side]['petty']=$petty;$snap[$side]['spent']=$bank;$snap[$side]['state']['treasury']-=$bank;
 }
 team_assert(!array_intersect(array_keys($snap['h']['stars']),array_keys($snap['a']['stars'])),'Lo stesso Star Player non può giocare per entrambe le squadre.');
 $snap['weather']=match_weather($snap['h']['weather']+$snap['a']['weather']);$snap['kicking']=$d['kicking'];
 return $snap;
}
function match_casualty_band(int $roll):string {
 if($roll<=8)return 'badly_hurt';
 if($roll<=10)return 'seriously_hurt';
 if($roll<=12)return 'serious_injury';
 if($roll<=14)return 'lasting_injury';
 return 'dead';
}
function match_injury(array $d,string $prefix,array $p,int $index=1):string {
 $suffix=$index===1?'':'_'.$index;
 $rollKey=$prefix.'_injury'.$suffix.'_d16';
 $raw=$d[$rollKey]??'';if($raw==='')return '';
 // New reports store the final table band. Preserve numeric results in older reports.
 if(ctype_digit((string)$raw)){
  $roll=match_number($d,$rollKey,1,16);
  if(($d[$prefix.'_healed'.$suffix]??'')==='1')return '';
  $raw=match_casualty_band($roll+$p['ni']);
 }
 team_assert(in_array($raw,['badly_hurt','seriously_hurt','serious_injury','lasting_injury','dead','regenerated'],true),t('Seleziona un esito valido per la ferita.'));
 return match($raw){
  'badly_hurt','regenerated'=>'',
  'seriously_hurt'=>'mng',
  'serious_injury'=>'ni',
  'lasting_injury'=>[1=>'av',2=>'av',3=>'ma',4=>'pa',5=>'ag',6=>'st'][match_number($d,$prefix.'_injury'.$suffix.'_d6',1,6)],
  'dead'=>'dead',
 };
}
function match_mvp_mode(array $doc,string $side):string {
 $prefix=$side.'_mvp_';
 if(isset($doc[$prefix.'mode']))return $doc[$prefix.'mode'];
 // Older drafts only stored the candidates and the die result.
 foreach(['d6',1,2,3,4,5,6] as $field)if(($doc[$prefix.$field]??'')!=='')return 'dice';
 return 'direct';
}
function match_mvp_candidates(array $doc,string $side,array $active):array {
 $candidates=[];
 for($face=1;$face<=6;$face++){
  $id=match_number($doc,$side.'_mvp_'.$face,1,PHP_INT_MAX);
  team_assert(isset($active[$id]),'I candidati MVP devono aver partecipato alla partita.');
  $candidates[$face]=$id;
 }
 team_assert(count(array_unique($candidates))===6,'Seleziona sei candidati MVP diversi.');
 return $candidates;
}
function match_report_result(array $d,array $snap,array $rosters,?string $onlySide=null):array {
 match_validate_special_recruits($d,$snap,$rosters,$onlySide);
 $result=[];$scores=[];
 foreach(['h','a'] as $side)$scores[$side]=match_number($d,$side.'_score',0,99);
 foreach($onlySide===null?['h','a']:[$onlySide] as $side){
  $s=$snap[$side]['state'];$r=$rosters[$side];$other=$side==='h'?'a':'h';$active=array_filter($s['players'],fn($p)=>$p['status']==='active');
  $mvpMode=match_mvp_mode($d,$side);
  team_assert(in_array($mvpMode,['direct','dice'],true),'Modalità di assegnazione MVP non valida.');
  if($mvpMode==='direct'){
   $mvp=filter_var($d[$side.'_mvp_player']??null,FILTER_VALIDATE_INT);
   team_assert($mvp!==false && isset($active[$mvp]),'Scegli un MVP che ha partecipato alla partita.');
  }else{
   $candidates=match_mvp_candidates($d,$side,$active);
   $mvp=$candidates[match_number($d,$side.'_mvp_d6',1,6)];
  }
  $td=0;$cas=0;$gains=[];$temps=[];
  // Players absent for this match recover; new injuries are applied afterwards.
  foreach($s['players'] as &$p)if($p['status']==='mng')$p['status']='active';unset($p);
  foreach($active as $pid=>$p){
   $prefix=$side.'_p'.$pid;$stats=[];
   foreach(['td','cas','completions','throws','landings','interceptions'] as $field)$stats[$field]=match_number($d,$prefix.'_'.$field,0,99);
   $td+=$stats['td'];$cas+=$stats['cas'];$stats['mvp']=$pid===$mvp?1:0;$stats['player_id']=$pid;
   $s=team_apply($s,$r,'record',$stats,false,true);
   $s['players'][$pid]['spp']+=$stats['landings'];
   $prayers=$snap[$side]['inducements']['items']['prayers']['rolls']??[];
   if(in_array(10,$prayers,true))$s['players'][$pid]['spp']+=$stats['completions'];
   $prayerBonus=match_number($d+[$prefix.'_prayer_spp'=>'0'],$prefix.'_prayer_spp',0,99);
   team_assert($prayerBonus===0 || (bool)array_intersect([11,12,13],$prayers),'SPP extra da Preghiere non disponibili.');
   $s['players'][$pid]['spp']+=$prayerBonus;
   $gains[$pid]=$s['players'][$pid]['spp']-$p['spp'];
   $injuryCount=match_number($d,$prefix.'_injury_count',0,4);
   for($ix=1;$ix<=4;$ix++){
    $dieKey=$prefix.'_injury'.($ix===1?'':'_'.$ix).'_d16';
    if($ix>1 && ($d[$dieKey]??'')!=='' && ($d[$prefix.'_injury'.($ix===2?'':'_'.($ix-1)).'_d16']??'')==='')team_assert(false,'Registra gli infortuni dello stesso giocatore in ordine.');
    team_assert($ix<=$injuryCount || ($d[$dieKey]??'')==='','Il numero di ferite indicate non corrisponde ai tiri inseriti.');
    if($ix<=$injuryCount)team_assert(($d[$dieKey]??'')!=='','Inserisci il risultato di ogni ferita indicata.');
    $injury=match_injury($d,$prefix,$s['players'][$pid],$ix);
    if($injury!=='')$s=team_apply($s,$r,'injury',['player_id'=>$pid,'injury'=>$injury],false,true);
   }
   if(!empty($p['journeyman']) || !empty($p['special_recruit'])){$temps[$pid]=$s['players'][$pid];unset($s['players'][$pid]);}
   if(!empty($p['mercenary']))unset($s['players'][$pid]);
  }
  $starEvents=[];
  foreach($snap[$side]['stars']??[] as $id=>$star){$prefix=$side.'_star_'.$id;$starTd=match_number($d,$prefix.'_td',0,99);$starCas=match_number($d,$prefix.'_cas',0,99);$td+=$starTd;$starEvents[$id]=['td'=>$starTd,'cas'=>$starCas];}
  team_assert($td===$scores[$side],'I touchdown dei giocatori devono corrispondere al risultato della squadra.');
  $liveStall=match_number($d+[$side.'_stall'=>'0'],$side.'_stall',0,1);
  $postStall=match_number($d+[$side.'_stall_post'=>'0'],$side.'_stall_post',0,1);
  $stall=max($liveStall,$postStall);
  $winnings=(int)((($snap['h']['factor']+$snap['a']['factor'])/2+$scores[$side]+(1-$stall))*10000);
  $s['treasury']+=$winnings;
  if($scores[$side]!==$scores[$other]){
   $die=match_number($d,$side.'_fans_post_d6',1,6);
   if($scores[$side]>$scores[$other] && $die>=$s['fans'])$s['fans']=min(7,$s['fans']+1);
   if($scores[$side]<$scores[$other] && $die<$s['fans'])$s['fans']=max(1,$s['fans']-1);
  }
  $result[$side]=['state'=>$s,'score'=>$scores[$side],'cas'=>$cas,'star_events'=>$starEvents,'winnings'=>$winnings,'spp'=>$gains,'mvp'=>$mvp,'journeymen'=>$temps];
 }
 return $result;
}
function match_advance_one(array $state,array $roster,int $pid,string $prefix,array $doc):array {
 $type=(string)($doc[$prefix.'type']??'none');
 team_assert(in_array($type,['none','selected','random','stat','pending'],true),'Tipo di avanzamento non valido.');
 if($type==='none')return $state;
 $player=$state['players'][$pid];$skill=(string)($doc[$prefix.'skill']??'');$stat=(string)($doc[$prefix.'stat']??'');
 if($type==='pending'){
  team_assert($player['pending']!==null,'Nessun avanzamento precedente da completare.');
  return team_apply($state,$roster,'choose_pending',['player_id'=>$pid,'skill'=>$skill,'stat'=>$stat],true,false);
 }
 team_assert($player['pending']===null,'Completa prima l’avanzamento già estratto.');
 if($type==='selected'){
  team_assert($skill!=='' && $stat==='','Scegli un’abilità per l’avanzamento.');
  return team_apply($state,$roster,'advance',['player_id'=>$pid,'skill'=>$skill],true,false);
 }
 if($type==='random'){
  team_assert($skill!=='' && $stat==='','Scegli una delle abilità estratte.');
  $input=['player_id'=>$pid,'category'=>$doc[$prefix.'category']??''];
  foreach([1,2] as $attempt)foreach([1,2] as $die)$input['skill_'.$attempt.'_d6_'.$die]=match_number($doc,$prefix.'d6_'.$attempt.'_'.$die,1,6);
  $state=team_apply($state,$roster,'roll_skill',$input,true,false);
  return team_apply($state,$roster,'choose_pending',['player_id'=>$pid,'skill'=>$skill],true,false);
 }
 team_assert(($skill==='')!==($stat===''),'Scegli una caratteristica consentita o un’abilità alternativa.');
 $state=team_apply($state,$roster,'roll_stat',['player_id'=>$pid,'stat_d8'=>match_number($doc,$prefix.'d8',1,8)],true,false);
 return team_apply($state,$roster,'choose_pending',['player_id'=>$pid,'skill'=>$skill,'stat'=>$stat],true,false);
}
function match_advancement_player_before(array $doc,array $result,array $roster,string $side,int $pid,int $slot):array {
 $state=$result['state'];
 foreach($result['journeymen'] as $id=>$player)$state['players'][$id]=$player;
 team_assert(isset($state['players'][$pid]) && !in_array($state['players'][$pid]['status'],['dead','fired','tr'],true),'Giocatore non disponibile per un avanzamento.');
 for($i=1;$i<$slot;$i++){$prefix=$side.'_p'.$pid.'_advance_'.$i.'_';team_assert(($doc[$prefix.'type']??'none')!=='none','Registra gli avanzamenti dello stesso giocatore in ordine.');$state=match_advance_one($state,$roster,$pid,$prefix,$doc);}
 return $state;
}
function match_advances(array $doc,array $outcome,array $rosters,?string $onlySide=null):array {
 foreach($onlySide===null?['h','a']:[$onlySide] as $side){
  $result=$outcome[$side];$state=$result['state'];$summary=[];
  foreach($result['journeymen'] as $pid=>$player)$state['players'][$pid]=$player;
  foreach($doc as $key=>$value)if(preg_match('/^'.preg_quote($side,'/').'_p([0-9]+)_advance_[1-6]_/D',$key,$found))team_assert(isset($state['players'][(int)$found[1]]),'Giocatore non presente per un avanzamento.');
  foreach($state['players'] as $pid=>$player){
   if(in_array($player['status'],['dead','fired','tr'],true)){for($slot=1;$slot<=6;$slot++)team_assert(($doc[$side.'_p'.$pid.'_advance_'.$slot.'_type']??'none')==='none','Un giocatore non disponibile non può avanzare.');continue;}
   $empty=false;
   for($slot=1;$slot<=6;$slot++){
    $prefix=$side.'_p'.$pid.'_advance_'.$slot.'_';$type=(string)($doc[$prefix.'type']??'none');
    if($type==='none'){$empty=true;continue;}
    team_assert(!$empty,'Registra gli avanzamenti dello stesso giocatore in ordine.');
    $old=$state['players'][$pid];$state=match_advance_one($state,$rosters[$side],(int)$pid,$prefix,$doc);$new=$state['players'][$pid];
    $summary[$pid][]=['name'=>$new['name'],'advance'=>end($new['advances']),'spp_spent'=>$old['spp']-$new['spp'],'value_gained'=>player_value($new,$rosters[$side])-player_value($old,$rosters[$side])];
   }
   $p=$state['players'][$pid];team_assert($p['pending']===null,t('Completa l’avanzamento in corso di {player}.',['player'=>$p['name']]));
   $costs=advancement_costs($p);team_assert(!$costs || $p['spp']<$costs[3],t('{player} deve effettuare un avanzamento prima di proseguire.',['player'=>$p['name']]));
  }
  foreach($result['journeymen'] as $pid=>$player){$result['journeymen'][$pid]=$state['players'][$pid];unset($state['players'][$pid]);}
  $result['state']=$state;$result['advancements']=$summary;$outcome[$side]=$result;
 }
 return $outcome;
}
function match_roster_changes(array $d,string $side,array $result,array $roster):array {
 $state=$result['state'];$changes=['hired'=>[],'fired'=>[],'retired'=>[],'staff'=>[],'journeymen'=>[],'special_recruits'=>[],'spent'=>0];$before=$state['treasury'];
 foreach($d as $key=>$value)if(preg_match('/^'.preg_quote($side,'/').'_retire_([0-9]+)$/D',$key,$found)){
  team_assert(in_array($value,['0','1'],true),'Scelta di ritiro temporaneo non valida.');
  if($value==='1'){$pid=(int)$found[1];team_assert(isset($state['players'][$pid]),'Giocatore non presente nel referto.');$changes['retired'][]=$state['players'][$pid]['name'];$state=team_apply($state,$roster,'injury',['player_id'=>$pid,'injury'=>'tr'],false,true);}
 }
 // The order is significant: purchases precede dismissals and Costly Mistakes.
 for($slot=1;$slot<=16;$slot++){
  $prefix=$side.'_hire_'.$slot.'_';$position=(string)($d[$prefix.'position']??'');
  if($position==='')continue;
  $index=filter_var($position,FILTER_VALIDATE_INT);team_assert($index!==false && isset($roster['positions'][$index]),'Posizione del nuovo giocatore non valida.');
  $number=(string)($d[$prefix.'number']??'');
  if($number===''){$used=array_column(live_players($state),'number');foreach($result['journeymen'] as $pid=>$temp)if(($d[$side.'_journey_keep_'.$pid]??'leave')==='keep')$used[]=$temp['number'];$number=1;while(in_array($number,$used,true))$number++;}
  $name=trim((string)($d[$prefix.'name']??''));if($name==='')$name=$roster['positions'][$index]['name'].' '.$number;
  $state=team_apply($state,$roster,'hire',['position'=>$index,'number'=>$number,'name'=>$name],true,false);
  $changes['hired'][]=$state['players'][$state['next_id']-1]['name'];
 }
 foreach($d as $key=>$value)if(preg_match('/^'.preg_quote($side,'/').'_fire_([0-9]+)$/D',$key,$found)){
  team_assert(in_array($value,['0','1'],true),'Scelta di licenziamento non valida.');
  if($value==='1'){$pid=(int)$found[1];team_assert(isset($result['state']['players'][$pid]),'Giocatore non presente nel referto.');$changes['fired'][]=$state['players'][$pid]['name'];$state=team_apply($state,$roster,'fire',['player_id'=>$pid],true,false);}
 }
 foreach(['rerolls'=>8,'assistants'=>6,'cheerleaders'=>6,'apothecary'=>1] as $kind=>$max){
  $key=$side.'_staff_'.$kind;$target=isset($d[$key])?match_number($d,$key,0,$max):$state[$kind];
  while($state[$kind]<$target)$state=team_apply($state,$roster,'staff',['kind'=>$kind,'delta'=>1],true,false);
  while($state[$kind]>$target)$state=team_apply($state,$roster,'staff',['kind'=>$kind,'delta'=>-1],true,false);
  if($target!==$result['state'][$kind])$changes['staff'][$kind]=$target;
 }
 foreach($result['journeymen'] as $pid=>$player){
  $choice=(string)($d[$side.'_journey_keep_'.$pid]??'leave');team_assert(in_array($choice,['keep','leave'],true),'Scelta del Journeyman non valida.');
  $special=$player['special_recruit']??null;$changeKey=$special?'special_recruits':'journeymen';
  if($choice==='leave'){$changes[$changeKey][$pid]=['name'=>$player['name'],'status'=>'left','kind'=>$special];continue;}
  team_assert($player['status']!=='dead','Un Journeyman morto non può essere ingaggiato.');
  $cost=$special==='undeath'?0:player_value($player,$roster);team_assert($state['treasury']>=$cost,'Tesoreria insufficiente per il giocatore reclutato.');
  $live=live_players($state);team_assert(count($live)+team_star_slots($state)<16,'Massimo 16 giocatori.');
  $pos=$roster['positions'][$player['position']];team_assert(count(array_filter($live,fn($p)=>(int)$p['position']===(int)$player['position']))<$pos['limit'],'Limite della posizione raggiunto.');
  team_assert(!in_array($player['number'],array_column($live,'number'),true),'Numero di maglia già utilizzato.');
  $player['name']=preg_replace('/ \(Journeyman\)$/u','',$player['name']);unset($player['journeyman'],$player['special_recruit']);$state['players'][$pid]=$player;$state['treasury']-=$cost;
  $changes[$changeKey][$pid]=['name'=>$player['name'],'status'=>'hired','cost'=>$cost,'kind'=>$special];
 }
 $changes['spent']=$before-$state['treasury'];$result['state']=$state;$result['roster_changes']=$changes;$result['treasury_before_expenses']=$state['treasury'];return $result;
}
function match_expenses(int $bank,array $d,string $side):array {
 if($bank<100000)return ['treasury'=>$bank,'loss'=>0,'kind'=>'Nessun tiro necessario'];
 $die=match_number($d,$side.'_expenses_d6',1,6);$band=min(6,intdiv($bank,100000));
 $table=[1=>['minor','none','none','none','none','none'],2=>['minor','minor','none','none','none','none'],3=>['major','minor','minor','none','none','none'],4=>['major','major','minor','minor','none','none'],5=>['catastrophe','major','major','minor','minor','none'],6=>['catastrophe','catastrophe','major','major','minor','minor']];
 $kind=$table[$band][$die-1];
 $after=match($kind){'minor'=>max(0,$bank-match_number($d,$side.'_expenses_d3',1,3)*10000),'major'=>(int)(floor(($bank/2)/5000)*5000),'catastrophe'=>(match_number($d,$side.'_safe_d6_1',1,6)+match_number($d,$side.'_safe_d6_2',1,6))*10000,default=>$bank};
 return ['treasury'=>$after,'loss'=>$bank-$after,'kind'=>['none'=>'Crisi evitata','minor'=>'Incidente minore','major'=>'Incidente grave','catastrophe'=>'Catastrofe'][$kind]];
}
function match_star_contracts(array $d,string $side,array $snap,array $state):array {
 $contracts=[];$state['stars']=[];
 foreach($snap[$side]['stars']??[] as $id=>$star){
  $choice=(string)($d[$side.'_star_'.$id.'_decision']??'');
  team_assert(in_array($choice,['keep','leave'],true),'Scegli se riconfermare o lasciare ogni Star Player.');
  $cost=(int)$star['cost'];$status='left';
  if($choice==='keep'){
   if($state['treasury']>=$cost){$state['treasury']-=$cost;$state['stars'][$id]=$star;$status='retained';}
   else $status='insufficient';
  }
  $contracts[$id]=['name'=>$star['name'],'cost'=>$cost,'choice'=>$choice,'status'=>$status];
 }
 return ['state'=>$state,'contracts'=>$contracts];
}
