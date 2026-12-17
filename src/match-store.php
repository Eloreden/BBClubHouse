<?php
require_once __DIR__.'/team-store.php';
require_once __DIR__.'/match-domain.php';
function match_storage_ready():bool {static $ready;return $ready??=(bool)query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='match_reports'")->fetchColumn();}
function match_workflow_ready():bool {static $ready;return $ready??=(int)query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND (table_name='leagues' AND column_name='settlement_mode' OR table_name='match_reports' AND column_name IN ('home_confirmed_at','away_confirmed_at','roll_log'))")->fetchColumn()===4;}
function match_row(int $id):array|false{
 $mode=match_workflow_ready()?'l.settlement_mode':'\'master\' AS settlement_mode';
 return query("SELECT m.*,l.owner_id,l.name AS league_name,$mode,h.name AS home_name,a.name AS away_name,h.user_id AS home_user,a.user_id AS away_user,h.roster AS home_roster,a.roster AS away_roster FROM matches m JOIN leagues l ON l.id=m.league_id JOIN teams h ON h.id=m.home_id JOIN teams a ON a.id=m.away_id WHERE m.id=?",[$id])->fetch();
}
function match_can_edit(array $m,?array $user):bool{return $user && in_array((int)$user['id'],[(int)$m['owner_id'],(int)$m['home_user'],(int)$m['away_user']],true);}
function match_read(int $id):array {
 $row=match_storage_ready()?query('SELECT * FROM match_reports WHERE match_id=?',[$id])->fetch():false;
 if(!$row)return ['phase'=>'scheduled','revision'=>0,'document'=>[],'snapshot'=>[],'outcome'=>[],'roll_log'=>[],'home_confirmed_at'=>null,'away_confirmed_at'=>null];
 foreach(['document','snapshot','outcome','roll_log'] as $key)$row[$key]=isset($row[$key])?json_decode($row[$key],true,512,JSON_THROW_ON_ERROR):[];
 $row['revision']=(int)$row['revision'];return $row;
}
function match_report_casualties(array $report):array {
 $totals=['h'=>['for'=>0,'against'=>0],'a'=>['for'=>0,'against'=>0]];
 foreach(['h','a'] as $side){
  foreach($report['snapshot'][$side]['state']['players']??[] as $id=>$player){
   $prefix=$side.'_p'.$id;
   $totals[$side]['for']+=(int)($report['document'][$prefix.'_cas']??0);
   $totals[$side]['against']+=(int)($report['document'][$prefix.'_injury_count']??0);
  }
  foreach($report['snapshot'][$side]['stars']??[] as $id=>$star)
   $totals[$side]['for']+=(int)($report['document'][$side.'_star_'.$id.'_cas']??0);
 }
 return $totals;
}
function match_report_mode(array $report):string {return $report['snapshot']['_workflow_mode']??'guided';}
function match_team_busy(int $team,int $except=0):array|false {
 if(!match_storage_ready())return false;
 return query("SELECT r.match_id,r.phase FROM match_reports r JOIN matches m ON m.id=r.match_id WHERE (m.home_id=? OR m.away_id=?) AND r.phase IN ('pre','live','post','review') AND m.id<>? LIMIT 1",[$team,$team,$except])->fetch();
}
function match_reserved_stars(int $leagueId,array $excluding=[]):array {
 $reserved=[];
 foreach(query('SELECT e.team_id,t.name,s.state FROM entries e JOIN teams t ON t.id=e.team_id LEFT JOIN team_state s ON s.team_id=e.team_id WHERE e.league_id=?',[$leagueId])->fetchAll() as $row){
  if(in_array((int)$row['team_id'],$excluding,true))continue;
  $state=$row['state']?json_decode($row['state'],true,512,JSON_THROW_ON_ERROR):[];
  foreach($state['stars']??[] as $starId=>$star)$reserved[$starId]=$row['name'];
 }
 return $reserved;
}
function match_save_team(int $id,int $actor,array $state,string $action,int $match):void {
 $before=team_state_read($id);$json=json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 query('INSERT INTO team_state(team_id,revision,state) VALUES (?,1,?) ON DUPLICATE KEY UPDATE state=VALUES(state),revision=revision+1',[$id,$json]);
 query('INSERT INTO team_history(team_id,actor_id,action,note,before_state,after_state) VALUES (?,?,?,?,?,?)',[$id,$actor,$action,t('Partita {id}',['id'=>$match]),json_encode($before,JSON_THROW_ON_ERROR),$json]);
}
function match_field_phase(string $key):string {
 if(preg_match('/^(h|a)_(fans_d3|weather_d6|kick_d6|journey|spend|inducement_total|inducements|star_[12]|ind_[a-z_]+|prayer_[1-3]_d16|rookies_d3_[12]|merc_[1-3]_(position|skill))$/D',$key)||$key==='kicking')return 'pre';
 if(preg_match('/^(h|a)_(score|stall|p[0-9]+_(td|cas|completions|throws|landings|interceptions|prayer_spp)|star_[a-z0-9_]+_(td|cas))$/D',$key)||$key==='live_notes')return 'live';
 if(preg_match('/^(h|a)_p[0-9]+_advance_[1-6]_(?:type|skill|stat|category|d8|d6_[12]_[12])$/D',$key))return 'post';
 if(preg_match('/^(h|a)_(stall_post|fans_post_d6|mvp_(?:[1-6]|d6|mode|player)|expenses_d6|expenses_d3|safe_d6_[12]|star_[a-z0-9_]+_decision|hire_(?:[1-9]|1[0-6])_(?:position|name|number)|fire_[0-9]+|retire_[0-9]+|staff_(?:rerolls|assistants|cheerleaders|apothecary)|journey_keep_[0-9]+|p[0-9]+_(injury_count|injury(?:_[2-4])?_d16|injury(?:_[2-4])?_d6|healed(?:_[2-4])?))$/D',$key)||$key==='post_notes')return 'post';
 throw new DomainException(t('Campo del referto non valido.'));
}
function match_roster_input(string $key):bool {
 return preg_match('/^(h|a)_(?:stall_post$|fans_post_d6|mvp_|hire_|fire_|retire_|staff_|journey_keep_|p[0-9]+_injury|p[0-9]+_healed|p[0-9]+_advance_)/D',$key)===1;
}
function match_roll_values(string $phase,string $step,array $doc,array $report):array {
 $fields=[];
 if($phase==='pre'){
  if(preg_match('/^(prayers|rookies)_([ha])$/D',$step,$parts)){
   $side=$parts[2];
   if($parts[1]==='prayers'){$count=match_number($doc+[$side.'_ind_prayers'=>'0'],$side.'_ind_prayers',1,3);$used=[];for($i=1;$i<=$count;$i++){do{$roll=random_int(1,16);}while(in_array($roll,$used,true));$used[]=$roll;$fields[$side.'_prayer_'.$i.'_d16']=$roll;}}
   else{team_assert(($doc[$side.'_ind_riotous_rookies']??'0')==='1','Seleziona prima gli Esordienti Ribelli.');for($i=1;$i<=2;$i++)$fields[$side.'_rookies_d3_'.$i]=random_int(1,3);}
  }else{
   $max=match($step){'fans'=>3,'weather','kick'=>6,default=>0};team_assert($max>0,'Tiro non disponibile in questa fase.');
   foreach(['h','a'] as $side)$fields[$side.'_'.['fans'=>'fans_d3','weather'=>'weather_d6','kick'=>'kick_d6'][$step]]=random_int(1,$max);
   if($step==='kick')while($fields['h_kick_d6']===$fields['a_kick_d6'])$fields['a_kick_d6']=random_int(1,6);
  }
 }elseif($phase==='post'){
  if($step==='casualties'){
   foreach(['h','a'] as $side)foreach($report['snapshot'][$side]['state']['players'] as $pid=>$p){
    if(!empty($report['snapshot']['_roster_locks'][$side]))continue;
    if($p['status']!=='active')continue;
    $prefix=$side.'_p'.$pid;$count=match_number($doc,$prefix.'_injury_count',0,4);$ni=(int)$p['ni'];
    for($ix=1;$ix<=$count;$ix++){
     $suffix=$ix===1?'':'_'.$ix;$band=match_casualty_band(random_int(1,16)+$ni);
     $fields[$prefix.'_injury'.$suffix.'_d16']=$band;
     if($band==='lasting_injury')$fields[$prefix.'_injury'.$suffix.'_d6']=random_int(1,6);
     if($band==='serious_injury')$ni++;
    }
   }
   team_assert((bool)$fields,'Indica prima quali giocatori hanno subito una ferita.');
  }elseif($step==='mvp' || preg_match('/^mvp_([ha])$/D',$step,$mvpStep)){
   $sides=$step==='mvp'?['h','a']:[$mvpStep[1]];
   foreach($sides as $side){
    $prefix=$side.'_mvp_';
    $alreadyRolled=isset($report['roll_log']['mvp']['values'][$prefix.'d6']) || isset($report['roll_log']['mvp_'.$side]);
    $locked=!empty($report['snapshot']['_roster_locks'][$side]);
    $dice=match_mvp_mode($doc,$side)==='dice';
    if($step==='mvp' && ($alreadyRolled || $locked || !$dice))continue;
    team_assert(!$alreadyRolled,'Questo tiro è già stato automatizzato.');
    team_assert(!$locked,'Le scelte di rosa e i risultati precedenti sono già confermati.');
    team_assert($dice,'Seleziona il sorteggio MVP per usare il D6.');
    $active=array_filter($report['snapshot'][$side]['state']['players'],fn($p)=>$p['status']==='active');
    $candidates=match_mvp_candidates($doc,$side,$active);
    foreach($candidates as $face=>$id)$fields[$prefix.$face]=$id;
    $fields[$prefix.'mode']='dice';
    $fields[$prefix.'d6']=random_int(1,6);
   }
   team_assert((bool)$fields,'Seleziona il sorteggio MVP per usare il D6.');
  }else{
   $suffix=match($step){'fans_post'=>'fans_post_d6','expenses'=>'expenses_d6',default=>''};team_assert($suffix!=='','Tiro non disponibile in questa fase.');
   foreach(['h','a'] as $side){
    if($step!=='expenses' && !empty($report['snapshot']['_roster_locks'][$side]))continue;
    if($step==='expenses' && isset($report['snapshot']['_roster_banks'][$side]) && $report['snapshot']['_roster_banks'][$side]<100000)continue;
    $fields[$side.'_'.$suffix]=random_int(1,6);
    if($step==='expenses'){$fields[$side.'_expenses_d3']=random_int(1,3);$fields[$side.'_safe_d6_1']=random_int(1,6);$fields[$side.'_safe_d6_2']=random_int(1,6);}
   }
   if($step==='expenses')team_assert((bool)$fields,t('Nessun tiro necessario'));
  }
 }else throw new DomainException(t('Tiro non disponibile in questa fase.'));
 return array_map('strval',$fields);
}
function match_calculate_outcome(array $doc,array $snapshot,array $rosters):array {
 $outcome=match_report_result($doc,$snapshot,$rosters);
 $outcome=match_advances($doc,$outcome,$rosters);
 foreach(['h','a'] as $side){
  $outcome[$side]=match_roster_changes($doc,$side,$outcome[$side],$rosters[$side]);
  $expense=match_expenses($outcome[$side]['state']['treasury'],$doc,$side);
  $outcome[$side]['expenses']=$expense;$outcome[$side]['state']['treasury']=$expense['treasury'];
  $contracts=match_star_contracts($doc,$side,$snapshot,$outcome[$side]['state']);
  $outcome[$side]['state']=$contracts['state'];$outcome[$side]['star_contracts']=$contracts['contracts'];
 }
 return $outcome;
}
function match_roster_outcome_side(array $doc,array $snapshot,array $rosters,string $side):array {
 $outcome=match_report_result($doc,$snapshot,$rosters,$side);
 $outcome=match_advances($doc,$outcome,$rosters,$side);
 return match_roster_changes($doc,$side,$outcome[$side],$rosters[$side]);
}
function match_calculate_side(array $doc,array $snapshot,array $rosters,string $side):array {
 $result=match_roster_outcome_side($doc,$snapshot,$rosters,$side);
 $expense=match_expenses($result['state']['treasury'],$doc,$side);
 $result['state']['treasury']=$expense['treasury'];
 $contracts=match_star_contracts($doc,$side,$snapshot,$result['state']);
 $result['state']=$contracts['state'];$result['expenses']=$expense;$result['star_contracts']=$contracts['contracts'];
 return $result;
}
function match_roll_advancement(array $doc,array $report,array $rosters,string $side,int $pid,int $slot):array {
 $prefix=$side.'_p'.$pid.'_advance_'.$slot.'_';$type=(string)($doc[$prefix.'type']??'');
 team_assert(in_array($type,['random','stat'],true),'Scegli prima il tipo di avanzamento da tirare.');
 $result=match_report_result($doc,$report['snapshot'],$rosters,$side);
 $state=match_advancement_player_before($doc,$result[$side],$rosters[$side],$side,$pid,$slot);$player=$state['players'][$pid];
 team_assert($player['pending']===null,'Completa prima l’avanzamento già estratto.');
 $costs=advancement_costs($player);team_assert($costs && $player['spp']>=$costs[$type==='random'?0:3],'SPP insufficienti per questo tiro.');
 $values=[$prefix.'type'=>$type];
 if($type==='stat'){$values[$prefix.'d8']=(string)random_int(1,8);return $values;}
 $category=(string)($doc[$prefix.'category']??'');$position=$rosters[$side]['positions'][$player['position']];
 team_assert(strlen($category)===1 && str_contains($position['primary'],$category),'Categoria primaria non disponibile.');
 $table=json_decode(file_get_contents(__DIR__.'/skill-roll-table.json'),true,512,JSON_THROW_ON_ERROR);
 $valid=array_filter($table[$category]??[],fn($skill)=>eligible_skill($skill,$player,$rosters[$side]));team_assert((bool)$valid,'Nessuna abilità casuale disponibile in questa categoria.');
 $values[$prefix.'category']=$category;
 for($attempt=1;$attempt<=2;$attempt++){
  do{$first=random_int(1,6);$second=random_int(1,6);$skill=$table[$category][($first<=3?0:6)+$second-1];}while(!eligible_skill($skill,$player,$rosters[$side]));
  $values[$prefix.'d6_'.$attempt.'_1']=(string)$first;$values[$prefix.'d6_'.$attempt.'_2']=(string)$second;
 }
 return $values;
}
function match_invalid_auto_advance(array $doc,array $snapshot,array $rosters,array $rollLog,?string $onlySide=null):array|false {
 $steps=[];
 foreach($rollLog as $step=>$roll)if(preg_match('/^advance_([ha])_([0-9]+)_([1-6])$/D',$step,$parts) && ($onlySide===null || $parts[1]===$onlySide) && ($doc[$parts[1].'_p'.$parts[2].'_advance_'.$parts[3].'_type']??'')==='random')$steps[]=[$parts[1],(int)$parts[2],(int)$parts[3],$step];
 usort($steps,fn($a,$b)=>[$a[0],$a[1],$a[2]]<=>[$b[0],$b[1],$b[2]]);
 $results=[];$table=json_decode(file_get_contents(__DIR__.'/skill-roll-table.json'),true,512,JSON_THROW_ON_ERROR);
 foreach($steps as [$side,$pid,$slot,$step]){
  $results[$side]??=match_report_result($doc,$snapshot,$rosters,$side);
  $state=match_advancement_player_before($doc,$results[$side][$side],$rosters[$side],$side,$pid,$slot);
  $player=$state['players'][$pid];$prefix=$side.'_p'.$pid.'_advance_'.$slot.'_';$category=(string)($doc[$prefix.'category']??'');
  team_assert(isset($table[$category]),'Categoria primaria non disponibile.');
  $invalid=[];$options=[];
  foreach([1,2] as $attempt){
   $first=match_number($doc,$prefix.'d6_'.$attempt.'_1',1,6);$second=match_number($doc,$prefix.'d6_'.$attempt.'_2',1,6);
   $skill=$table[$category][($first<=3?0:6)+$second-1];$options[]=$skill;
   if(!eligible_skill($skill,$player,$rosters[$side]))$invalid[]=['attempt'=>$attempt,'skill'=>$skill];
  }
  if($invalid)return ['side'=>$side,'pid'=>$pid,'slot'=>$slot,'step'=>$step,'player'=>$player['name'],'prefix'=>$prefix,'category'=>$category,'invalid'=>$invalid,'options'=>$options,'state'=>$state];
 }
 return false;
}
function match_repair_auto_advance(array &$doc,array &$report,array $rosters,int $actor,string $side):array|false {
 $issue=match_invalid_auto_advance($doc,$report['snapshot'],$rosters,$report['roll_log'],$side);
 if(!$issue)return false;
 $side=$issue['side'];$player=$issue['state']['players'][$issue['pid']];$table=json_decode(file_get_contents(__DIR__.'/skill-roll-table.json'),true,512,JSON_THROW_ON_ERROR);
 $valid=array_filter($table[$issue['category']],fn($skill)=>eligible_skill($skill,$player,$rosters[$side]));
 team_assert((bool)$valid,'Nessuna abilità casuale disponibile in questa categoria.');
 $before=[];$after=[];
 foreach($issue['invalid'] as $invalid){
  $attempt=$invalid['attempt'];$firstKey=$issue['prefix'].'d6_'.$attempt.'_1';$secondKey=$issue['prefix'].'d6_'.$attempt.'_2';
  $before[$firstKey]=$doc[$firstKey];$before[$secondKey]=$doc[$secondKey];
  do{$first=random_int(1,6);$second=random_int(1,6);$skill=$table[$issue['category']][($first<=3?0:6)+$second-1];}while(!eligible_skill($skill,$player,$rosters[$side]));
  $doc[$firstKey]=(string)$first;$doc[$secondKey]=(string)$second;
  $after[$firstKey]=$doc[$firstKey];$after[$secondKey]=$doc[$secondKey];
  $report['roll_log'][$issue['step']]['values'][$firstKey]=$doc[$firstKey];
  $report['roll_log'][$issue['step']]['values'][$secondKey]=$doc[$secondKey];
 }
 $options=[];foreach([1,2] as $attempt){$a=(int)$doc[$issue['prefix'].'d6_'.$attempt.'_1'];$b=(int)$doc[$issue['prefix'].'d6_'.$attempt.'_2'];$options[]=$table[$issue['category']][($a<=3?0:6)+$b-1];}
 $chosen=(string)($doc[$issue['prefix'].'skill']??'');
 if($chosen!=='' && (!in_array($chosen,$options,true) || !eligible_skill($chosen,$player,$rosters[$side])))$doc[$issue['prefix'].'skill']='';
 $report['roll_log'][$issue['step']]['repairs'][]=['actor'=>$actor,'at'=>time(),'before'=>$before,'after'=>$after];
 return $issue;
}
function match_settle(array $m,array &$report,array $doc,array $rosters,int $actor,int $id):void {
 $outcome=match_calculate_outcome($doc,$report['snapshot'],$rosters);
 foreach(['h'=>'home_id','a'=>'away_id'] as $side=>$column){
  match_save_team((int)$m[$column],$actor,$outcome[$side]['state'],'match_settle',$id);
 }
 query('INSERT INTO result_log(match_id,actor_id,old_home,old_away,new_home,new_away) VALUES (?,?,NULL,NULL,?,?)',[$id,$actor,$outcome['h']['score'],$outcome['a']['score']]);
 query('UPDATE matches SET home_score=?,away_score=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$outcome['h']['score'],$outcome['a']['score'],$id]);
 $outcome['settlement']='automatic';$report['outcome']=$outcome;$report['phase']='closed';
}
function match_mutate(int $id,array $user,array $input):array {
 global $db;
 team_assert(match_storage_ready() && match_workflow_ready() && team_storage_ready(),'Aggiornamento database necessario per la gestione delle partite.');
 $m=match_row($id);team_assert($m && match_can_edit($m,$user),'Non puoi modificare questa partita.');
 $db->beginTransaction();
 try {
  query('SELECT id FROM leagues WHERE id=? FOR UPDATE',[$m['league_id']])->fetch();
  $ids=[(int)$m['home_id'],(int)$m['away_id']];sort($ids);
  foreach($ids as $team)query('SELECT id FROM teams WHERE id=? FOR UPDATE',[$team])->fetch();
  query('SELECT id FROM matches WHERE id=? FOR UPDATE',[$id])->fetch();
  $m=match_row($id);team_assert((bool)$m,'Partita non più disponibile. Ricarica il calendario.');
  $report=match_read($id);$phase=$report['phase'];
  team_assert($phase!=='closed','Il referto è già definitivo.');
  team_assert(!($phase==='scheduled' && $m['home_score']!==null),'Risultato già registrato: il vecchio referto resta in sola lettura.');
  if(($input['revision']??-1)!==$report['revision'])throw new DomainException(t('Referto modificato da un altro dispositivo. La tua bozza è conservata: confrontala con la versione sul server.'),409);
  $action=$input['action']??'save';team_assert(in_array($action,['save','begin','start','special_recruit','finish_live','lock_roster','roll','repair_advance_roll','confirm','master_confirm','reopen','automate_assignment','reset'],true),'Operazione non valida.');
  $mode=match_report_mode($report);$isMaster=(int)$user['id']===(int)$m['owner_id'];
  if($phase!=='scheduled' && $mode==='posthumous')team_assert($isMaster,'Il referto postumo può essere compilato solo dal master della lega.');
  if($action==='reset'){
   team_assert($isMaster || ($mode!=='posthumous' && in_array($phase,['pre','live','post'],true) && !$report['home_confirmed_at'] && !$report['away_confirmed_at']),'Il referto può essere azzerato da un allenatore solo prima delle conferme; dopo serve il master della lega.');
   team_assert(in_array($phase,['pre','live','post','review'],true),'Non c’è un referto da azzerare.');
   team_assert($m['home_score']===null && $m['away_score']===null && !query('SELECT 1 FROM result_log WHERE match_id=? LIMIT 1',[$id])->fetchColumn(),'Un risultato già registrato non può essere azzerato dal referto.');
   if($phase!=='pre')foreach(['h'=>'home_id','a'=>'away_id'] as $side=>$column){
    team_assert(isset($report['snapshot'][$side]['spent']),'Spese iniziali del referto mancanti: impossibile ripristinare la tesoreria automaticamente.');
    $spent=(int)$report['snapshot'][$side]['spent'];team_assert($spent>=0,'Spese iniziali del referto non valide.');
    if($spent>0){$state=team_state_read((int)$m[$column]);$state['treasury']+=$spent;match_save_team((int)$m[$column],(int)$user['id'],$state,'match_reset',$id);}
   }
   query("UPDATE match_reports SET phase='scheduled',revision=revision+1,document='{}',snapshot='{}',outcome='{}',roll_log='{}',home_confirmed_at=NULL,away_confirmed_at=NULL,updated_by=? WHERE match_id=?",[$user['id'],$id]);
   $report=match_read($id);$db->commit();return $report;
  }
  $new=match_document($input['document']??[]);$doc=$report['document'];
  foreach($new as $key=>$value){
   $fieldPhase=match_field_phase($key);
   if($phase!=='post' && preg_match('/^(h|a)_(?:hire_|fire_|retire_|staff_|journey_keep_|p[0-9]+_advance_)/D',$key))team_assert(($doc[$key]??'')===$value,'Le scelte di rosa si compilano nel post-partita.');
   if($phase==='post' && preg_match('/^(h|a)_(?:expenses_d[36]|safe_d6_[12]|star_[a-z0-9_]+_decision)$/D',$key,$postSide) && ($doc[$key]??'')!==$value){
    team_assert(!empty($report['snapshot']['_roster_locks'][$postSide[1]]),'Conferma prima le scelte di rosa post-partita.');
    team_assert($isMaster || (int)$user['id']===(int)$m[$postSide[1]==='h'?'home_user':'away_user'],t('Le scelte di rosa spettano al relativo allenatore.'));
    team_assert(!$report[$postSide[1]==='h'?'home_confirmed_at':'away_confirmed_at'],t('Hai già confermato il referto.'));
   }
   if(preg_match('/^(h|a)_(?:hire_|fire_|retire_|staff_|journey_keep_|p[0-9]+_advance_)/D',$key,$rosterSide) && ($doc[$key]??'')!==$value)team_assert($isMaster || (int)$user['id']===(int)$m[$rosterSide[1]==='h'?'home_user':'away_user'],'Le scelte di rosa spettano al relativo allenatore.');
   if(match_roster_input($key) && !empty($report['snapshot']['_roster_locks'][$key[0]]))team_assert(($doc[$key]??'')===$value,'Le scelte di rosa e i risultati precedenti sono già confermati.');
   if(preg_match('/^([ha])_mvp_mode$/D',$key,$mvpSide) && isset($report['roll_log']['mvp']['values'][$mvpSide[1].'_mvp_d6'])){
    team_assert($value==='dice','Un tiro già automatizzato non può essere modificato.');
   }
   if(preg_match('/^(h|a)_star_([a-z0-9_]+)_decision$/D',$key,$starSide)){
    team_assert(isset($report['snapshot'][$starSide[1]]['stars'][$starSide[2]]),'Star Player non presente in questa partita.');
    if(($doc[$key]??'')!==$value)team_assert((int)$user['id']===(int)$m[$starSide[1]==='h'?'home_user':'away_user'] || (int)$user['id']===(int)$m['owner_id'],'La scelta dello Star Player spetta al suo allenatore.');
   }
   $fieldEditable=$fieldPhase===$phase || ($mode==='free' && in_array($phase,['pre','live','post'],true) && array_search($fieldPhase,['pre','live','post'],true)>=array_search($phase,['pre','live','post'],true));
   if(!$fieldEditable)team_assert(($doc[$key]??'')===$value,'Una fase già completata non può essere modificata.');
   foreach($report['roll_log'] as $roll)if(array_key_exists($key,$roll['values']??[]))team_assert(($doc[$key]??'')===$value,'Un tiro già automatizzato non può essere modificato.');
  }
  $doc=array_replace($doc,$new);
  if($phase==='post' && $doc!==$report['document'])foreach($new as $key=>$value)if(($report['document'][$key]??'')!==$value && preg_match('/^(h|a)_/D',$key,$changedSide)){
   $report[$changedSide[1]==='h'?'home_confirmed_at':'away_confirmed_at']=null;
  }
  $rosters=['h'=>roster_data()[$m['home_roster']],'a'=>roster_data()[$m['away_roster']]];
  $states=['h'=>team_state_read((int)$m['home_id']),'a'=>team_state_read((int)$m['away_id'])];
  if($phase==='post' && $action!=='repair_advance_roll')foreach($new as $key=>$value){
   if(($report['document'][$key]??'')===$value || !preg_match('/^([ha])_p([0-9]+)_advance_([1-6])_/D',$key,$changedAdvance))continue;
   [$whole,$side,$pid,$slot]=$changedAdvance;
   $hasLaterRoll=false;
   for($later=(int)$slot+1;$later<=6;$later++)if(isset($report['roll_log']['advance_'.$side.'_'.$pid.'_'.$later]) && ($doc[$side.'_p'.$pid.'_advance_'.$later.'_type']??'')==='random'){$hasLaterRoll=true;break;}
   if(!$hasLaterRoll)continue;
   try{$invalid=match_invalid_auto_advance($doc,$report['snapshot'],$rosters,$report['roll_log'],$side);}
   catch(DomainException){throw new DomainException(t('Completa l’avanzamento precedente prima di modificare un tiro automatico successivo.'),460);}
   if($invalid)throw new DomainException(t('Tiro automatico non valido per {player}, avanzamento {number}: {skill}. Riparalo nella sezione Avanzamenti.',['player'=>$invalid['player'],'number'=>$invalid['slot'],'skill'=>$invalid['invalid'][0]['skill']]),460);
  }
  if(in_array($action,['begin','start'],true))foreach(['h'=>'home_id','a'=>'away_id'] as $side=>$column){
   $revision=(int)query('SELECT revision FROM team_state WHERE team_id=?',[$m[$column]])->fetchColumn();
   team_assert(($input['team_revisions'][$side]??-1)===$revision,'La rosa o la tesoreria sono cambiate. Ricarica la pagina e ricontrolla i dati prima di confermare.');
  }
  if($action==='begin'){
   team_assert($phase==='scheduled','La partita è già aperta.');
   $mode=(string)($input['mode']??'guided');team_assert(in_array($mode,['guided','free','posthumous'],true),'Modalità del referto non valida.');
   if($mode==='posthumous')team_assert($isMaster,'Solo il master può aprire un referto postumo.');
   foreach($ids as $team)team_assert(!match_team_busy($team,$id),'Una squadra ha già una partita da completare.');
   foreach($states as $state)team_assert($state['phase']==='ready','Entrambe le squadre devono avere il roster confermato.');
   $report['snapshot']['_workflow_mode']=$mode;$report['phase']='pre';
  }elseif($action==='start'){
   team_assert($phase==='pre','La pre-partita è già conclusa.');
   $snapshot=match_prepare($doc,$states,$rosters,['h'=>$m['home_roster'],'a'=>$m['away_roster']]);
   $reserved=match_reserved_stars((int)$m['league_id'],[(int)$m['home_id'],(int)$m['away_id']]);
   foreach(['h','a'] as $side)foreach($snapshot[$side]['stars'] as $starId=>$star)team_assert(!isset($reserved[$starId]),t('Lo Star Player {name} è già sotto contratto con {team}.',['name'=>$star['name'],'team'=>$reserved[$starId]??'']));
   $report['snapshot']=array_merge($report['snapshot'],$snapshot);
   foreach(['h'=>'home_id','a'=>'away_id'] as $side=>$column){$s=$states[$side];$s['treasury']-=$report['snapshot'][$side]['spent'];match_save_team((int)$m[$column],(int)$user['id'],$s,'match_start',$id);}
   $report['phase']='live';
  }elseif($action==='special_recruit'){
   team_assert($phase==='live','Il reclutamento speciale si registra durante la partita.');
   $side=(string)($input['side']??'');team_assert(in_array($side,['h','a'],true),'Squadra non valida.');
   team_assert($isMaster || (int)$user['id']===(int)$m[$side==='h'?'home_user':'away_user'],'Il reclutamento spetta al relativo allenatore.');
   $kind=(string)($input['kind']??'');$source=filter_var($input['source']??null,FILTER_VALIDATE_INT);$target=filter_var($input['target']??null,FILTER_VALIDATE_INT);$position=filter_var($input['position']??null,FILTER_VALIDATE_INT);
   team_assert($source!==false && $target!==false && $position!==false,'Completa il reclutamento speciale.');
   $report['snapshot']=match_special_recruit($report['snapshot'],$rosters,$side,$kind,$source,$target,$position);
  }elseif($action==='finish_live'){
   team_assert($phase==='live','Il referto non è in fase di gioco.');
   foreach(['h','a'] as $side){$score=match_number($doc,$side.'_score',0,99);$td=0;foreach($report['snapshot'][$side]['state']['players'] as $pid=>$p)if($p['status']==='active')$td+=match_number($doc,$side.'_p'.$pid.'_td',0,99);foreach($report['snapshot'][$side]['stars']??[] as $starId=>$star)$td+=match_number($doc,$side.'_star_'.$starId.'_td',0,99);team_assert($score===$td,'I touchdown dei giocatori devono corrispondere al risultato della squadra.');}
   $report['phase']='post';
  }elseif($action==='lock_roster'){
   team_assert($phase==='post' && empty($report['snapshot']['_roster_locked']),'Le scelte post-partita sono già confermate.');
   $side=(string)($input['side']??'');team_assert(in_array($side,['h','a'],true),'Squadra non valida.');
   team_assert($isMaster || (int)$user['id']===(int)$m[$side==='h'?'home_user':'away_user'],'Le scelte di rosa spettano al relativo allenatore.');
   team_assert(empty($report['snapshot']['_roster_locks'][$side]),'Le scelte di questa squadra sono già confermate.');
   $invalid=match_invalid_auto_advance($doc,$report['snapshot'],$rosters,$report['roll_log'],$side);
   if($invalid && $invalid['side']===$side)throw new DomainException(t('Tiro automatico non valido per {player}, avanzamento {number}: {skill}. Riparalo nella sezione Avanzamenti.',['player'=>$invalid['player'],'number'=>$invalid['slot'],'skill'=>$invalid['invalid'][0]['skill']]),460);
   $rosterOutcome=match_roster_outcome_side($doc,$report['snapshot'],$rosters,$side);
   $report['snapshot']['_roster_banks'][$side]=$rosterOutcome['state']['treasury'];
   $confirmedSide=(string)$input['side'];$report['snapshot']['_roster_locks'][$confirmedSide]=true;
   if(!empty($report['snapshot']['_roster_locks']['h']) && !empty($report['snapshot']['_roster_locks']['a']))$report['snapshot']['_roster_locked']=true;
  }elseif($action==='repair_advance_roll'){
   team_assert($phase==='post','Completa prima la fase post-partita.');
   $side=(string)($input['side']??'');team_assert(in_array($side,['h','a'],true),'Squadra non valida.');
   team_assert($isMaster || (int)$user['id']===(int)$m[$side==='h'?'home_user':'away_user'],t('Le scelte di rosa spettano al relativo allenatore.'));
   $invalid=match_invalid_auto_advance($doc,$report['snapshot'],$rosters,$report['roll_log'],$side);
   team_assert((bool)$invalid,t('Nessun tiro automatico da riparare.'));
   team_assert(empty($report['snapshot']['_roster_locks'][$side]),t('Le scelte di rosa e i risultati precedenti sono già confermati.'));
   match_repair_auto_advance($doc,$report,$rosters,(int)$user['id'],$side);
  }elseif($action==='roll'){
   team_assert(in_array($phase,['pre','post'],true),'Tiro non disponibile in questa fase.');
   $step=(string)($input['step']??'');team_assert(!isset($report['roll_log'][$step]),'Questo tiro è già stato automatizzato.');
   if($phase==='post'){
    if($step==='expenses')team_assert(!empty($report['snapshot']['_roster_locked']) && !$report['home_confirmed_at'] && !$report['away_confirmed_at'],'Completa le scelte di rosa prima degli Errori Costosi.');
    elseif(preg_match('/^advance_([ha])_/D',$step,$advanceSide))team_assert(empty($report['snapshot']['_roster_locks'][$advanceSide[1]]),'Le scelte di rosa e i risultati precedenti sono già confermati.');
    else team_assert(empty($report['snapshot']['_roster_locked']),'Le scelte post-partita sono già confermate.');
   }
   if($phase==='post' && preg_match('/^advance_([ha])_([0-9]+)_([1-6])$/D',$step,$advanceStep)){
    $rollSide=$advanceStep[1];team_assert($isMaster || (int)$user['id']===(int)$m[$rollSide==='h'?'home_user':'away_user'],'Il tiro di avanzamento spetta al relativo allenatore.');
    $values=match_roll_advancement($doc,$report,$rosters,$rollSide,(int)$advanceStep[2],(int)$advanceStep[3]);
   }else $values=match_roll_values($phase,$step,$doc,$report);
   $doc=array_replace($doc,$values);
   $report['roll_log'][$step]=['actor'=>(int)$user['id'],'at'=>time(),'values'=>$values];
   if($phase==='post')foreach($values as $key=>$value)if(preg_match('/^(h|a)_/D',$key,$rollSide))$report[$rollSide[1]==='h'?'home_confirmed_at':'away_confirmed_at']=null;
  }elseif($action==='confirm'){
   team_assert($mode!=='posthumous','Nel referto postumo la conferma spetta al master.');
   team_assert($phase==='post','Completa prima la fase post-partita.');
   $side=(int)$user['id']===(int)$m['home_user']?'h':((int)$user['id']===(int)$m['away_user']?'a':'');
   team_assert($side!=='','La conferma spetta ai due allenatori.');
   team_assert(!empty($report['snapshot']['_roster_locks'][$side]),t('Conferma prima le scelte di rosa post-partita.'));
   match_calculate_side($doc,$report['snapshot'],$rosters,$side);
   $column=$side==='h'?'home_confirmed_at':'away_confirmed_at';team_assert(!$report[$column],'Hai già confermato il referto.');
   $report[$column]=date('Y-m-d H:i:s');
   if($report['home_confirmed_at'] && $report['away_confirmed_at']){
    match_calculate_outcome($doc,$report['snapshot'],$rosters);
    if($m['settlement_mode']==='auto')match_settle($m,$report,$doc,$rosters,(int)$user['id'],$id);
    else $report['phase']='review';
   }
  }elseif($action==='master_confirm'){
   team_assert($isMaster && $phase==='post','Solo il master può convalidare il referto post-partita completo.');
   team_assert(!empty($report['snapshot']['_roster_locked']),'Conferma prima le scelte di rosa post-partita.');
   match_settle($m,$report,$doc,$rosters,(int)$user['id'],$id);
   $report['outcome']['confirmation']='master';
  }elseif($action==='reopen'){
   team_assert($phase==='review' && $isMaster,'Solo il master può riaprire il referto per correzioni.');
   $report['home_confirmed_at']=null;$report['away_confirmed_at']=null;$report['phase']='post';unset($report['snapshot']['_roster_locks'],$report['snapshot']['_roster_locked'],$report['snapshot']['_roster_banks']);
  }elseif($action==='automate_assignment'){
   team_assert($phase==='review' && $isMaster,'Il master può convalidare solo dopo entrambe le conferme.');
   match_settle($m,$report,$doc,$rosters,(int)$user['id'],$id);
  }else team_assert(in_array($phase,['pre','live','post'],true) || ($action==='save' && $phase==='scheduled' && !$doc),'Il referto è in attesa della convalida.');
  $report['document']=$doc;$report['revision']++;
  query('INSERT INTO match_reports(match_id,phase,revision,document,snapshot,outcome,roll_log,home_confirmed_at,away_confirmed_at,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE phase=VALUES(phase),revision=VALUES(revision),document=VALUES(document),snapshot=VALUES(snapshot),outcome=VALUES(outcome),roll_log=VALUES(roll_log),home_confirmed_at=VALUES(home_confirmed_at),away_confirmed_at=VALUES(away_confirmed_at),updated_by=VALUES(updated_by)',[$id,$report['phase'],$report['revision'],json_encode($doc,JSON_THROW_ON_ERROR),json_encode($report['snapshot'],JSON_THROW_ON_ERROR),json_encode($report['outcome'],JSON_THROW_ON_ERROR),json_encode($report['roll_log'],JSON_THROW_ON_ERROR),$report['home_confirmed_at'],$report['away_confirmed_at'],$user['id']]);
  $db->commit();return $report;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
