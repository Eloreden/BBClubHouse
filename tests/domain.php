<?php
require dirname(__DIR__).'/src/domain.php';
function check(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
foreach ([2,3,4,5,8,12] as $n) {
 $games=schedule(range(1,$n)); $pairs=[]; $busy=[];
 check(count($games)===$n*($n-1)/2,"Numero partite: $n");
 foreach($games as [$round,$a,$b]) {
  check($a!==$b,'Una squadra non gioca contro se stessa');
  $pair=[min($a,$b),max($a,$b)]; $key=implode('-',$pair);
  check(!isset($pairs[$key]),'Abbinamento duplicato'); $pairs[$key]=true;
  foreach([$a,$b] as $team) { check(!isset($busy[$round][$team]),'Due partite nella stessa giornata'); $busy[$round][$team]=true; }
 }
}
function rejected(callable $operation,string $name):void{try{$operation();}catch(DomainException){return;}throw new RuntimeException('Expected rejection: '.$name);}
function check_plan(array $ids,array $constraints):array{
 $plan=schedule_with_constraints($ids,$constraints);$pairs=[];$busy=[];$appearances=[];$n=count($ids);$rounds=$n%2?$n:$n-1;
 check(count($plan['games'])===$n*($n-1)/2,'Complete calendar');
 foreach($plan['games'] as [$round,$h,$a]){
  check($round>=1 && $round<=$rounds && $h!==$a,'Round bounds and no self match');
  $key=min($h,$a).'-'.max($h,$a);check(!isset($pairs[$key]),'Pair unique');$pairs[$key]=true;
  foreach([$h,$a] as $id){check(in_array($id,$ids,true),'Registered team');check(!isset($busy[$round][$id]),'Team not double booked');$busy[$round][$id]=true;$appearances[$id]=($appearances[$id]??0)+1;}
 }
 foreach($constraints as $row)check(in_array([(int)$row['round'],(int)$row['home'],(int)$row['away']],$plan['games'],true),'Preserves required round and home/away');
 foreach($ids as $id)check($appearances[$id]===$n-1,'Every opponent played, one bye for odd counts');
 check(count($busy)===$rounds,'All numbered rounds generated');return $plan;
}
foreach([2,3,4,5,8,9,12] as $n){
 $ids=array_map(fn($id)=>$id*13,range(1,$n));$ordered=array_reverse($ids);$rounds=$n%2?$n:$n-1;
 check_plan($ids,[]);
 for($anchor=1;$anchor<=$rounds;$anchor++){
  $constraints=[];
  for($i=0;$i<intdiv($n,2);$i++)$constraints[]=['round'=>$anchor,'home'=>$ordered[2*$i],'away'=>$ordered[2*$i+1]];
  check_plan($ids,$constraints);check_plan($ids,[$constraints[0]]);
 }
 // Multiple partial rounds taken from a known valid calendar, with reversed home/away.
 $constraints=[];foreach(schedule($ids) as $i=>[$r,$h,$a])if($i%3===0)$constraints[]=['round'=>$r,'home'=>$a,'away'=>$h];
 $plan=check_plan($ids,$constraints);
 check($plan===schedule_with_constraints(array_reverse($ids),array_reverse($constraints)),'Deterministic preview and confirmation');
}
foreach([2,3,4,5,8] as $n){
 $ids=range(1,$n);$legRounds=$n%2?$n:$n-1;
 $single=schedule($ids);$double=schedule_for_format($ids,'double');
 check(count($double)===$n*($n-1),'Double round robin count');
 foreach($single as $i=>[$round,$home,$away])check($double[$i]===[$round,$home,$away] && $double[$i+count($single)]===[$round+$legRounds,$away,$home],'Return leg mirrors home and away');
 $fixture=$single[0];$played=[['round'=>$fixture[0],'home'=>$fixture[1],'away'=>$fixture[2]]];
 $plan=schedule_with_constraints($ids,$played,'double');
 check(count($plan['games'])===$n*($n-1) && $plan['constraints']===$played,'Played first-leg match retained');
 check(in_array($fixture,$plan['games'],true) && in_array($double[count($single)],$plan['games'],true),'Missing games and return generated');
 $pairs=[];$directed=[];$busy=[];
 foreach($plan['games'] as [$round,$home,$away]){
  check($round>=1 && $round<=2*$legRounds && $home!==$away,'Double round bounds');
  $pair=min($home,$away).'-'.max($home,$away);$direct=$home.'-'.$away;
  $pairs[$pair]=($pairs[$pair]??0)+1;check(!isset($directed[$direct]),'Directed pairing unique');$directed[$direct]=true;
  foreach([$home,$away] as $team){check(!isset($busy[$round][$team]),'Double round has no repeat team');$busy[$round][$team]=true;}
 }
 check(count($pairs)===count($single) && !array_diff(array_values($pairs),[2]),'Every pair meets twice');
}
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>4,'home'=>1,'away'=>2]],'double'),'Return match cannot be pinned');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>2],['round'=>2,'home'=>2,'away'=>1]],'double'),'Played pair cannot repeat');
$history=[];foreach(array_slice(schedule([1,2,3,4]),0,3) as [$round,$home,$away])$history[]=['round'=>$round,'home'=>$home,'away'=>$away];
$completed=schedule_with_constraints([1,2,3,4],$history,'double');
foreach($history as $played)check(in_array([$played['round'],$played['home'],$played['away']],$completed['games'],true),'Played match preserved');
check(count($completed['games'])===12,'Missing first-leg games and return completed');
$withHistoricalScores=$history;$withHistoricalScores[0]['home_score']=3;$withHistoricalScores[0]['away_score']=1;
check($completed===schedule_with_constraints([1,2,3,4],$withHistoricalScores,'double'),'Preplayed scores are entered through reports');
rejected(fn()=>schedule_for_format([1,2],'triple'),'Invalid league format');
$c=[['round'=>2,'home'=>4,'away'=>1]];$plan=check_plan([1,2,3,4],$c);
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>0,'home'=>1,'away'=>2]]),'Invalid round');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>4,'home'=>1,'away'=>2]]),'Round beyond calendar');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>'']]),'Incomplete row');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>99]]),'Foreign team');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>1]]),'Self match');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>2],['round'=>1,'home'=>3,'away'=>1]]),'Double booked');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>2],['round'=>2,'home'=>2,'away'=>1]]),'Pair repeated');
rejected(fn()=>schedule_with_constraints([1,2,3,4],[['round'=>1,'home'=>1,'away'=>2],['round'=>2,'home'=>3,'away'=>4]]),'Globally impossible constraints');
check(schedule_with_constraints([1,2,3,4],[['round'=>'','home'=>'','away'=>'']])===schedule_with_constraints([1,2,3,4],[]),'Empty rows ignored');
$withScores=$c;$withScores[0]['home_score']='3';$withScores[0]['away_score']='0';
check($plan===schedule_with_constraints([1,2,3,4],$withScores),'Scores never imported');
check(schedule_plan_digest([1,2,3,4],$plan,'secret')!==schedule_plan_digest([1,2,3,4,5],$plan,'secret'),'Preview invalidated by registration changes');
$teams=[['id'=>1,'name'=>'Orchi'],['id'=>2,'name'=>'Elfi'],['id'=>3,'name'=>'Nani']];
$matches=[['home_id'=>1,'away_id'=>2,'home_score'=>2,'away_score'=>0],['home_id'=>2,'away_id'=>3,'home_score'=>1,'away_score'=>1],['home_id'=>1,'away_id'=>3,'home_score'=>null,'away_score'=>null]];
$r=standings($teams,$matches);
check($r[0]['name']==='Orchi' && $r[0]['points']===3 && $r[0]['played']===1,'Vittoria e partita non giocata');
check($r[1]['name']==='Nani' && $r[1]['points']===1,'Spareggio per differenza TD');
$matches[0]['home_score']=0; $matches[0]['away_score']=3;
$r=standings($teams,$matches);check($r[0]['name']==='Elfi' && $r[0]['points']===4,'Correzione senza doppio conteggio');
$casMatches=[
 ['home_id'=>1,'away_id'=>2,'home_score'=>1,'away_score'=>0,'home_cas_for'=>2,'home_cas_against'=>3,'away_cas_for'=>1,'away_cas_against'=>4],
 ['home_id'=>2,'away_id'=>1,'home_score'=>0,'away_score'=>1,'home_cas_for'=>3,'home_cas_against'=>2,'away_cas_for'=>4,'away_cas_against'=>1],
];
$casRows=standings($teams,$casMatches);
$casByName=array_column($casRows,null,'name');
check($casByName['Orchi']['cas_for']===6 && $casByName['Orchi']['cas_against']===4,'Casualty inferte e subite in casa e in trasferta');
check($casByName['Elfi']['cas_for']===4 && $casByName['Elfi']['cas_against']===6,'Casualty avversarie');
unset($casMatches[1]['home_cas_for']);
$casByName=array_column(standings($teams,$casMatches),null,'name');
check($casByName['Orchi']['cas_for']===null && $casByName['Elfi']['cas_against']===null,'Risultato storico senza referto non vale zero casualty');
echo "OK: calendari automatici e con vincoli, abbinamenti parziali e multigiornata, riposi, classifica e correzioni.\n";
