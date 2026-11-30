<?php
declare(strict_types=1);
require_once __DIR__.'/i18n.php';
function roster_data(): array { static $r; return $r ??= json_decode(file_get_contents(__DIR__.'/roster-data.json'),true,512,JSON_THROW_ON_ERROR); }
function star_data(): array { static $r; return $r ??= json_decode(file_get_contents(__DIR__.'/star-data.json'),true,512,JSON_THROW_ON_ERROR); }
function roster_leagues(): array { static $r; return $r ??= json_decode(file_get_contents(__DIR__.'/roster-leagues.json'),true,512,JSON_THROW_ON_ERROR); }
function star_allowed(string $id,string $rosterName,array $roster): bool {
 $star=star_data()[$id]??null;if(!$star)return false;
 $plays=$star['plays_for'];$leagues=roster_leagues()[$rosterName]??'';
 if(str_starts_with($plays,'Qualsiasi squadra tranne'))return !str_contains($leagues,trim(substr($plays,strlen('Qualsiasi squadra tranne quelle di '))));
 if($plays==='Qualsiasi squadra')return true;
 if(str_starts_with($plays,'Favoured of ')){
  $special=$roster['special'];$favour=substr($plays,strlen('Favoured of '));
  return str_contains($special,$plays) || str_contains($special,'Favoured of (scegliere qualsiasi)') || (str_contains($special,'Favoured of (scegliere tra:') && str_contains($special,$favour));
 }
 $allowed=preg_split('/\s+o\s+|,\s*/u',$plays);
 foreach(preg_split('/\s+o\s+|,\s*/u',$leagues) as $league)if(in_array($league,$allowed,true))return true;
 return false;
}
function team_star_slots(array $state): int { $slots=0;foreach($state['stars']??[] as $star)$slots+=(int)$star['slots'];return $slots; }
function skill_data(): array { static $r; return $r ??= json_decode(file_get_contents(__DIR__.'/skill-data.json'),true,512,JSON_THROW_ON_ERROR); }
function skill_category(string $skill): string {
 static $categories=null;
 if($categories===null){$categories=[];foreach(skill_data() as $name=>$data)$categories[strtolower($name)]=$data['category'];}
 return $categories[strtolower($skill)]??'T';
}
function new_team_state(): array { return ['phase'=>'draft','treasury'=>1000000,'rerolls'=>0,'assistants'=>0,'cheerleaders'=>0,'apothecary'=>0,'fans'=>1,'next_id'=>1,'players'=>[],'stars'=>[]]; }
function team_assert(bool $ok,string $message): void { if (!$ok) throw new DomainException(t($message)); }
function team_int(array $in,string $key,int $min,int $max): int { $n=filter_var($in[$key]??null,FILTER_VALIDATE_INT); team_assert($n!==false && $n>=$min && $n<=$max,'Valore non valido: '.$key); return $n; }
function team_text(array $in,string $key,int $max=80): string { $v=trim((string)($in[$key]??'')); team_assert($v!=='' && mb_strlen($v)<=$max,'Compila correttamente '.$key.'.'); return $v; }
function live_players(array $s): array { return array_filter($s['players'],fn($p)=>!in_array($p['status'],['dead','fired'],true)); }
function player_skills(array $p,array $r): array { $skills=$r['positions'][(int)$p['position']]['skills']; foreach($p['advances'] as $a) if(isset($a['skill'])) $skills[]=$a['skill']; if($p['captain'])$skills[]='Pro'; return array_unique($skills); }
function player_stats(array $p,array $r): array { $stats=$r['positions'][(int)$p['position']]['stats'];foreach($p['changes'] as $key=>$delta) if($stats[$key]!==null)$stats[$key]+=$delta;return $stats; }
function player_value(array $p,array $r): int { return $r['positions'][(int)$p['position']]['cost']+array_sum(array_column($p['advances'],'value')); }
function team_values(array $s,array $r): array {
 $base=$s['rerolls']*$r['reroll']+10000*($s['assistants']+$s['cheerleaders'])+50000*$s['apothecary']; $tv=$base;$ctv=$base;
 foreach(live_players($s) as $p) { $v=player_value($p,$r);if($p['status']!=='tr')$tv+=$v;if($p['status']==='active') { $ctv+=$v;if(str_contains($r['special'],'Low Cost Linemen') && str_contains($r['positions'][(int)$p['position']]['keywords'],'Lineman'))$ctv-=$r['positions'][(int)$p['position']]['cost']; } }
 foreach($s['stars']??[] as $star){$tv+=(int)$star['cost'];$ctv+=(int)$star['cost'];}
 return ['tv'=>$tv,'ctv'=>$ctv];
}
function eligible_skill(string $skill,array $p,array $r): bool {
 $have=player_skills($p,$r); if(in_array($skill,$have,true))return false;
 $pairs=[['Frenzy','Grab'],['Frenzy','Hit and Run'],['Frenzy','Multiple Block'],['Pogo','Leap']];
 foreach($pairs as [$a,$b]) if(($skill===$a && in_array($b,$have,true)) || ($skill===$b && in_array($a,$have,true)))return false;
 foreach(['Bullseye'=>'Throw Team-mate','Strong Arm'=>'Throw Team-mate','Lethal Flight'=>'Right Stuff','Saboteur'=>'Secret Weapon'] as $a=>$b) if($skill===$a && !in_array($b,$have,true))return false;
 if(in_array('Ball & Chain',$have,true) && in_array($skill,['Diving Tackle','Eye Gouge','Frenzy','Grab','Hit and Run','Leap','Multiple Block','On the Ball','Shadowing','Steady Footing'],true))return false;
 if(in_array('No Ball',$have,true) && in_array($skill,['Catch','Diving Catch','Sure Hands','Safe Pair of Hands','Big Hand','Extra Arms','Monstrous Mouth','Fumblerooski','Accurate','Cannoneer','Cloud Burster','Dump-off','Give and Go','Hail Mary Pass','Pass','Punt','Safe Pass'],true))return false;
 return true;
}
function team_apply(array $s,array $r,string $action,array $in,bool $owner,bool $commissioner,bool $beforeCompetition=false): array {
 $draft=$s['phase']==='draft';
 $adminActions=['record','finance','recover','injury'];
 team_assert(in_array($action,$adminActions,true)?$commissioner:$owner,'Non hai i permessi per questa operazione.');
 if(in_array($action,$adminActions,true))team_assert(!$draft,'Conferma prima il roster iniziale.');
 $spend=function(int $cost) use (&$s) { team_assert($s['treasury']>=$cost,'Tesoreria insufficiente.');$s['treasury']-=$cost; };
 if($action==='hire') {
  $id=team_int($in,'position',0,count($r['positions'])-1);$pos=$r['positions'][$id];$players=live_players($s);
  team_assert(count($players)+team_star_slots($s)<16,'Massimo 16 giocatori.');
  team_assert(count(array_filter($players,fn($p)=>(int)$p['position']===$id))<$pos['limit'],'Limite della posizione raggiunto.');
  if($pos['group'])team_assert(count(array_filter($players,fn($p)=>$r['positions'][(int)$p['position']]['group']===$pos['group']))<$r['groups'][$pos['group']],'Limite condiviso dei Big Guy raggiunto.');
  $number=team_int($in,'number',1,99);foreach($players as $p)team_assert($p['number']!==$number,'Numero di maglia già utilizzato.');
  $name=team_text($in,'name');$spend($pos['cost']);$key=$s['next_id']++;
  $s['players'][(string)$key]=['id'=>$key,'number'=>$number,'name'=>$name,'position'=>$id,'status'=>'active','spp'=>0,'ni'=>0,'permanent'=>0,'captain'=>false,'changes'=>array_fill_keys(['ma','st','ag','pa','av'],0),'advances'=>[],'pending'=>null];
 } elseif($action==='staff') {
  $kind=team_text($in,'kind');team_assert(in_array($kind,['rerolls','assistants','cheerleaders','apothecary','fans'],true),'Staff non valido.');
  $delta=team_int($in,'delta',-1,1);team_assert($delta!==0,'Operazione non valida.');
  $max=['rerolls'=>8,'assistants'=>6,'cheerleaders'=>6,'apothecary'=>$r['apothecary']?1:0,'fans'=>3];$min=$kind==='fans'?1:0;
  team_assert($s[$kind]+$delta >=$min && $s[$kind]+$delta<=$max[$kind],'Limite dello staff raggiunto.');
  team_assert($draft || $kind!=='fans','I tifosi cambiano nella registrazione post-partita.');
  team_assert($draft || $kind!=='rerolls' || $delta===1,'I reroll non possono essere rimossi durante la lega.');
  $cost=match($kind){'rerolls'=>$r['reroll']*($draft?1:2),'apothecary'=>50000,'fans'=>5000,default=>10000};
  if($delta===1)$spend($cost);elseif($draft)$s['treasury']+=$cost;
  $s[$kind]+=$delta;
 } elseif($action==='confirm') {
  team_assert($draft,'Roster già confermato.');team_assert(count(live_players($s))>=11,'Servono almeno 11 giocatori per confermare.');$s['phase']='ready';
 } elseif($action==='finance') {
  $delta=team_int($in,'gold',-10000000,10000000);team_assert($delta%5000===0,'Usa multipli di 5.000 gp.');team_assert($s['treasury']+$delta>=0,'La tesoreria non può diventare negativa.');
  $s['treasury']+=$delta;$s['fans']=team_int($in,'fans',1,7);
 } else {
  $id=team_int($in,'player_id',1,PHP_INT_MAX);team_assert(isset($s['players'][$id]),'Giocatore non trovato.');$p=&$s['players'][$id];
  team_assert(!in_array($p['status'],['dead','fired'],true),'Il giocatore non fa più parte della rosa.');
  $pos=$r['positions'][(int)$p['position']];
  if($action==='rename') { $number=team_int($in,'number',1,99);foreach(live_players($s) as $q)team_assert($q['id']===$id || $q['number']!==$number,'Numero già utilizzato.');$p['name']=team_text($in,'name');$p['number']=$number;
  } elseif($action==='fire') {
   team_assert(!$p['captain'] || $draft || (($p['permanent']??0)>0),'Il capitano può essere licenziato solo dopo una riduzione di caratteristica.');
   if(!$draft)team_assert(count(array_filter(live_players($s),fn($q)=>$q['id']!==$id && $q['status']==='active'))>=11,'Il licenziamento lascerebbe meno di 11 giocatori disponibili.');
   if($draft)$s['treasury']+=$pos['cost'];$p['status']='fired';
  } elseif($action==='captain') {
   team_assert(str_contains($r['special'],'Team Captain') && !str_contains($pos['keywords'],'Big Guy'),'Questo giocatore non può essere capitano.');
   $captains=array_filter($s['players'],fn($q)=>$q['captain']);
   team_assert($draft || ($beforeCompetition && count($captains)===0) || (count($captains)>0 && count(array_filter($captains,fn($q)=>$q['status']!=='dead'))===0),'Il capitano si nomina prima della prima competizione o dopo la morte del precedente.');
   foreach($s['players'] as &$q)$q['captain']=false;unset($q);$p['captain']=true;
  } elseif($action==='record') {
   team_assert($p['status']==='active','SPP assegnabili solo a giocatori disponibili.');
   $brutes=str_contains($r['special'],"Brawlin' Brutes");
   $p['spp']+=team_int($in,'td',0,99)*($brutes?2:3)+team_int($in,'cas',0,99)*($brutes?3:2)+team_int($in,'completions',0,99)+team_int($in,'throws',0,99)+team_int($in,'interceptions',0,99)*2+team_int($in,'mvp',0,1)*4;
  } elseif($action==='recover') { team_assert($p['status']==='mng','Solo MNG può rientrare in stagione.');$p['status']='active';
  } elseif($action==='injury') {
   $kind=team_text($in,'injury');team_assert(in_array($kind,['mng','ni','dead','ma','st','ag','pa','av','tr'],true),'Infortunio non valido.');
   if($kind==='dead')$p['status']='dead';elseif($kind==='tr'){team_assert((($p['permanent']??0)>0),'Il ritiro temporaneo richiede un infortunio permanente.');$p['status']='tr';}
   else { $p['status']='mng';if($kind==='ni')$p['ni']++;elseif($kind!=='mng'){ $stats=player_stats($p,$r);$delta=in_array($kind,['ag','pa'],true)?1:-1;$limit=['ma'=>1,'st'=>1,'ag'=>6,'pa'=>6,'av'=>3][$kind];if($stats[$kind]!==null && $stats[$kind]!==$limit){ $p['changes'][$kind]+=$delta; $p['permanent']=($p['permanent']??0)+1; } } }
  } elseif(in_array($action,['advance','roll_skill','roll_stat','choose_pending'],true)) {
   team_assert(!$draft,'Gli avanzamenti sono disponibili dopo la creazione.');team_assert($p['status']!=='tr','Giocatore in ritiro temporaneo.');
   $level=count($p['advances']);team_assert($level<6,'Massimo sei avanzamenti.');
   $prices=advancement_costs($p);
   if($action==='roll_skill' || $action==='roll_stat') {
    team_assert($p['pending']===null,'Completa prima il tiro già effettuato.');
    $cost=$prices[$action==='roll_skill'?0:3];team_assert($p['spp']>=$cost,'SPP insufficienti.');
    if($action==='roll_skill') {
     $cat=team_text($in,'category');team_assert(strlen($cat)===1 && str_contains($pos['primary'],$cat),'Categoria primaria non disponibile.');
     $table=json_decode(file_get_contents(__DIR__.'/skill-roll-table.json'),true,512,JSON_THROW_ON_ERROR);
     $options=[];$dice=[];
     foreach([1,2] as $attempt){
      $first=team_int($in,'skill_'.$attempt.'_d6_1',1,6);$second=team_int($in,'skill_'.$attempt.'_d6_2',1,6);
      $skill=$table[$cat][($first<=3?0:6)+$second-1];
      team_assert(eligible_skill($skill,$p,$r),'Il tiro indica un’abilità già posseduta o incompatibile: ritira al tavolo e aggiorna il risultato.');
      $options[]=$skill;$dice[]=[$first,$second];
     }
     $p['pending']=['type'=>'random','options'=>array_values(array_unique($options)),'dice'=>$dice,'cost'=>$cost];
    } else $p['pending']=['type'=>'stat','roll'=>team_int($in,'stat_d8',1,8),'cost'=>$cost];
    $p['spp']-=$cost;
   } else {
    $skill=trim((string)($in['skill']??''));$stat=trim((string)($in['stat']??''));$pending=$p['pending'];
    if($action==='choose_pending')team_assert($pending!==null,'Nessun tiro da completare.');else team_assert($pending===null,'Completa il tiro pendente.');
    if($stat!=='') {
     team_assert($pending!==null && $pending['type']==='stat','Prima effettua il tiro caratteristica.');
     $allowed=[1=>['av'],2=>['av','pa'],3=>['av','ma','pa'],4=>['av','ma','pa'],5=>['ma','pa'],6=>['ag','ma'],7=>['ag','st'],8=>['ma','st','ag','pa','av']][$pending['roll']];
     team_assert(in_array($stat,$allowed,true),'Caratteristica non consentita dal tiro.');
     $stats=player_stats($p,$r);$max=['ma'=>9,'st'=>8,'ag'=>1,'pa'=>1,'av'=>11][$stat];
     team_assert($stats[$stat]!==null && $stats[$stat]!==$max && count(array_filter($p['advances'],fn($a)=>($a['stat']??'')===$stat))<2,'Limite di caratteristica raggiunto.');
     $p['changes'][$stat]+=in_array($stat,['ag','pa'],true)?-1:1;
     $p['advances'][]=['stat'=>$stat,'cost'=>$pending['cost'],'value'=>['ma'=>20000,'st'=>60000,'ag'=>30000,'pa'=>20000,'av'=>10000][$stat]];
    } else {
     $data=skill_data()[$skill]??null;team_assert($data!==null && eligible_skill($skill,$p,$r),'Abilità già posseduta o incompatibile.');
     $primary=str_contains($pos['primary'],$data['category']);team_assert($primary || str_contains($pos['secondary'],$data['category']),'Categoria non accessibile.');
     if($pending && $pending['type']==='random')team_assert(in_array($skill,$pending['options'],true),'Scegli una delle abilità estratte.');
     $cost=$pending['cost']??$prices[$primary?1:2];
     if(!$pending){team_assert($p['spp']>=$cost,'SPP insufficienti.');$p['spp']-=$cost;}
     $p['advances'][]=['skill'=>$skill,'cost'=>$cost,'value'=>($primary?20000:40000)+($data['elite']?10000:0)];
    }
    $p['pending']=null;
   }
  } else throw new DomainException('Operazione sconosciuta.');
 }
 return $s;
}

function advancement_costs(array $player): ?array {
    return [[3,6,10,14],[4,8,12,16],[6,12,16,20],[8,16,20,24],[10,20,24,28],[15,30,34,38]][count($player['advances'])] ?? null;
}
function advancement_skill_groups(array $player,array $roster): array {
    $position=$roster['positions'][(int)$player['position']];
    $groups=['primary'=>[], 'secondary'=>[]];
    foreach(skill_data() as $skill=>$data) {
        if(!eligible_skill($skill,$player,$roster))continue;
        $group=str_contains($position['primary'],$data['category'])?'primary':(str_contains($position['secondary'],$data['category'])?'secondary':null);
        if($group===null)continue;
        if(($player['pending']['type']??'')==='random' && !in_array($skill,$player['pending']['options'],true))continue;
        $groups[$group][]=$skill;
    }
    foreach($groups as &$names)usort($names,fn($a,$b)=>strcasecmp($b,$a));
    unset($names);
    return $groups;
}
