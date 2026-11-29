<?php
declare(strict_types=1);

/** Common league inducements; prices and eligibility are resolved from the team's roster. */
function match_inducement_catalog(array $roster,string $rosterName=''):array {
 $special=$roster['special'];$bribery=str_contains($special,'Bribery and Corruption');
 return [
  'prayers'=>['name'=>'Preghiere per Nuffle','cost'=>10000,'max'=>3],
  'assistants'=>['name'=>'Assistenti Allenatori Part-time','cost'=>20000,'max'=>5],
  'cheerleaders'=>['name'=>'Cheerleader dell’Agenzia Interinale','cost'=>5000,'max'=>5],
  'mascot'=>['name'=>'Mascotte della Squadra','cost'=>25000,'max'=>1],
  'weather_mage'=>['name'=>'Mago del Clima','cost'=>25000,'max'=>1],
  'kegs'=>['name'=>'Barili Blitzer’s Best','cost'=>50000,'max'=>2],
  'bribes'=>['name'=>'Mazzette','cost'=>$bribery?50000:100000,'max'=>$bribery?6:3],
  'training'=>['name'=>'Allenamento Extra di Squadra','cost'=>100000,'max'=>8],
  'mortuary'=>['name'=>'Assistente Mortuario','cost'=>100000,'max'=>str_contains($special,'Masters of Undeath')?1:0],
  'plague_doctor'=>['name'=>'Medico della Peste','cost'=>100000,'max'=>str_contains($special,'Favoured of Nurgle')?1:0],
  'riotous_rookies'=>['name'=>'Esordienti Ribelli','cost'=>150000,'max'=>str_contains($special,'Low Cost Linemen')?1:0],
  'wandering_apothecary'=>['name'=>'Medico Errante','cost'=>100000,'max'=>!empty($roster['apothecary'])?2:0],
  'chef'=>['name'=>'Halfling Master Chef','cost'=>$rosterName==='Halfling'?100000:300000,'max'=>1],
  'referee'=>['name'=>'Arbitro di Dubbia Reputazione','cost'=>$bribery?80000:120000,'max'=>1],
  'bugman'=>['name'=>'Josef Bugman','cost'=>100000,'max'=>1],
  'wizard'=>['name'=>'Mago dello Sport','cost'=>150000,'max'=>1],
 ];
}
function match_prayer_names():array {
 return [1=>'Botola insidiosa',2=>'Amici dell’arbitro',3=>'Stiletto',4=>'Uomo di ferro',5=>'Tirapugni',6=>'Cattive abitudini',7=>'Scarponi unti',8=>'Benedizione di Nuffle',9=>'Talpe sotto il campo',10=>'Passaggio perfetto',11=>'Presa straordinaria',12=>'Interazione con i tifosi',13=>'Fallo frenetico',14=>'Lancio di un sasso',15=>'Sotto esame',16=>'Allenamento intensivo'];
}
