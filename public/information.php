<?php
require dirname(__DIR__).'/src/bootstrap.php';
require_once dirname(__DIR__).'/src/team-domain.php';

$sections=[
 'teams'=>'Squadre',
 'skills'=>'Skill',
 'tables'=>'Tabelle',
 'pre-match'=>'Procedura Prepartita',
 'post-match'=>'Procedura Postpartita',
];
$section=$_GET['section']??'';
if(!is_string($section) || ($section!=='' && !isset($sections[$section]))){http_response_code(404);$section='';}
$rosterCatalog=$section==='teams'?roster_data():[];
if($rosterCatalog)uksort($rosterCatalog,'strnatcasecmp');
$skillCatalog=$section==='skills'?skill_data():[];
if($skillCatalog)uksort($skillCatalog,'strnatcasecmp');
$traitCatalog=$section==='skills'?array_diff_key(i18n_catalog('it','skills'),$skillCatalog):[];
if($traitCatalog)uksort($traitCatalog,'strnatcasecmp');
$tables=$section==='tables'?json_decode(file_get_contents(dirname(__DIR__).'/src/information-tables.json'),true,512,JSON_THROW_ON_ERROR):[];

function info_money(int $value):string{return number_format($value,0,',','.').' gp';}
function info_skill(string $name):string{
 $description=skill_description($name);
 $category=e(skill_category($name));
 if($description===null)return '<span class="skill-chip" data-category="'.$category.'">'.e($name).'</span>';
 return '<span class="skill-chip skill-chip-described" data-category="'.$category.'" tabindex="0" data-skill-description="'.e($description).'">'.e($name).'</span>';
}
function info_cell(string $value):string{
 $escaped=e(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'));
 return preg_replace('~&lt;br\s*/?&gt;~i','<br>',$escaped);
}
function info_stat(mixed $value,bool $target=false):string{return $value===null?'—':e($value).($target?'+':'');}
?>
<!doctype html><html lang="<?=e(app_locale())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($section===''?'Informazioni':$sections[$section])?> · Clubhouse</title><link rel="stylesheet" href="style.css?v=roster-5"><link rel="stylesheet" href="restyle.css?v=6"><link rel="stylesheet" href="information.css?v=2"><script defer src="information.js?v=2"></script><script defer src="skill-tooltips.js?v=1"></script></head><body>
<?php $navSection='information';require dirname(__DIR__).'/src/site-header.php'; ?>
<main class="information-page">
<div class="information-heading"><p class="eyebrow"><?=e(t('Glossario'))?></p><h1><?=e($section===''?'Informazioni':$sections[$section])?></h1><p><?=e(t('Regole e dati di riferimento per le partite di Blood Bowl.'))?></p></div>
<nav class="information-links" aria-label="Sezioni informazioni"><a href="information.php"<?=$section===''?' aria-current="page"':''?>>Indice</a><?php foreach($sections as $key=>$name):?><a href="information.php?section=<?=e($key)?>"<?=$section===$key?' aria-current="page"':''?>><?=e($name)?></a><?php endforeach ?></nav>

<?php if($section===''): ?>
<div class="information-grid information-index"><?php foreach($sections as $key=>$name):?><a class="panel information-index-card" href="information.php?section=<?=e($key)?>"><h2><?=e($name)?></h2><span>Apri la sezione →</span></a><?php endforeach ?></div>

<?php elseif($section==='teams'): ?>
<p class="information-note"><?=e(t('Consulta i roster disponibili nel catalogo ClubHouse.'))?></p>
<div class="filter-panel"><h2>Filtra le squadre</h2><p>Seleziona una o più squadre. Senza selezione sono visibili tutti i roster.</p><div class="filter-buttons" data-filters="teams" data-count-label="<?=e(t('squadre'))?>" data-count-suffix="<?=e(t('visibili'))?>"><?php foreach($rosterCatalog as $name=>$roster):?><button type="button" class="filter-button" data-filter="<?=e($name)?>" aria-pressed="false"><?=e($name)?></button><?php endforeach ?></div><p class="filter-count" role="status" aria-live="polite"></p></div>
<div class="information-grid" data-filter-grid="teams"><?php foreach($rosterCatalog as $name=>$roster):?><section class="panel roster-card" data-item="<?=e($name)?>"><div class="roster-card-heading"><h2><?=e($name)?></h2></div><div class="scroll"><table><thead><tr><th>Qtà</th><th>Posizione</th><th>Costo</th><th>MA</th><th>ST</th><th>AG</th><th>PA</th><th>AV</th><th>Skill e Tratti</th><th>Prim.</th><th>Second.</th></tr></thead><tbody><?php foreach($roster['positions'] as $position):?><tr><td>0–<?=e($position['limit'])?></td><td><strong><?=e($position['name'])?></strong><small><?=e($position['keywords'])?></small></td><td><?=info_money((int)$position['cost'])?></td><?php foreach(['ma','st','ag','pa','av'] as $stat):?><td><?=info_stat($position['stats'][$stat],in_array($stat,['ag','pa','av'],true))?></td><?php endforeach ?><td><div class="roster-skill-list"><?php foreach($position['skills'] as $skill):?><?=info_skill($skill)?><?php endforeach ?></div></td><td><?=e($position['primary'])?></td><td><?=e($position['secondary'])?></td></tr><?php endforeach ?></tbody></table></div><p class="roster-meta">Re-roll: <?=info_money((int)$roster['reroll'])?> · Medico: <?=$roster['apothecary']?'sì':'no'?></p><p class="roster-meta">Regole speciali: <?=e($roster['special']?:'Nessuna')?></p></section><?php endforeach ?></div>

<?php elseif($section==='skills'): ?>
<?php $skillGroups=['A'=>'Agility','D'=>'Devious','G'=>'General','M'=>'Mutation','P'=>'Passing','S'=>'Strength','T'=>'Tratti']; ?>
<p class="information-note"><?=e(t('Le Abilità e i Tratti mantengono i nomi inglesi. Seleziona un nome per leggere la sua descrizione.'))?></p>
<div class="filter-panel skill-filter-panel">
<h2><?=e(t('Filtra le Skill'))?></h2>
<p><?=e(t('Seleziona una o più abilità o tratti. Senza selezione sono visibili tutti.'))?></p>
<div class="skill-filter-groups" data-filters="skills" data-count-label="<?=e(t('voci'))?>" data-count-suffix="<?=e(t('visibili'))?>">
<?php foreach($skillGroups as $category=>$label): ?>
<div class="skill-filter-group"><h3><?=e(t($label))?></h3><div class="filter-buttons">
<?php foreach(($category==='T'?$traitCatalog:$skillCatalog) as $name=>$skill):if($category!=='T' && $skill['category']!==$category)continue; ?>
<button type="button" class="skill-chip skill-filter" data-filter="<?=e($name)?>" data-category="<?=e($category)?>" aria-pressed="false"><?=e($name)?></button>
<?php endforeach ?>
</div></div>
<?php endforeach ?>
</div><p class="filter-count" role="status" aria-live="polite"></p></div>
<div data-filter-grid="skills">
<?php foreach($skillGroups as $category=>$label): ?>
<section class="skill-section" data-filter-group><h2><?=e(t($label))?></h2><div class="information-grid">
<?php foreach(($category==='T'?$traitCatalog:$skillCatalog) as $name=>$skill):if($category!=='T' && $skill['category']!==$category)continue; ?>
<article class="panel skill-card" data-item="<?=e($name)?>"><h3><?=info_skill($name)?><?=($skill['elite']??false)?' <span class="elite-label">Élite</span>':''?></h3><p><?=e(skill_description($name)??'')?></p></article>
<?php endforeach ?>
</div></section>
<?php endforeach ?>
</div>

<?php elseif($section==='tables'): ?>
<p class="information-note"><?=e(t('Tabelle di consultazione delle regole, escluse le tabelle dei roster.'))?></p>
<div class="filter-panel"><h2>Filtra le tabelle</h2><p>Seleziona una o più tabelle. Senza selezione sono visibili tutte.</p><div class="filter-buttons" data-filters="tables" data-count-label="<?=e(t('tabelle'))?>" data-count-suffix="<?=e(t('visibili'))?>"><?php foreach($tables as $table):?><button type="button" class="filter-button" data-filter="<?=e($table['id'])?>" aria-pressed="false"><?=e($table['title'])?></button><?php endforeach ?></div><p class="filter-count" role="status" aria-live="polite"></p></div>
<div class="information-grid" data-filter-grid="tables"><?php foreach($tables as $table):?><section class="panel reference-card" data-item="<?=e($table['id'])?>"><div class="roster-card-heading"><h2><?=e($table['title'])?></h2></div><?php if($table['legend']):?><p class="table-caption"><?=e($table['legend'])?></p><?php endif ?><?php if($table['headers']):?><div class="scroll"><table><thead><tr><?php foreach($table['headers'] as $cell):?><th><?=info_cell($cell)?></th><?php endforeach ?></tr></thead><tbody><?php foreach($table['rows'] as $row):?><tr><?php foreach($row as $cell):?><td><?=info_cell($cell)?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div><?php endif ?><?php if($table['diagram']):?><div class="scroll"><pre class="table-diagram"><?=e($table['diagram'])?></pre></div><?php endif ?></section><?php endforeach ?></div>

<?php elseif($section==='pre-match'): ?>
<p class="information-note"><?=e(t('Sequenza Pre-partita in ordine. I passaggi 3 e 4 si applicano alle Partite di Lega.'))?></p>
<ol class="procedure-list">
<li class="panel"><h2>Tifosi</h2><p>Ogni allenatore tira un D3 per i Tifosi Occasionali e lo somma ai propri Dedicated Fans per determinare il Fattore Tifosi della squadra.</p></li>
<li class="panel"><h2>Meteo</h2><p>Tira 2D6 e consulta la Tabella delle Condizioni Meteo. La condizione risultante si applica dall’inizio della partita.</p></li>
<li class="panel"><h2>Ingaggiare Journeymen</h2><p>Nelle Partite di Lega, se una squadra non può schierare 11 giocatori, aggiunge Journeymen idonei fino ad arrivare a 11. Hanno Loner (4+) e il loro valore entra nel CTV.</p></li>
<li class="panel"><h2>Incentivi</h2><p>Nelle Partite di Lega, calcola il CTV dopo i Journeymen. La squadra con CTV più alto può spendere dalla Tesoreria; poi la squadra con CTV più basso riceve il Fondo Cassa secondo la differenza di CTV e la spesa avversaria, e può aggiungere fino a 50.000 gp dalla propria Tesoreria.</p></li>
<li class="panel"><h2>Determinare la squadra che calcia</h2><p>Gli allenatori tirano un dado: chi ottiene il risultato più alto sceglie se calciare o ricevere. Poi si procede all’inizio del Drive.</p></li>
</ol>

<?php elseif($section==='post-match'): ?>
<p class="information-note"><?=e(t('Sequenza Post-partita delle Partite di Lega. Completa i passaggi nell’ordine indicato.'))?></p>
<ol class="procedure-list">
<li class="panel"><h2>Risultato e vincite</h2><p>Registra esito e Touchdown, risolvi le Ferite dei giocatori coinvolti e calcola le vincite da aggiungere alla Tesoreria.</p></li>
<li class="panel"><h2>Dedicated Fans</h2><p>Se hai vinto, un D6 pari o superiore ai Dedicated Fans li aumenta di 1 (massimo 7). Se hai perso, un D6 inferiore li riduce di 1 (minimo 1). Un pareggio non li modifica.</p></li>
<li class="panel"><h2>Avanzamento dei giocatori</h2><p>Assegna gli SPP ottenuti e spendili per gli avanzamenti scelti o casuali secondo i costi e i limiti previsti.</p></li>
<li class="panel"><h2>Ingaggio, licenziamento e ritiro temporaneo</h2><p>Rimuovi i Morti; poi ingaggia nuovi giocatori, licenzia quelli desiderati, modifica lo Staff e infine valuta l’ingaggio dei Journeymen che hanno giocato. L’ingaggio precede il licenziamento: se il ruolo è già al limite, non puoi licenziare un giocatore e sostituirlo nello stesso postpartita. Un giocatore con Infortunio Permanente può andare in Ritiro Temporaneo secondo le condizioni della regola.</p></li>
<li class="panel"><h2>Errori Costosi</h2><p>Se in questa fase la Tesoreria contiene almeno 100.000 gp, tira un D6 e consulta la colonna corrispondente della Tabella degli Errori Costosi.</p></li>
<li class="panel"><h2>Preparazione per la prossima partita</h2><p>Aggiorna il roster e gli stati dei giocatori in vista della prossima Partita di Lega.</p></li>
</ol>
<?php endif ?>
</main><footer><span>Clubhouse · Blood Bowl</span><span><?=e(t('Informazioni e regole'))?></span></footer>
</body></html>
