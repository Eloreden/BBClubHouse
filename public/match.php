<?php
require dirname(__DIR__).'/src/bootstrap.php';
require dirname(__DIR__).'/src/match-store.php';
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT);$m=$id?match_row($id):false;
if(!$m){http_response_code(404);exit(e(t('Partita non trovata.')));}
$canEdit=match_can_edit($m,$me?:null);$ready=match_storage_ready() && match_workflow_ready() && team_storage_ready();
if($_SERVER['REQUEST_METHOD']==='POST'){
 header('Content-Type: application/json; charset=utf-8');
 try {
  team_assert($canEdit,'Accedi come allenatore della partita o organizzatore.');
  team_assert((int)($_SERVER['CONTENT_LENGTH']??0)<=200000,'Referto troppo grande.');
  $in=json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR);
  team_assert(is_array($in) && hash_equals($_SESSION['csrf'],(string)($in['csrf']??'')),'Sessione scaduta. Ricarica la pagina.');
  $saved=match_mutate((int)$id,$me,$in);echo json_encode(['ok'=>true,'revision'=>$saved['revision'],'phase'=>$saved['phase']],JSON_THROW_ON_ERROR);
 }catch(DomainException $e){http_response_code($e->getCode()===409?409:422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()]+($e->getCode()===460?['step'=>'advancements']:[]));}
 catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Match report: '.$e->getCode());http_response_code(500);echo json_encode(['ok'=>false,'error'=>t('Salvataggio non riuscito. La bozza resta sul dispositivo.')]);}exit;
}
if(!$canEdit){http_response_code(403);exit('<!doctype html><html lang="it"><meta charset="utf-8"><title>Partita riservata</title><p>Questa partita è riservata ai due allenatori e al master della lega.</p><a href="index.php?league='.(int)$m['league_id'].'">Torna alla lega</a></html>');}
$report=$ready?match_read((int)$id):['phase'=>'scheduled','revision'=>0,'document'=>[],'snapshot'=>[],'outcome'=>[],'roll_log'=>[],'home_confirmed_at'=>null,'away_confirmed_at'=>null];
$phase=$report['phase'];$legacy=$phase==='scheduled' && $m['home_score']!==null;
$comm=$me && (int)$me['id']===(int)$m['owner_id'];$mode=match_report_mode($report);
$masterConfirmed=$phase==='closed' && ($report['outcome']['confirmation']??'')==='master';
$editable=$canEdit && $ready && !$legacy && !in_array($phase,['closed','review'],true) && ($mode!=='posthumous' || $comm);
$canReset=$phase==='scheduled' || ($canEdit && $ready && !$legacy && in_array($phase,['pre','live','post','review'],true) && ($comm || ($mode!=='posthumous' && $phase!=='review' && !$report['home_confirmed_at'] && !$report['away_confirmed_at'])));
$d=$report['document'];$states=[];$rosters=[];$teamRevisions=[];
foreach(['h'=>'home','a'=>'away'] as $side=>$prefix){$states[$side]=$ready?team_state_read((int)$m[$prefix.'_id']):new_team_state();$rosters[$side]=roster_data()[$m[$prefix.'_roster']];$teamRevisions[$side]=$ready?(int)query('SELECT revision FROM team_state WHERE team_id=?',[$m[$prefix.'_id']])->fetchColumn():0;}
$invalidAutoAdvance=[];
if($phase==='post')foreach(['h','a'] as $side)if(empty($report['snapshot']['_roster_locks'][$side])){
 try{$issue=match_invalid_auto_advance($d,$report['snapshot'],$rosters,$report['roll_log'],$side);if($issue)$invalidAutoAdvance[$side]=$issue;}
 catch(DomainException){}
}
$rosterLocked=!empty($report['snapshot']['_roster_locked']);
$postChoicesOpen=!empty($report['snapshot']['_roster_locks']);
$summaryOutcome=$report['outcome'];$summaryPreviewError='';
if($phase==='review' && $report['snapshot'])$summaryOutcome=match_calculate_outcome($d,$report['snapshot'],$rosters);
elseif($phase==='post' && $comm && $rosterLocked){
 try{$summaryOutcome=match_calculate_outcome($d,$report['snapshot'],$rosters);}
 catch(DomainException $ex){$summaryPreviewError=$ex->getMessage();}
}
$hasStars=!empty($report['snapshot']['h']['stars']) || !empty($report['snapshot']['a']['stars']);
$rosterBanks=[];
if($postChoicesOpen)foreach(['h','a'] as $side)if(!empty($report['snapshot']['_roster_locks'][$side]))$rosterBanks[$side]=(int)($report['snapshot']['_roster_banks'][$side]??match_roster_outcome_side($d,$report['snapshot'],$rosters,$side)['state']['treasury']);
$reservedStars=$ready?match_reserved_stars((int)$m['league_id'],[(int)$m['home_id'],(int)$m['away_id']]):[];
$starChoices=[];
$inducementCatalog=[];
foreach(['h'=>'home','a'=>'away'] as $side=>$column){$starChoices[$side]=[];$other=$side==='h'?'a':'h';foreach(star_data() as $starId=>$star)if(!isset($states[$side]['stars'][$starId]) && !isset($reservedStars[$starId]) && !isset($states[$other]['stars'][$starId]) && star_allowed($starId,$m[$column.'_roster'],$rosters[$side]))$starChoices[$side][$starId]=$star['name'].' · '.number_format($star['cost'],0,',','.').' gp';}
foreach(['h'=>'home','a'=>'away'] as $side=>$column)$inducementCatalog[$side]=match_inducement_catalog($rosters[$side],$m[$column.'_roster']);
$navSteps=['begin'=>'1 · Inizio','fans'=>'2 · Tifosi','weather'=>'3 · Meteo','journeys'=>'4 · Journeymen','inducements'=>'5 · Incentivi','kick'=>'6 · Calcio iniziale','report'=>'7 · Referto','special'=>'7a · Reclutamenti','casualties'=>'8 · Ferite','awards'=>'9 · Incassi, MVP e tifosi','advancements'=>'10 · Avanzamenti','management'=>'11 · Rosa post-partita','expenses'=>'12 · Errori costosi'];
if($hasStars)$navSteps['stars']='13 · Star Player';
$navSteps['review']=$hasStars?'14 · Conferme':'13 · Conferme';$navSteps['final']=$hasStars?'15 · Riepilogo':'14 · Riepilogo';
$ui=[
 'weather'=>array_map('t',['Caldo soffocante','Molto soleggiato','Condizioni perfette','Pioggia battente','Bufera di neve']),'ctv'=>t('CTV con Journeymen'),'fund'=>t('Fondo cassa'),'budget'=>t('Budget incentivi'),'inducementCost'=>t('Costo selezionato'),'remaining'=>t('Disponibile'),'spectators'=>t('{number} spettatori'),'postCash'=>t('Cassa residua'),'postWinnings'=>t('Vincita della partita'),'postSpend'=>t('Acquisti post-partita'),'postBalance'=>t('Saldo'),'bankBeforeExpenses'=>t('Tesoreria prima degli Errori Costosi'),'expenseKinds'=>array_map('t',['Crisi evitata','Incidente minore','Incidente grave','Catastrofe']),'extraDice'=>t('Inserisci i dadi aggiuntivi richiesti.'),'finalBank'=>t('Tesoreria dopo gli Errori Costosi'),'noRoll'=>t('Nessun tiro necessario'),'starCanStay'=>t('Può restare: costo anticipato'),'starMustLeave'=>t('Fondi insufficienti: lascerà la rosa'),'starLeaves'=>t('Lascerà la rosa'),
 'mvpDuplicate'=>t('Seleziona sei candidati MVP diversi.'),
 'mvpResult'=>t('MVP estratto · {player}'),
 'rolledSkills'=>t('Abilità estratte'),'allowedStats'=>t('Caratteristiche consentite'),'invalidSkillRoll'=>t('Un tiro indica un’abilità già posseduta o incompatibile: ritira quel risultato.'),'journeyPrice'=>t('Costo per mantenere il giocatore'),
 'saved'=>t('Bozza salvata nel browser e sul server.'),'local'=>t('Bozza salvata sul dispositivo. Sincronizzazione in corso…'),
 'offline'=>t('Server non raggiungibile. Bozza conservata sul dispositivo: riproveremo automaticamente.'),
 'noCache'=>t('Salvataggio locale non disponibile. Tieni aperta la pagina finché il server non conferma il salvataggio.'),
 'conflict'=>t('Esiste una versione diversa sul server. La tua bozza è conservata: scaricala prima di caricare la versione aggiornata.'),
 'restored'=>t('Bozza locale recuperata. Sincronizzazione in corso…'),'confirm'=>t('Confermi il passaggio? La fase completata non sarà più modificabile.'),
 'selectMode'=>t('Scegli una modalità e apri il referto.'),
 'coachConfirm'=>t('Confermi il referto? Gli effetti saranno applicati dopo entrambe le conferme oppure dopo la convalida del master.'),
 'finalConfirm'=>t('Convalidare il referto? Il risultato e gli effetti della partita saranno applicati subito.'),
 'resetConfirm'=>t('Azzerare il referto condiviso? I dati inseriti da entrambi gli allenatori saranno cancellati; le spese iniziali degli incentivi saranno restituite. Scarica una copia se vuoi conservarla.'),
 'resetStartConfirm'=>t('Ripartire dal punto 1? La modalità selezionata e l’eventuale bozza locale saranno cancellate.'),
 'confirmStep'=>t('Conferma passaggio'),'confirmReport'=>t('Conferma referto'),'validateReport'=>t('Convalida referto'),'resetReport'=>t('Reset referto'),
 'savedServer'=>t('Bozza salvata sul server.'),'loading'=>t('Salvataggio in corso…'),
];
$preview=[];
foreach(['h','a'] as $side){$s=$states[$side];$r=$rosters[$side];$costs=[];$prices=[];$primaries=[];foreach($r['positions'] as $i=>$p){$costs[$i]=str_contains($r['special'],'Low Cost Linemen') && str_contains($p['keywords'],'Lineman')?0:$p['cost'];$prices[$i]=$p['cost'];$primaries[$i]=$p['primary'];}$snapState=$report['snapshot'][$side]['state']??$s;$journeyCosts=[];$journeyCategories=[];$specialFree=[];foreach($snapState['players'] as $pid=>$player)if(!empty($player['journeyman']) || !empty($player['special_recruit'])){$journeyCosts[$pid]=($player['special_recruit']??'')==='undeath'?0:player_value($player,$r);if(($player['special_recruit']??'')==='undeath')$specialFree[$pid]=true;$pos=$r['positions'][$player['position']];$journeyCategories[$pid]=['primary'=>$pos['primary'],'secondary'=>$pos['secondary']];}$preview[$side]=['ctv'=>team_values($s,$r)['ctv'],'missing'=>max(0,11-count(array_filter($s['players'],fn($p)=>$p['status']==='active'))),'costs'=>$costs,'prices'=>$prices,'primaries'=>$primaries,'inducements'=>$inducementCatalog[$side],'starPrices'=>array_map(fn($v)=>$v['cost'],star_data()),'staff'=>array_intersect_key($snapState,array_flip(['rerolls','assistants','cheerleaders','apothecary'])),'rerollCost'=>$r['reroll']*2,'journeyCosts'=>$journeyCosts,'journeyCategories'=>$journeyCategories,'specialFree'=>$specialFree,'treasury'=>$snapState['treasury'],'fans'=>$snapState['fans'],'factor'=>$report['snapshot'][$side]['factor']??null];}
$skillMeta=[];foreach(skill_data() as $name=>$skill)$skillMeta[$name]=['category'=>$skill['category'],'elite'=>$skill['elite']];
$configJson=['id'=>(int)$id,'user'=>(int)($me['id']??0),'ownSide'=>$me && (int)$me['id']===(int)$m['home_user']?'h':($me && (int)$me['id']===(int)$m['away_user']?'a':''),'revision'=>$report['revision'],'phase'=>$phase,'mode'=>$mode,'document'=>$canEdit?$d:[],'editable'=>$editable,'csrf'=>$_SESSION['csrf'],'teamRevisions'=>$teamRevisions,'rollLog'=>$report['roll_log'],'skillRollTable'=>json_decode(file_get_contents(dirname(__DIR__).'/src/skill-roll-table.json'),true,512,JSON_THROW_ON_ERROR),'skillMeta'=>$skillMeta,'preview'=>$preview,'ui'=>$ui];
function mn(string $key,string $label,int $min,int $max,mixed $default='',bool $required=true):void{global $d;echo '<label>'.e(t($label)).'<input type="number" inputmode="numeric" name="'.e($key).'" min="'.$min.'" max="'.$max.'" value="'.e($d[$key]??$default).'"'.($required?' required':'').'></label>';}
function ms(string $key,string $label,array $choices,mixed $default=''):void{global $d;echo '<label>'.e(t($label)).'<select name="'.e($key).'" required><option value="">'.e(t('Seleziona')).'</option>';foreach($choices as $v=>$label)echo '<option value="'.e($v).'"'.((string)($d[$key]??$default)===(string)$v?' selected':'').'>'.e($label).'</option>';echo '</select></label>';}
function mchoice_raw_label(string $key,string $label,array $choices,string $default):void{global $d;echo '<label>'.e($label).'<select name="'.e($key).'" required>';foreach($choices as $value=>$name)echo '<option value="'.e((string)$value).'"'.((string)($d[$key]??$default)===(string)$value?' selected':'').'>'.e($name).'</option>';echo '</select></label>';}
function moptional(string $key,string $label,array $choices):void{global $d;echo '<label>'.e(t($label)).'<select name="'.e($key).'"><option value="">'.e(t('Nessuno')).'</option>';foreach($choices as $value=>$name)echo '<option value="'.e($value).'"'.((string)($d[$key]??'')===(string)$value?' selected':'').'>'.e($name).'</option>';echo '</select></label>';}
function mdie(string $key,string $label,int $max,bool $required=true):void {global $d,$report;$options=[];for($i=1;$i<=$max;$i++)$options[$i]=(string)$i;echo '<label>'.e(t($label)).'<select name="'.e($key).'"'.($required?' required':'').'><option value="">'.e(t('Seleziona risultato')).'</option>';foreach($options as $n=>$value)echo '<option value="'.$n.'"'.((string)($d[$key]??'')===(string)$n?' selected':'').'>'.$value.'</option>';echo '</select></label>'; }
function casualty_choices():array {return [
 'badly_hurt'=>'1–8 · Badly Hurt — misses the rest of the match; no lasting effect',
 'seriously_hurt'=>'9–10 · Seriously Hurt — misses the next match (MNG)',
 'serious_injury'=>'11–12 · Serious Injury — Niggling Injury (NI) and MNG',
 'lasting_injury'=>'13–14 · Lasting Injury — characteristic reduction and MNG',
 'dead'=>'15–16 · Dead — removed from the roster',
 'regenerated'=>'Regeneration 4+ — injury ignored; no D16 roll',
];}
function casualty_label(string $value):string {
 if(ctype_digit($value))return $value.' · '.t(casualty_choices()[match_casualty_band((int)$value)]);
 return isset(casualty_choices()[$value])?t(casualty_choices()[$value]):$value;
}
function casualty_player_summary(array $d,string $prefix,array $player):string {
 $parts=[];$ni=(int)$player['ni'];
 for($ix=1;$ix<=4;$ix++){
  $suffix=$ix===1?'':'_'.$ix;$raw=(string)($d[$prefix.'_injury'.$suffix.'_d16']??'');
  if($raw==='')continue;
  $ignored=($d[$prefix.'_healed'.$suffix]??'')==='1';
  $band=ctype_digit($raw)?($ignored?'regenerated':match_casualty_band((int)$raw+$ni)):$raw;
  $label=$ignored && ctype_digit($raw)?t('Previous injury without effects'):t(casualty_choices()[$band]??$raw);
  $parts[]=explode(' — ',$label,2)[0];
  if(!$ignored && $band==='serious_injury')$ni++;
 }
 return $parts?' ('.implode('; ',$parts).')':'';
}
function casualty_select(string $key,int $ni,bool $ignored=false):void {global $d;
 $selected=(string)($d[$key]??'');
 $legacyBand=ctype_digit($selected)?($ignored?'regenerated':match_casualty_band((int)$selected+$ni)):'';
 echo '<label>'.e(t('Casualty: final D16 outcome')).'<select name="'.e($key).'" data-casualty-outcome data-casualty-legacy-band="'.e($legacyBand).'"><option value="">'.e(t('Select outcome')).'</option>';
 foreach(casualty_choices() as $value=>$label){
  $optionValue=$legacyBand===$value?$selected:$value;
  $optionLabel=$ignored && $legacyBand===$value?t('Previous injury without effects'):t($label);
  echo '<option value="'.e($optionValue).'"'.($selected===$optionValue?' selected':'').'>'.e($optionLabel).'</option>';
 }
 echo '</select></label>';
}
function casualty_characteristic(string $key):void {global $d;
 $selected=(string)($d[$key]??'');
 $choices=[
 '1'=>'1 · Head Injury — −1 AV; armour is easier to break',
 '2'=>'2 · Head Injury — −1 AV; armour is easier to break',
 '3'=>'3 · Smashed Knee — −1 MA; one fewer square of movement',
 '4'=>'4 · Broken Arm — +1 PA; passing tests become harder',
 '5'=>'5 · Dislocated Hip — +1 AG; agility tests become harder',
 '6'=>'6 · Dislocated Shoulder — −1 ST; strength is reduced',
 ];
 echo '<label>'.e(t('Lasting Injury: characteristic D6')).'<select name="'.e($key).'" data-casualty-characteristic><option value="">'.e(t('Select outcome')).'</option>';
 foreach($choices as $value=>$label)echo '<option value="'.$value.'"'.($selected===(string)$value?' selected':'').'>'.e(t($label)).'</option>';
 echo '</select></label>';
}
function mt(string $key,string $label):void{global $d;echo '<label>'.e(t($label)).'<textarea name="'.e($key).'" maxlength="4000" rows="4">'.e($d[$key]??'').'</textarea></label>';}
function mopen(string $key,string $stage,string $title):void{global $phase,$editable,$mode,$postChoicesOpen,$rosterLocked;$open=$phase===$stage || ($mode==='free' && in_array($phase,['pre','live','post'],true) && array_search($stage,['pre','live','post'],true)>=array_search($phase,['pre','live','post'],true));if($stage==='post')$open=$open && (in_array($key,['advancements','management','expenses','stars'],true)?($phase==='post' || ($key==='management' && $phase==='live')):true) && (in_array($key,['expenses','stars'],true)?$postChoicesOpen:!$rosterLocked);echo '<section class="panel wizard-step" data-step="'.e($key).'" data-phase="'.$stage.'"><h2>'.e(t($title)).'</h2><fieldset'.(!$editable||!$open?' disabled':'').'>';}
function mclose():void{echo '</fieldset></section>';}
function mg(int $n):string{return number_format($n,0,',','.').' gp';}
$names=['h'=>$m['home_name'],'a'=>$m['away_name']];
?>
<!doctype html><html lang="<?=e(app_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e(t('Partita e referto'))?> · <?=e($m['home_name'])?> / <?=e($m['away_name'])?></title><link rel="stylesheet" href="style.css"><link rel="stylesheet" href="restyle.css?v=7"><link rel="stylesheet" href="match.css?v=12"><script src="match.js?v=16" defer></script></head><body>
<?php $navSection='leagues';require dirname(__DIR__).'/src/site-header.php'; ?><main>
<a class="back" href="index.php?league=<?=(int)$m['league_id']?>"><?=e(t('Torna alla lega'))?></a>
<section class="hero match-hero"><p class="eyebrow"><?=e($m['league_name'])?> · <?=e(t('Giornata'))?> <?=(int)$m['round_no']?></p><h1><?=e($m['home_name'])?><span class="match-vs">vs</span><?=e($m['away_name'])?></h1><p><?=e(t('Per ogni tiro puoi inserire il risultato dei dadi fisici o scegliere Automatizza.'))?></p></section>
<?php if(!$canEdit):?><p class="notice"><?=e(t('Accedi come allenatore della partita o organizzatore.'))?> <a href="index.php#accesso"><?=e(t('Accedi'))?></a></p><p><?=$m['home_score']===null?e(t('Da giocare')):e($m['home_score']).' : '.e($m['away_score'])?></p>
<?php elseif(!$ready):?><p class="notice"><?=e(t('Aggiornamento database necessario per la gestione delle partite.'))?></p>
<?php elseif($legacy):?><p class="notice"><?=e(t('Risultato già registrato: il vecchio referto resta in sola lettura.'))?></p><h2><?=e($m['home_score'])?> : <?=e($m['away_score'])?></h2>
<?php else:?>
<div id="match-app" data-config="<?=e(json_encode($configJson,JSON_THROW_ON_ERROR))?>">
<div class="match-toolbar"><strong><?=e(t(['scheduled'=>'Da aprire','pre'=>'Pre-partita','live'=>'Referto in corso','post'=>'Post-partita','review'=>'In attesa del master','closed'=>'Referto definitivo'][$phase]))?><?php if($phase!=='scheduled'):?> · <?=e(t(['guided'=>'Guidato','free'=>'Libero','posthumous'=>'Postumo'][$mode]))?><?php endif ?></strong><span id="save-status" role="status" aria-live="polite"><?=e(t($phase==='scheduled'?'Scegli una modalità e apri il referto.':($phase==='closed'?'Partita completata.':'La bozza viene salvata automaticamente.')))?></span><div class="match-toolbar-actions"><?php if($editable):?><button type="button" class="quiet" data-save-now<?=$phase==='scheduled'?' disabled':''?>><?=e(t('Salva bozza ora'))?></button><?php endif ?><?php if($canReset):?><button type="button" class="quiet" data-action="reset"><?=e(t('Reset referto'))?></button><?php endif ?><button type="button" class="quiet" id="download-draft"><?=e(t('Scarica copia del referto'))?></button></div></div>
<p id="match-error" class="notice error" role="alert" hidden></p>
<div id="transition-confirm" class="notice" hidden><p id="transition-confirm-text"><?=e(t('Confermi il passaggio? La fase completata non sarà più modificabile.'))?></p><button type="button" id="confirm-phase"><?=e(t('Conferma passaggio'))?></button> <button type="button" class="quiet" id="cancel-phase"><?=e(t('Annulla'))?></button></div>
<div id="cache-conflict" class="notice" hidden><p><?=e(t('Esiste una versione diversa sul server. La tua bozza è conservata: scaricala prima di caricare la versione aggiornata.'))?></p><button type="button" id="use-server" class="quiet"><?=e(t('Carica versione server'))?></button></div>
<nav class="wizard-nav" aria-label="<?=e(t('Fasi della partita'))?>">
<?php foreach($navSteps as $key=>$label):?><button type="button" class="quiet" data-go="<?=$key?>"><?=e(t($label))?></button><?php endforeach ?></nav>
<noscript><p class="notice error"><?=e(t('Attiva JavaScript per compilare e salvare il referto.'))?></p></noscript>
<form id="match-form" autocomplete="off">
<?php mopen('begin','scheduled','Apri il referto');?><p><?=e(t('Apri il referto per iniziare a compilare. Il risultato e gli effetti della partita saranno applicati solo alla convalida finale.'))?></p><?php if($phase==='scheduled'):?><label><?=e(t('Modalità del referto'))?><select id="report-mode"><option value="guided"><?=e(t('Guidato · una fase alla volta'))?></option><option value="free"><?=e(t('Libero · compila le sezioni nell’ordine che preferisci'))?></option><?php if($comm):?><option value="posthumous"><?=e(t('Postumo · compila e conferma il master'))?></option><?php endif ?></select></label><button type="button" data-action="begin"><?=e(t('Apri il referto'))?></button><?php endif ?><?php mclose();
mopen('fans','pre','Tifosi');?><p><?=e(t('Ogni allenatore tira un D3: il risultato si somma ai Tifosi Sfegatati.'))?></p><div class="grid"><?php foreach($names as $side=>$name):?><div><h3><?=e($name)?></h3><p><?=e(t('Tifosi Sfegatati'))?>: <?=(int)($report['snapshot'][$side]['state']['fans']??$states[$side]['fans'])?></p><?php mdie($side.'_fans_d3','Risultato D3',3);?></div><?php endforeach ?></div><?php if($phase==='pre'):?><button type="button" class="quiet" data-roll="fans"><?=e(t('Automatizza i D3 dei tifosi'))?></button><?php endif ?><?php mclose();
mopen('weather','pre','Meteo');?><p><?=e(t('Ogni allenatore tira un D6. Sommate i due risultati per determinare il meteo.'))?></p><div class="grid"><?php foreach($names as $side=>$name):?><div><h3><?=e($name)?></h3><?php mdie($side.'_weather_d6','Risultato D6',6);?></div><?php endforeach ?></div><output id="weather-result"><?=e(t($report['snapshot']['weather']??''))?></output><?php if($phase==='pre'):?><button type="button" class="quiet" data-roll="weather"><?=e(t('Automatizza i D6 del meteo'))?></button><?php endif ?><?php mclose();
mopen('journeys','pre','Journeymen');?><p><?=e(t('I Journeymen completano automaticamente gli undici giocatori disponibili. Partecipano al referto e possono essere ingaggiati nel post-partita conservando gli SPP. Hanno Loner (4+) durante questa partita.'))?></p><div class="grid"><?php foreach($names as $side=>$name):$s=$report['snapshot'][$side]['state']??$states[$side];$needed=max(0,11-count(array_filter($states[$side]['players'],fn($p)=>$p['status']==='active')));$choices=[];foreach($rosters[$side]['positions'] as $i=>$p)if($p['limit']===16 && str_contains($p['keywords'],'Lineman'))$choices[$i]=$p['name'].' · '.mg($p['cost']);?><div><h3><?=e($name)?></h3><p><?=e(t('Giocatori da integrare'))?>: <?=$phase==='pre'?$needed:count(array_filter($s['players'],fn($p)=>!empty($p['journeyman'])))?></p><?php if($choices):ms($side.'_journey','Posizione dei Journeymen',$choices,array_key_first($choices));else:?><p><?=e(t('Nessuna posizione Lineman 0–16 disponibile.'))?></p><?php endif ?><p>CTV: <?=mg(team_values($s,$rosters[$side])['ctv'])?></p></div><?php endforeach ?></div><?php mclose();
mopen('inducements','pre','Incentivi');?><p><?=e(t('Spende prima la squadra con CTV più alto. Il fondo cassa avversario è la differenza di CTV più questa spesa. La squadra con CTV inferiore può aggiungere fino a 50.000 gp; a CTV uguali non si spende tesoreria. Il fondo non usato va perso.'))?></p><p><?=e(t('Scegli quantità e giocatori: il costo viene calcolato automaticamente. I risultati delle Preghiere e degli Esordienti Ribelli si inseriscono dai dadi fisici oppure con Automatizza.'))?></p>
<div class="grid inducement-sides"><?php foreach($names as $side=>$name):$positions=[];foreach($rosters[$side]['positions'] as $ix=>$pos)$positions[$ix]=$pos['name'].' · '.mg($pos['cost']+30000);$skills=[];foreach(skill_data() as $skillName=>$skill)$skills[$skillName]=$skillName;ksort($skills,SORT_NATURAL|SORT_FLAG_CASE);?><div class="inducement-side"><h3><?=e($name)?></h3><p><?=e(t('Tesoreria disponibile'))?>: <?=mg($states[$side]['treasury'])?></p><?php mn($side.'_spend','Spesa dalla tesoreria (gp)',0,10000000,0);?><div class="inducement-list"><div class="inducement-row inducement-head"><strong><?=e(t('Incentivo'))?></strong><strong><?=e(t('Costo unitario'))?></strong><strong><?=e(t('Quantità'))?></strong></div><?php foreach($inducementCatalog[$side] as $indId=>$ind):if($ind['max']<1)continue;$key=$side.'_ind_'.$indId;?><label class="inducement-row"><span><?=e(t($ind['name']))?></span><span><?=mg($ind['cost'])?></span><select name="<?=e($key)?>" data-inducement="<?=$side?>" aria-label="<?=e(t('Quantità di {name}',['name'=>t($ind['name'])]))?>"><?php for($qty=0;$qty<=$ind['max'];$qty++):?><option value="<?=$qty?>"<?=((string)($d[$key]??'0')===(string)$qty?' selected':'')?>><?=$qty?></option><?php endfor ?></select></label><?php endforeach ?></div>
<details class="inducement-detail" data-prayers="<?=$side?>"><summary><?=e(t('Risultati delle Preghiere per Nuffle'))?></summary><div class="stat-grid"><?php for($i=1;$i<=3;$i++)mdie($side.'_prayer_'.$i.'_d16',t('Preghiera {number}: D16',['number'=>$i]),16,false);?></div><?php if($phase==='pre'):?><button type="button" class="quiet" data-roll="prayers_<?=$side?>"><?=e(t('Automatizza le Preghiere'))?></button><?php endif ?></details>
<details class="inducement-detail" data-rookies="<?=$side?>"><summary><?=e(t('Esordienti Ribelli: 2D3+1'))?></summary><div class="stat-grid"><?php for($i=1;$i<=2;$i++)mdie($side.'_rookies_d3_'.$i,t('D3 {number}',['number'=>$i]),3,false);?></div><?php if($phase==='pre'):?><button type="button" class="quiet" data-roll="rookies_<?=$side?>"><?=e(t('Automatizza i D3 degli Esordienti'))?></button><?php endif ?></details>
<details class="inducement-detail"><summary><?=e(t('Giocatori Mercenari (0–3)'))?></summary><p><?=e(t('Ogni Mercenario costa il prezzo della posizione più 30.000 gp. Una Abilità Primaria costa altri 50.000 gp.'))?></p><?php for($i=1;$i<=3;$i++):?><div class="grid"><?php moptional($side.'_merc_'.$i.'_position',t('Mercenario {number}: posizione',['number'=>$i]),$positions);moptional($side.'_merc_'.$i.'_skill',t('Mercenario {number}: Abilità Primaria',['number'=>$i]),$skills);?></div><?php endfor ?></details>
<?php if($states[$side]['stars']??[]):?><p><?=e(t('Star Player già sotto contratto'))?>: <?=e(implode(', ',array_column($states[$side]['stars'],'name')))?></p><?php endif ?><?php if(count($states[$side]['stars']??[])<2):moptional($side.'_star_1','Nuovo Star Player 1',$starChoices[$side]);if(count($states[$side]['stars']??[])<1)moptional($side.'_star_2','Nuovo Star Player 2',$starChoices[$side]);endif ?>
<?php mt($side.'_inducements','Note sugli incentivi');?><output id="<?=$side?>-inducement-budget"></output><output id="<?=$side?>-inducement-cost"></output></div><?php endforeach ?></div><p class="muted"><?=e(t('Gli Star Player confermati dopo la partita si pagano di nuovo per intero, in anticipo. Gli altri incentivi durano solo per questa partita.'))?></p><?php mclose();
mopen('kick','pre','Calcio iniziale');?><p><?=e(t('Tirate un D6 ciascuno, ripetendo i pareggi. Chi ottiene il risultato più alto sceglie la squadra che calcia.'))?></p><div class="grid"><?php foreach($names as $side=>$name):?><div><h3><?=e($name)?></h3><?php mdie($side.'_kick_d6','Risultato D6',6);?></div><?php endforeach ?></div><?php ms('kicking','Squadra che calcia',$names);?><?php if($phase==='pre'):?><button type="button" class="quiet" data-roll="kick"><?=e(t('Automatizza il tiro per il calcio'))?></button><?php endif ?><p><?=e(t('Aprendo la partita le rose restano bloccate fino alla convalida del referto.'))?></p><?php if($phase==='pre'):?><button type="button" data-action="start"><?=e(t('Conferma pre-partita e inizia'))?></button><?php endif ?><?php mclose();
mopen('report','live','Referto durante la partita');?><p><?=e(t('Durante il gioco registra touchdown, ferite che danno SPP e le altre azioni. Gli esiti degli infortuni si completano nel post-partita.'))?></p><p><?=e(t('Applica gli effetti degli incentivi sul campo e annota nel diario gli usi e gli eventi rilevanti. I bonus SPP da Preghiere si registrano nei dettagli del giocatore.'))?></p>
<div class="match-team-grid match-report-teams">
<?php foreach($names as $side=>$name):$s=$report['snapshot'][$side]['state']??$states[$side];?><section class="match-team-column match-report-team"><h3><?=e($name)?></h3><?php $indItems=$report['snapshot'][$side]['inducements']['items']??[];if($indItems):?><p><?=e(t('Incentivi attivi'))?>: <?php $parts=[];foreach($indItems as $item)$parts[]=$item['count'].' × '.t($item['name']);echo e(implode(' · ',$parts));?></p><?php foreach($indItems['prayers']['rolls']??[] as $roll):?><p><?=e(t('Preghiera {number}: {result}',['number'=>$roll,'result'=>t(match_prayer_names()[$roll])]))?></p><?php endforeach;endif ?><div class="grid"><?php mn($side.'_score','Touchdown della squadra',0,99,0);ms($side.'_stall','È stato rilevato Stallo?',['0'=>t('No'),'1'=>t('Sì')],'0');?></div><div class="match-players"><?php foreach($s['players'] as $pid=>$p):if($p['status']!=='active')continue;$prefix=$side.'_p'.$pid;?><div class="match-player"><div class="match-player-head"><div><strong>#<?=(int)$p['number']?> <?=e($p['name'])?></strong><small><?=e($rosters[$side]['positions'][$p['position']]['name'])?></small></div><div class="match-quick"><button type="button" class="quiet" data-add="<?=$prefix?>_td" aria-label="<?=e(t('Aggiungi touchdown a {player}',['player'=>$p['name']]))?>">+ TD</button><button type="button" class="quiet" data-add="<?=$prefix?>_cas" aria-label="<?=e(t('Aggiungi ferita a {player}',['player'=>$p['name']]))?>">+ CAS</button><span data-count="<?=$prefix?>"></span></div></div><details><summary><?=e(t('Dettagli, statistiche e ferite'))?></summary><div class="stat-grid"><?php foreach(['td'=>'Touchdown','cas'=>'Ferite che assegnano SPP','completions'=>'Passaggi completi','throws'=>'Lanci superbi riusciti','landings'=>'Atterraggi riusciti','interceptions'=>'Intercetti'] as $stat=>$label)mn($prefix.'_'.$stat,$label,0,99,0);if(array_intersect([11,12,13],$report['snapshot'][$side]['inducements']['items']['prayers']['rolls']??[]))mn($prefix.'_prayer_spp','SPP extra da Preghiere (presa, folla, fallo)',0,99,0);?></div></details></div><?php endforeach ?></div><?php foreach($report['snapshot'][$side]['stars']??[] as $starId=>$star):$starPrefix=$side.'_star_'.$starId;?><div class="match-player"><strong><?=e($star['name'])?> · Star Player</strong><div class="stat-grid"><?php mn($starPrefix.'_td','Touchdown',0,99,0);mn($starPrefix.'_cas','Ferite',0,99,0);?></div><small><?=e(t('Gli Star Player non guadagnano SPP e non partecipano al tiro MVP.'))?></small></div><?php endforeach ?></section><?php endforeach ?></div>
<?php mt('live_notes','Diario: drive, tiri Kick-off, cure ed eventi particolari');if($phase==='live'):?><button type="button" data-action="finish_live"><?=e(t('Termina il gioco e apri il post-partita'))?></button><?php endif ?><?php mclose();
require __DIR__.'/match-special-controls.php';
mopen('casualties','post','Esiti delle ferite');?>
<p><?=e(t('Indica quante ferite ha subito ogni giocatore. Scegli i risultati dei dadi tirati al tavolo oppure automatizza tutti i tiri dei giocatori selezionati. Ogni ferita riceve un tiro separato.'))?></p>
<div class="match-team-grid match-casualty-teams">
<?php foreach($names as $side=>$name):$s=$report['snapshot'][$side]['state']??$states[$side];?>
<section class="match-team-column"><h3><?=e($name)?></h3>
<?php foreach($s['players'] as $pid=>$p):if($p['status']!=='active')continue;$prefix=$side.'_p'.$pid;?>
<details class="match-player" data-casualty-player="<?=$prefix?>"><summary>#<?=(int)$p['number']?> <?=e($p['name'])?><span data-casualty-summary><?=e(casualty_player_summary($d,$prefix,$p))?></span></summary>
<?php ms($prefix.'_injury_count','Ferite subite',['0'=>'0','1'=>'1','2'=>'2','3'=>'3','4'=>'4'],'0');$legacyNi=(int)$p['ni'];
for($ix=1;$ix<=4;$ix++):$suffix=$ix===1?'':'_'.$ix;$injuryKey=$prefix.'_injury'.$suffix.'_d16';$oldRoll=(string)($d[$injuryKey]??'');$oldIgnored=($d[$prefix.'_healed'.$suffix]??'')==='1';$finalBand=ctype_digit($oldRoll)?match_casualty_band((int)$oldRoll+$legacyNi):$oldRoll;?>
<div class="injury-entry" data-injury-for="<?=$prefix?>" data-injury-number="<?=$ix?>" <?=$ix>1?'hidden':''?>><h4><?=e(t('Infortunio {number}',['number'=>$ix]))?></h4>
<div class="casualty-fields"><?php casualty_select($injuryKey,$legacyNi,$oldIgnored);?><div class="casualty-characteristic" data-casualty-detail><?php casualty_characteristic($prefix.'_injury'.$suffix.'_d6');?></div></div>
</div>
<?php if(!$oldIgnored && $finalBand==='serious_injury')$legacyNi++;endfor ?>
</details>
<?php endforeach ?></section>
<?php endforeach ?>
</div>
<?php if($phase==='post'):?><button type="button" class="quiet" data-roll="casualties"><?=e(t('Automatizza le ferite indicate'))?></button><?php endif ?>
<?php mclose();
 mopen('awards','post','Incassi, MVP e tifosi');?>
<section class="panel reference-card" aria-labelledby="match-winnings-title">
    <div class="card-heading"><h3 id="match-winnings-title"><?=e(t('Incassi'))?></h3></div>
    <table class="match-awards-table" aria-labelledby="match-winnings-title">
        <colgroup><col class="report-label-column"><col><col></colgroup>
        <thead>
            <tr><th aria-hidden="true"></th><?php foreach($names as $name): ?><th scope="col"><?=e($name)?></th><?php endforeach ?></tr>
        </thead>
        <tbody>
            <tr>
                <th scope="row"><?=e(t('Stallo'))?></th>
                <?php foreach($names as $side=>$name):
                    $stallRecorded=($d[$side.'_stall']??'0')==='1';
                    $sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);
                ?>
                    <td data-stall-side="<?=$side?>">
                        <span data-stall-recorded <?=$stallRecorded?'':'hidden'?>><?=e(t('Già registrato'))?></span>
                        <fieldset data-stall-post <?=$stallRecorded?'hidden disabled':''?>>
                            <select name="<?=$side?>_stall_post" aria-label="<?=e(t('Stallo di {team}',['team'=>$name]))?>" <?=$sideLocked?'disabled':''?>>
                                <option value="0"><?=e(t('No'))?></option>
                                <option value="1" <?=($d[$side.'_stall_post']??'0')==='1'?'selected':''?>><?=e(t('Sì'))?></option>
                            </select>
                        </fieldset>
                    </td>
                <?php endforeach ?>
            </tr>
            <tr>
                <th scope="row"><?=e(t('Calcolo incasso'))?></th>
                <?php foreach($names as $side=>$name): ?><td id="<?=$side?>-winnings-formula">—</td><?php endforeach ?>
            </tr>
            <tr>
                <th scope="row"><?=e(t('Incasso'))?></th>
                <?php foreach($names as $side=>$name): ?><td><output id="<?=$side?>-winnings">—</output></td><?php endforeach ?>
            </tr>
        </tbody>
    </table>
    <p class="muted match-winnings-note"><?=e(t('(Afflusso ÷ 2 + touchdown + 1 in assenza di stallo) × 10.000 gp'))?></p>
</section>
<div class="grid match-awards">
<?php foreach($names as $side=>$name):
    $choices=[];
    foreach(($report['snapshot'][$side]['state']??$states[$side])['players'] as $pid=>$player){
        if($player['status']==='active')$choices[$pid]='#'.$player['number'].' '.$player['name'];
    }
    $mvpMode=match_mvp_mode($d,$side);
    $rolled=isset($report['roll_log']['mvp_'.$side]) || isset($report['roll_log']['mvp']['values'][$side.'_mvp_d6']);
    $sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);
?>
    <section class="match-award-side" data-mvp-side="<?=$side?>">
        <h3><?=e($name)?></h3>
        <fieldset <?=$sideLocked?'disabled':''?>>
            <label>
                <?=e(t('Assegnazione MVP'))?>
                <select name="<?=$side?>_mvp_mode" data-mvp-mode <?=$rolled?'disabled':''?>>
                    <option value="direct" <?=$mvpMode==='direct'?'selected':''?>><?=e(t('Assegnazione diretta'))?></option>
                    <option value="dice" <?=$mvpMode==='dice'?'selected':''?>><?=e(t('Assegnazione automatica (D6)'))?></option>
                </select>
            </label>
            <fieldset data-mvp-panel="direct" <?=$mvpMode!=='direct'?'hidden disabled':''?>>
                <?php ms($side.'_mvp_player','Giocatore MVP',$choices); ?>
            </fieldset>
            <fieldset data-mvp-panel="dice" <?=$mvpMode!=='dice'?'hidden disabled':''?>>
                <div class="stat-grid match-mvp-candidates">
                    <?php for($face=1;$face<=6;$face++)ms($side.'_mvp_'.$face,t('Candidato MVP · faccia {face}',['face'=>$face]),$choices); ?>
                </div>
                <div class="match-mvp-die">
                    <?php mdie($side.'_mvp_d6','MVP: risultato D6',6); ?>
                    <?php if($phase==='post'): ?>
                        <button type="button" class="quiet" data-roll="mvp_<?=$side?>" data-mvp-roll <?=$rolled?'disabled':''?>><?=e(t('Randomizza risultato'))?></button>
                    <?php endif ?>
                </div>
                <output data-mvp-result aria-live="polite" hidden></output>
            </fieldset>
        </fieldset>
    </section>
<?php endforeach ?>
</div>
<section class="panel reference-card" aria-labelledby="match-fans-title">
    <div class="card-heading"><h3 id="match-fans-title"><?=e(t('Tifosi'))?></h3></div>
    <table class="match-awards-table" aria-labelledby="match-fans-title">
        <colgroup><col class="report-label-column"><col><col></colgroup>
        <thead>
            <tr><th aria-hidden="true"></th><?php foreach($names as $name): ?><th scope="col"><?=e($name)?></th><?php endforeach ?></tr>
        </thead>
        <tbody>
            <tr>
                <th scope="row"><?=e(t('Fattore Tifosi'))?><small><?=e(t('Tifosi Sfegatati + D3'))?></small></th>
                <?php foreach($names as $side=>$name): ?><td id="<?=$side?>-match-fans">—</td><?php endforeach ?>
            </tr>
            <tr>
                <th scope="row"><?=e(t('Afflusso dei Tifosi'))?></th>
                <td colspan="2"><span id="match-attendance">—</span><small id="match-spectators"></small></td>
            </tr>
        </tbody>
    </table>
    <h4 id="match-dedicated-fans-title"><?=e(t('Aggiornamento Tifosi Sfegatati'))?></h4>
    <p id="match-dedicated-fans-draw" hidden><?=e(t('Pareggio. I Tifosi Sfegatati restano invariati.'))?></p>
    <fieldset id="match-dedicated-fans-rolls" aria-labelledby="match-dedicated-fans-title">
        <div class="grid">
            <?php foreach($names as $side=>$name): ?>
                <fieldset <?=!empty($report['snapshot']['_roster_locks'][$side])?'disabled':''?>>
                    <h4><?=e($name)?></h4>
                    <?php mdie($side.'_fans_post_d6','Tifosi Sfegatati: D6',6,false); ?>
                </fieldset>
            <?php endforeach ?>
        </div>
        <?php if($phase==='post'): ?><button type="button" class="quiet" data-roll="fans_post"><?=e(t('Automatizza i D6 dei tifosi'))?></button><?php endif ?>
    </fieldset>
</section>
<?php mclose();
 mopen('advancements','post','Avanzamenti dei giocatori');?><p><?=e(t('Gli SPP della partita sono già conteggiati. Puoi conservarli, ma se bastano per un aumento di caratteristica devi effettuare un avanzamento. I Journeymen possono avanzare qui; se li ingaggi, pagherai anche l’aumento del loro valore.'))?></p>
<div class="match-team-grid match-advancement-teams">
<?php foreach($names as $side=>$name):$snapState=$report['snapshot'][$side]['state']??$states[$side];$r=$rosters[$side];$own=$comm || ($me && (int)$me['id']===(int)$m[$side==='h'?'home_user':'away_user']);$sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);?>
<section class="match-team-column"><h3><?=e($name)?></h3><fieldset <?=$own && !$sideLocked?'':'disabled'?>>
<?php if(isset($invalidAutoAdvance[$side])):$invalid=$invalidAutoAdvance[$side];?><div class="notice error"><p><?=e(t('Tiro automatico non valido per {player}, avanzamento {number}: {skill}. Riparalo nella sezione Avanzamenti.',['player'=>$invalid['player'],'number'=>$invalid['slot'],'skill'=>$invalid['invalid'][0]['skill']]))?></p><?php if($own && !$sideLocked):?><button type="button" data-action="repair_advance_roll" data-side="<?=$side?>"><?=e(t('Ripara il tiro automatico'))?></button><?php endif ?></div><?php endif ?>
<?php foreach($snapState['players'] as $pid=>$p):if(in_array($p['status'],['dead','fired','tr'],true))continue;require dirname(__DIR__).'/src/match-advancement-controls.php';endforeach ?>
</fieldset></section>
<?php endforeach ?>
</div>
<?php mclose();
 mopen('management','post','Rosa post-partita');?><p><?=e(t('Dopo la vincita e gli avanzamenti, completa gli ingaggi, i licenziamenti e le scelte di staff. Gli acquisti vengono pagati prima degli Errori Costosi.'))?></p>
 <?php if($phase==='pre'):?><p class="notice"><?=e(t('Conferma la pre-partita e termina il gioco prima di gestire la rosa.'))?></p><?php elseif($phase==='live' && $editable):?><p class="notice"><?=e(t('Termina la fase di gioco per sbloccare gli acquisti post-partita.'))?></p><button type="button" data-action="finish_live"><?=e(t('Termina il gioco e apri il post-partita'))?></button><?php endif ?>
 <?php foreach($names as $side=>$name):$snapState=$report['snapshot'][$side]['state']??$states[$side];$own=$comm || ($me && (int)$me['id']===(int)$m[$side==='h'?'home_user':'away_user']);$sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);?><div class="match-roster-side"><h3><?=e($name)?> <output class="roster-money" id="<?=$side?>-roster-money" aria-live="polite"><?=e(t('Cassa residua'))?>: <?=mg((int)$snapState['treasury'])?></output></h3><fieldset <?=$phase==='post' && $own && !$sideLocked?'':'disabled'?>>
 <details><summary><?=e(t('Ingaggia nuovi giocatori'))?></summary><p class="muted"><?=e(t('Lascia vuoti nome e numero per usare posizione e primo numero libero. Gli ingaggi avvengono prima dei licenziamenti.'))?></p>
 <?php for($slot=1;$slot<=16;$slot++):$prefix=$side.'_hire_'.$slot.'_';$used=($d[$prefix.'position']??'')!=='';?><div class="stat-grid match-hire-row" data-hire-row="<?=$side?>" <?=!$used && $slot>1?'hidden':''?>><label><?=e(t('Posizione'))?><select name="<?=$prefix?>position"><option value=""><?=e(t('Nessuno'))?></option><?php foreach($rosters[$side]['positions'] as $index=>$pos):?><option value="<?=$index?>" <?=($d[$prefix.'position']??'')===(string)$index?'selected':''?>><?=e($pos['name'])?> · <?=mg((int)$pos['cost'])?></option><?php endforeach ?></select></label><label><?=e(t('Nome'))?><input name="<?=$prefix?>name" maxlength="80" value="<?=e($d[$prefix.'name']??'')?>"></label><?php mn($prefix.'number','Numero',1,99,'',false);?></div><?php endfor ?><button type="button" class="quiet" data-add-hire="<?=$side?>"><?=e(t('Aggiungi un altro giocatore'))?></button></details>
 <details><summary><?=e(t('Licenzia giocatori'))?></summary><p class="muted"><?=e(t('I licenziamenti non restituiscono il costo del giocatore. Devono restare almeno undici giocatori disponibili.'))?></p><div class="stat-grid"><?php foreach($snapState['players'] as $pid=>$player):if(!empty($player['journeyman']) || in_array($player['status'],['dead','fired'],true))continue;mchoice_raw_label($side.'_fire_'.$pid,'#'.$player['number'].' '.$player['name'],['0'=>t('Mantieni'),'1'=>t('Licenzia')],'0');endforeach ?></div></details>
 <details><summary><?=e(t('Ritiro temporaneo'))?></summary><p class="muted"><?=e(t('Puoi mettere in ritiro temporaneo un giocatore che ha subito una riduzione permanente. Occupa ancora un posto nella rosa, ma non contribuisce al valore di squadra e non gioca nella stagione in corso.'))?></p><div class="stat-grid"><?php foreach($snapState['players'] as $pid=>$player):if(!empty($player['journeyman']) || in_array($player['status'],['dead','fired','tr'],true))continue;mchoice_raw_label($side.'_retire_'.$pid,'#'.$player['number'].' '.$player['name'],['0'=>t('Mantieni in rosa'),'1'=>t('Ritira per la stagione')],'0');endforeach ?></div></details>
 <details><summary><?=e(t('Staff e reroll'))?></summary><div class="stat-grid"><?php foreach(['rerolls'=>['Reroll',8],'assistants'=>['Assistenti',6],'cheerleaders'=>['Cheerleader',6]] as $kind=>[$label,$max]):mn($side.'_staff_'.$kind,$label,0,$max,$snapState[$kind]);endforeach;mchoice_raw_label($side.'_staff_apothecary',t('Apotecario'),$rosters[$side]['apothecary']?['0'=>t('No'),'1'=>t('Sì')]:['0'=>t('No')],(string)$snapState['apothecary']);?></div><p class="muted"><?=e(t('I nuovi reroll costano il doppio; durante la lega non possono essere rimossi.'))?></p></details>
 <?php $journeys=array_filter($snapState['players'],fn($p)=>!empty($p['journeyman']) || !empty($p['special_recruit']));if($journeys):?><details open><summary><?=e(t('Journeymen e reclutamenti speciali'))?></summary><div class="stat-grid"><?php foreach($journeys as $pid=>$player):?><div><?php mchoice_raw_label($side.'_journey_keep_'.$pid,'#'.$player['number'].' '.$player['name'].(!empty($player['special_recruit'])?' · '.($player['special_recruit']==='undeath'?'Masters of Undeath':'Plague Ridden'):''),['leave'=>t('Lascia andare'),'keep'=>t('Ingaggia')],'leave');?><output data-journey-price="<?=$side?>_<?=$pid?>"></output></div><?php endforeach ?></div><p class="muted"><?=e(t('I giocatori ingaggiati conservano SPP e avanzamenti. Masters of Undeath è gratuito; Plague Ridden costa il valore corrente del Lineman. I Journeymen perdono Loner. Gli altri lasciano la squadra.'))?></p></details><?php endif ?>
 </fieldset><?php if($sideLocked):?><p class="notice"><?=e(t('Scelte di rosa confermate.'))?></p><?php elseif($phase==='post' && $own):?><button type="button" data-action="lock_roster" data-side="<?=$side?>"><?=e(t('Conferma scelte di rosa'))?></button><?php endif ?></div><?php endforeach ?>
 <?php if($rosterLocked):?><p class="notice"><?=e(t('Scelte di rosa confermate. Ora completa gli Errori Costosi.'))?></p><?php endif ?><?php mclose();
 mopen('expenses','post','Errori costosi e prossima partita');?><p><?=e(t('Dopo gli incassi e le scelte di rosa, con almeno 100.000 gp in tesoreria tirate un D6 per gli Errori Costosi. Inserite anche un D3 per un Incidente Minore oppure due D6 per una Catastrofe.'))?></p><div class="grid"><?php foreach($names as $side=>$name):$own=$comm || ($me && (int)$me['id']===(int)$m[$side==='h'?'home_user':'away_user']);$sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);$sideConfirmed=$report[$side==='h'?'home_confirmed_at':'away_confirmed_at'];$needsExpense=$sideLocked && ($rosterBanks[$side]??0)>=100000;?><div><h3><?=e($name)?></h3><output id="<?=$side?>-bank"></output><?php if($sideLocked && !$needsExpense):?><p class="muted"><?=e(t('Nessun tiro necessario'))?></p><?php else:?><fieldset <?=$own && $needsExpense && !$sideConfirmed?'':'disabled'?>><?php mdie($side.'_expenses_d6','Errori costosi: D6',6,false);mdie($side.'_expenses_d3','Incidente Minore: D3',3,false);mdie($side.'_safe_d6_1','Catastrofe: primo D6',6,false);mdie($side.'_safe_d6_2','Catastrofe: secondo D6',6,false);?></fieldset><?php endif ?><output id="<?=$side?>-expenses"></output></div><?php endforeach ?></div><p><?=e(t('Gli effetti saranno applicati dopo entrambe le conferme oppure dopo la convalida del master.'))?></p><?php if($phase==='post' && $rosterLocked && max($rosterBanks)>=100000 && !$report['home_confirmed_at'] && !$report['away_confirmed_at']):?><button type="button" class="quiet" data-roll="expenses"><?=e(t('Automatizza tutti i dadi degli Errori Costosi'))?></button><?php endif ?><?php mclose(); ?>
<?php if($hasStars):mopen('stars','post','Riconferma Star Player');?><p><?=e(t('Per ogni Star Player scegli se mantenerlo o lasciarlo. Per mantenerlo paghi l’intero ingaggio in anticipo dalla tesoreria finale. Se i fondi non bastano, lascerà automaticamente la rosa alla convalida.'))?></p>
<?php foreach($names as $side=>$name):if(empty($report['snapshot'][$side]['stars']))continue;$ownStar=$comm || ($me && (int)$me['id']===(int)$m[$side==='h'?'home_user':'away_user']);$sideLocked=!empty($report['snapshot']['_roster_locks'][$side]);$sideConfirmed=$report[$side==='h'?'home_confirmed_at':'away_confirmed_at'];?><h3><?=e($name)?></h3><fieldset <?=$ownStar && $sideLocked && !$sideConfirmed?'':'disabled'?>><?php foreach($report['snapshot'][$side]['stars'] as $starId=>$star):$decisionKey=$side.'_star_'.$starId.'_decision';?><div class="match-player" data-star-contract="<?=$side?>" data-star-cost="<?=(int)$star['cost']?>" data-star-name="<?=e($star['name'])?>"><strong><?=e($star['name'])?></strong><p><?=e(t('Costo intero del prossimo ingaggio'))?>: <?=mg((int)$star['cost'])?></p><?php ms($decisionKey,'Decisione',['keep'=>t('Riconferma'),'leave'=>t('Lascia la rosa')]);?><output data-star-status></output></div><?php endforeach ?></fieldset><?php endforeach ?><?php mclose();endif ?>
<section class="panel wizard-step" data-step="review" data-phase="<?=$phase==='review'?'review':'post'?>"><h2><?=e(t($mode==='posthumous' || $masterConfirmed?'Conferma del master':'Conferma dei due allenatori'))?></h2><fieldset <?=$editable && ($phase==='post' || $mode==='free' && in_array($phase,['pre','live'],true))?'':'disabled'?>><?php mt('post_notes','Note post-partita');?></fieldset>
<?php if($mode==='posthumous'):?><p><?=e(t('Il master inserisce il referto completo e lo convalida: il risultato e gli effetti vengono applicati subito.'))?></p>
<?php elseif($masterConfirmed):?><p><?=e(t('Il master ha convalidato il referto senza attendere le conferme degli allenatori.'))?></p>
<?php else:?><p><?=e(t('Ogni allenatore conferma il referto completo dopo il post-partita. Le assegnazioni aspettano entrambe le conferme.'))?></p><div class="grid"><?php foreach(['h'=>'home_confirmed_at','a'=>'away_confirmed_at'] as $side=>$key):?><p><strong><?=e($names[$side])?></strong>: <?=e(t($report[$key]?'Confermato':'In attesa di conferma'))?></p><?php endforeach ?></div>
<?php if($phase==='post' && $me && ((int)$me['id']===(int)$m['home_user'] && !$report['home_confirmed_at'] && !empty($report['snapshot']['_roster_locks']['h']) || (int)$me['id']===(int)$m['away_user'] && !$report['away_confirmed_at'] && !empty($report['snapshot']['_roster_locks']['a']))):?><button type="button" data-action="confirm"><?=e(t('Confermo il referto della mia squadra'))?></button><?php endif ?>
<?php if($phase==='post' && $comm && $rosterLocked):?><p><?=e(t('Se gli allenatori non possono confermare, il master può convalidare il referto completo e applicare subito il risultato e gli effetti.'))?></p><?php endif ?><?php endif ?>
<?php if($phase==='review'):?><p><?=e(t('Il referto è in attesa della decisione del master.'))?></p><p class="muted"><?=e(t('Il risultato e gli SPP saranno applicati alle squadre quando il master convalida il referto.'))?></p><?php if($comm):?><button type="button" class="quiet" data-action="reopen"><?=e(t('Riapri per correzioni'))?></button><?php endif ?><?php endif ?>
<?php if($comm && in_array($phase,['post','review'],true)):?><button type="button" class="quiet" data-go="final"><?=e(t('Continua al riepilogo'))?></button><?php endif ?></section>
<section class="wizard-step match-summary" data-step="final" data-phase="<?=$phase==='closed'?'closed':($phase==='review'?'review':'post')?>"><h2><?=e(t('Riepilogo del referto'))?></h2>
<?php if($phase==='review'):?><div class="notice"><p><?=e(t('Il risultato e gli SPP saranno applicati alle squadre quando il master convalida il referto.'))?></p><?php if($comm):?><button type="button" data-action="automate_assignment"><?=e(t('Convalida referto e aggiorna squadre'))?></button><?php endif ?></div><?php endif ?>
<?php if($phase==='post' && $comm):?><div class="notice"><p><?=e(t('La convalida del master applica risultato, SPP e modifiche alle squadre anche senza le conferme degli allenatori.'))?></p><?php if($rosterLocked && $summaryOutcome):?><button type="button" data-action="master_confirm"><?=e(t('Convalida referto e aggiorna squadre'))?></button><?php elseif($summaryPreviewError):?><p><?=e($summaryPreviewError)?></p><?php else:?><p><?=e(t('Conferma prima le scelte di rosa post-partita.'))?></p><?php endif ?></div><?php endif ?>
<?php if(!$summaryOutcome):?><p><?=e(t('Il riepilogo comparirà quando il referto sarà completo.'))?></p>
<?php else:?>
<?php if($phase==='closed' && ($summaryOutcome['settlement']??'')==='manual'):?><p class="notice"><?=e(t('Il master ha convalidato il risultato. Le modifiche alle rose e alle tesorerie devono essere registrate manualmente.'))?></p><?php endif ?>
<?php require dirname(__DIR__).'/src/match-summary.php'; ?>
<?php if($phase==='closed'):?><button type="button" class="quiet" id="print-report"><?=e(t('Stampa referto'))?></button><?php endif ?>
<?php endif ?></section>
</form><div class="wizard-controls"><button type="button" class="quiet" id="step-prev"><?=e(t('Indietro'))?></button><button type="button" id="step-next"><?=e(t('Continua'))?></button><?php if($editable):?><button type="button" class="quiet" id="save-now" data-save-now<?=$phase==='scheduled'?' disabled':''?>><?=e(t('Salva bozza ora'))?></button><?php endif ?><?php if($canReset):?><button type="button" class="quiet" id="reset-report" data-action="reset"><?=e(t('Reset referto'))?></button><?php endif ?></div>
</div>
<?php endif ?></main></body></html>
