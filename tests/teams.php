<?php
require dirname(__DIR__).'/src/team-domain.php';
function ok(bool $v,string $message):void{if(!$v)throw new RuntimeException($message);}
function rejects(callable $f,string $message):void{try{$f();}catch(DomainException $e){return;}throw new RuntimeException($message);}
$r=roster_data()['Human'];$s=new_team_state();
rejects(fn()=>team_apply($s,$r,'hire',['position'=>0,'name'=>'X','number'=>1],false,false),'Ownership');
rejects(fn()=>team_apply($s,$r,'confirm',[],true,false),'11 minimum');
for($i=1;$i<=11;$i++)$s=team_apply($s,$r,'hire',['position'=>0,'name'=>'Player '.$i,'number'=>$i],true,false);
ok($s['treasury']===450000,'Budget');
rejects(fn()=>team_apply($s,$r,'hire',['position'=>0,'name'=>'Duplicate','number'=>1],true,false),'Jersey uniqueness');
$s=team_apply($s,$r,'staff',['kind'=>'rerolls','delta'=>1],true,false);
$s=team_apply($s,$r,'captain',['player_id'=>1],true,false);
ok(in_array('Pro',player_skills($s['players'][1],$r)),'Captain Pro');
$s=team_apply($s,$r,'confirm',[],true,false);
$s=team_apply($s,$r,'staff',['kind'=>'rerolls','delta'=>1],true,false);
ok($s['treasury']===300000,'Double price after draft');ok(team_values($s,$r)['tv']===650000,'Reroll base value');
rejects(fn()=>team_apply($s,$r,'fire',['player_id'=>2],true,false),'Fire minimum');
rejects(fn()=>team_apply($s,$r,'finance',['gold'=>10000,'fans'=>1],true,false),'Commissioner required');
$events=['player_id'=>2,'td'=>2,'cas'=>1,'completions'=>0,'throws'=>0,'interceptions'=>0,'mvp'=>1];
$s=team_apply($s,$r,'record',$events,false,true);ok($s['players'][2]['spp']===12,'SPP');
$s=team_apply($s,$r,'advance',['player_id'=>2,'skill'=>'Block'],true,false);
ok($s['players'][2]['spp']===6 && player_value($s['players'][2],$r)===80000,'Elite advancement');
rejects(fn()=>team_apply($s,$r,'advance',['player_id'=>2,'skill'=>'Block'],true,false),'Duplicate skill');
$s=team_apply($s,$r,'injury',['player_id'=>2,'injury'=>'ma'],false,true);
ok(player_stats($s['players'][2],$r)['ma']===5 && $s['players'][2]['status']==='mng','Injury');
ok(team_values($s,$r)['tv']-team_values($s,$r)['ctv']===80000,'MNG CTV');
$s=team_apply($s,$r,'recover',['player_id'=>2],false,true);ok($s['players'][2]['status']==='active','Recovery');
$s=team_apply($s,$r,'injury',['player_id'=>2,'injury'=>'tr'],false,true);
rejects(fn()=>team_apply($s,$r,'recover',['player_id'=>2],false,true),'TR stays out');
$s['players'][3]['spp']=100;
$s=team_apply($s,$r,'roll_skill',['player_id'=>3,'category'=>'G','skill_1_d6_1'=>1,'skill_1_d6_2'=>2,'skill_2_d6_1'=>4,'skill_2_d6_2'=>6],true,false);
ok($s['players'][3]['spp']===97,'Random spend');
rejects(fn()=>team_apply($s,$r,'roll_skill',['player_id'=>3,'category'=>'G','skill_1_d6_1'=>1,'skill_1_d6_2'=>2,'skill_2_d6_1'=>4,'skill_2_d6_2'=>6],true,false),'No reroll exploit');
$choice=$s['players'][3]['pending']['options'][0];$s=team_apply($s,$r,'choose_pending',['player_id'=>3,'skill'=>$choice],true,false);
ok($s['players'][3]['spp']===97 && count($s['players'][3]['advances'])===1,'Random finish');
$ogre=roster_data()['Ogre'];$o=team_apply(new_team_state(),$ogre,'hire',['position'=>0,'name'=>'Tiny','number'=>1],true,false);
ok(team_values($o,$ogre)===['tv'=>15000,'ctv'=>0],'Low Cost Linemen');
$c=roster_data()['Chaos Chosen'];$x=new_team_state();
$big=array_values(array_filter($c['positions'],fn($p)=>$p['group']!==null));
$x=team_apply($x,$c,'hire',['position'=>$big[0]['id'],'name'=>'Big','number'=>1],true,false);
rejects(fn()=>team_apply($x,$c,'hire',['position'=>$big[1]['id'],'name'=>'Too big','number'=>2],true,false),'Shared Big Guy limit');
$z=new_team_state();$z['treasury']=0;rejects(fn()=>team_apply($z,$r,'hire',['position'=>0,'name'=>'X','number'=>1],true,false),'Budget cannot negative');
$u=roster_data()['Shambling Undead'];rejects(fn()=>team_apply(new_team_state(),$u,'staff',['kind'=>'apothecary','delta'=>1],true,false),'Undead apothecary');
foreach(roster_data() as $name=>$data){ok(count($data['positions'])>0,$name);foreach($data['positions'] as $p)ok($p['cost']>0 && $p['limit']<=16,'Catalog integrity');}
$position=function(string $roster,string $name):array {foreach(roster_data()[$roster]['positions'] as $p)if($p['name']===$name)return $p;throw new RuntimeException('Missing position '.$roster.' / '.$name);};
ok(in_array('Loner (3+)',$position('Chaos Renegade','Ogre')['skills'],true),'May 2026 Chaos Renegade Ogre erratum');
ok(str_contains($position('Dwarf','Dwarf Runner')['secondary'],'A'),'May 2026 Dwarf Runner erratum');
ok(in_array('Loner (4+)',$position('Old World Alliance','Altern Forest Treeman')['skills'],true),'May 2026 Altern Forest Treeman erratum');
ok($position('Orc','Goblin Lineman')['stats']['pa']===4,'May 2026 Orc Goblin Lineman erratum');
ok(str_contains(roster_data()['High Elf']['version'],'editoriale'),'High Elf editorial provenance');
echo "OK: 31 roster, budget, proprietà, maglie, limiti, capitano, staff, SPP, abilità Élite, tiri persistenti, MNG, TR, CTV.\n";

$readyTeam=new_team_state();
$readyTeam=team_apply($readyTeam,$r,'hire',['position'=>0,'name'=>'Captain candidate','number'=>1],true,false);
$readyTeam['phase']='ready';
rejects(fn()=>team_apply($readyTeam,$r,'captain',['player_id'=>1],true,false,false),'Cannot first nominate after competition');
$captained=team_apply($readyTeam,$r,'captain',['player_id'=>1],true,false,true);
ok($captained['players'][1]['captain'],'First captain before competition');
rejects(fn()=>team_apply($captained,$r,'captain',['player_id'=>1],true,false,true),'Cannot replace live captain after confirmation');
echo "OK: nomina iniziale prima della competizione e blocco dopo l’avvio.\n";
$player=$readyTeam['players'][1];
ok(advancement_costs($player)===[3,6,10,14],'First advancement prices');
$groups=advancement_skill_groups($player,$r);
ok(in_array('Block',$groups['primary'],true) && in_array('Dodge',$groups['secondary'],true),'Primary secondary groups');
foreach($groups as $names){for($i=1;$i<count($names);$i++)ok(strcasecmp($names[$i-1],$names[$i])>=0,'Descending alphabetical skills');}
$player['advances']=array_fill(0,6,['skill'=>'Block','cost'=>6,'value'=>30000]);
ok(advancement_costs($player)===null,'No seventh advancement');
echo "OK: prezzi prossimo avanzamento e gruppi abilità Z–A.\n";
