<?php
$teamSummary = [];
$journeysLabel = 'Journeymen e reclutamenti speciali';
$staffLabels = ['rerolls'=>'Reroll', 'assistants'=>'Assistenti', 'cheerleaders'=>'Cheerleader', 'apothecary'=>'Apotecario'];
$contractLabels = ['retained'=>'Riconfermato e pagato', 'left'=>'Ha lasciato la rosa', 'insufficient'=>'Fondi insufficienti: ha lasciato la rosa'];
foreach (array_keys($names) as $side) {
    $snapshot = $report['snapshot'][$side];
    $result = $summaryOutcome[$side];
    $state = $result['state'];
    $changes = $result['roster_changes'] ?? [];
    $expenses = $result['expenses'] ?? null;
    $notes = trim($d[$side.'_inducements'] ?? '');
    $inducements = [];
    foreach ($snapshot['inducements']['items'] ?? [] as $item) {
        $inducements[] = $item['count'].' × '.t($item['name']).' ('.mg($item['cost']).')';
    }

    $journeys = array_merge($changes['journeymen'] ?? [], $changes['special_recruits'] ?? []);
    $staff = [];
    foreach ($changes['staff'] ?? [] as $kind => $count) {
        $staff[] = t($staffLabels[$kind]).' '.$count;
    }
    $contracts = [];
    foreach ($result['star_contracts'] ?? [] as $contract) {
        $line = $contract['name'].' · '.t($contractLabels[$contract['status']]);
        if ($contract['status'] === 'retained') {
            $line .= ' · −'.mg((int)$contract['cost']);
        }
        $contracts[] = $line;
    }
    $advances = [];
    foreach ($result['advancements'] ?? [] as $playerAdvances) {
        foreach ($playerAdvances as $advance) {
            $ability = $advance['advance']['skill'] ?? strtoupper($advance['advance']['stat']);
            $advances[] = $advance['name'].' · '.$ability.' · −'.(int)$advance['spp_spent'].' SPP · +'.mg((int)$advance['value_gained']);
        }
    }
    $values = team_values($state, $rosters[$side]);
    $statusCounts = array_count_values(array_column($state['players'], 'status'));
    $treasurySpent = (int)$snapshot['spent'];

    $teamSummary[$side] = [
        'Pre-partita' => [
            'Fattore Tifosi' => (int)$snapshot['factor'],
            'CTV' => mg((int)$snapshot['ctv']),
            'Cassa disponibile' => mg((int)$snapshot['state']['treasury'] + $treasurySpent),
            'Fondocassa' => mg((int)$snapshot['petty']),
            'Incentivi' => $inducements ?: t('Nessuno'),
            'Tesoreria spesa' => mg($treasurySpent),
            'Note sugli incentivi' => $notes !== '' ? $notes : null,
        ],
        'Incassi e tifosi' => [
            'Incasso' => mg($result['winnings']),
            'Ferite che assegnano SPP' => (int)$result['cas'],
            'Tifosi Sfegatati dopo la partita' => (int)$state['fans'],
            'Errori costosi' => $expenses ? t($expenses['kind']).($expenses['loss'] > 0 ? ' · −'.mg($expenses['loss']) : '') : null,
            'Tesoreria finale' => $expenses ? mg((int)$state['treasury']) : null,
        ],
        'Scelte di rosa post-partita' => [
            'Spesa per la rosa' => mg((int)($changes['spent'] ?? 0)),
            'Tesoreria prima degli Errori Costosi' => isset($result['treasury_before_expenses']) ? mg((int)$result['treasury_before_expenses']) : null,
            'Nuovi giocatori' => $changes['hired'] ?? [],
            'Giocatori licenziati' => $changes['fired'] ?? [],
            $journeysLabel => $journeys,
            'Staff aggiornato' => $staff,
            'Contratti Star Player' => $contracts,
        ],
        'Avanzamenti e ritiro temporaneo' => [
            'Avanzamenti' => $advances ?: t('Nessuno'),
            'Ritiro temporaneo' => $changes['retired'] ?? [],
        ],
        'Preparazione della prossima partita' => [
            'TV' => mg($values['tv']),
            'CTV' => mg($values['ctv']),
            'Disponibili' => (int)($statusCounts['active'] ?? 0),
            'MNG' => (int)($statusCounts['mng'] ?? 0),
            'Ritiro temporaneo' => (int)($statusCounts['tr'] ?? 0),
        ],
    ];
}
?>
<div class="panel reference-card report-box">
    <div class="report-score">
        <strong><?=e($names['h'])?></strong>
        <strong class="report-score-number"><?=(int)$summaryOutcome['h']['score']?> : <?=(int)$summaryOutcome['a']['score']?></strong>
        <strong><?=e($names['a'])?></strong>
    </div>
    <dl class="report-details">
        <div><dt><?=e(t('Meteo'))?></dt><dd><?=e(t($report['snapshot']['weather'] ?? '—'))?></dd></div>
        <div><dt><?=e(t('Squadra che calcia'))?></dt><dd><?=e($names[$report['snapshot']['kicking'] ?? 'h'])?></dd></div>
    </dl>
</div>
<div class="panel reference-card report-box">
    <table class="report-team-table" aria-label="<?=e(t('Confronto fra squadre'))?>">
        <colgroup><col class="report-label-column"><col><col></colgroup>
        <thead>
            <tr>
                <th aria-hidden="true"></th>
                <?php foreach ($names as $name): ?><th scope="col"><?=e($name)?></th><?php endforeach ?>
            </tr>
        </thead>
        <?php foreach ($teamSummary['h'] as $section => $homeRows): ?>
            <tbody>
                <tr class="report-section-heading"><th scope="rowgroup" colspan="3"><?=e(t($section))?></th></tr>
                <?php foreach ($homeRows as $label => $home):
                    $away = $teamSummary['a'][$section][$label];
                    if (($home === null || $home === []) && ($away === null || $away === [])) continue;
                ?>
                    <tr>
                        <th scope="row"><?=e(t($label))?></th>
                        <?php foreach ([$home, $away] as $value): ?>
                            <td>
                                <?php if ($label === $journeysLabel && $value): ?>
                                    <ul>
                                        <?php foreach ($value as $journey): $hired = $journey['status'] === 'hired'; ?>
                                            <li>
                                                <?=e($journey['name'])?>
                                                <?php if (!empty($journey['kind'])): ?> · <?=e($journey['kind'] === 'undeath' ? 'Masters of Undeath' : 'Plague Ridden')?><?php endif ?>
                                                · <strong class="report-journey-status <?=$hired ? 'is-hired' : 'is-released'?>"><?=e(t($hired ? 'Ingaggiato' : 'Lasciato andare'))?></strong>
                                                <?php if ($hired): ?> · <?=mg((int)$journey['cost'])?><?php endif ?>
                                            </li>
                                        <?php endforeach ?>
                                    </ul>
                                <?php elseif (is_array($value) && $value): ?>
                                    <ul><?php foreach ($value as $item): ?><li><?=e($item)?></li><?php endforeach ?></ul>
                                <?php else: ?>
                                    <?=e($value === null || $value === [] ? '—' : $value)?>
                                <?php endif ?>
                            </td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        <?php endforeach ?>
    </table>
</div>
<section class="panel reference-card report-box" aria-labelledby="report-events-title">
    <div class="card-heading"><h3 id="report-events-title"><?=e(t('Eventi dei giocatori'))?></h3></div>
    <div class="scroll" tabindex="0" role="region" aria-labelledby="report-events-title">
        <table class="report-player-table">
            <thead>
                <tr>
                    <th scope="col"><?=e(t('Squadra'))?></th>
                    <th scope="col"><?=e(t('Giocatore'))?></th>
                    <th scope="col">SPP</th>
                    <th scope="col"><?=e(t('MVP'))?></th>
                    <th scope="col">TD</th>
                    <th scope="col">CAS</th>
                    <th scope="col"><?=e(t('Passaggi'))?></th>
                    <th scope="col"><?=e(t('Lanci'))?></th>
                    <th scope="col"><?=e(t('Atterraggi'))?></th>
                    <th scope="col"><?=e(t('Intercetti'))?></th>
                    <th scope="col"><?=e(t('Infortuni'))?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($names as $side => $name):
                    $result = $summaryOutcome[$side];
                    foreach ($report['snapshot'][$side]['state']['players'] as $pid => $player):
                        if ($player['status'] !== 'active') continue;
                        $prefix = $side.'_p'.$pid;
                        $stats = [];
                        foreach (['td', 'cas', 'completions', 'throws', 'landings', 'interceptions'] as $field) {
                            $stats[] = (int)($d[$prefix.'_'.$field] ?? 0);
                        }
                        $injuries = [];
                        for ($ix = 1; $ix <= 4; $ix++) {
                            $suffix = $ix === 1 ? '' : '_'.$ix;
                            $roll = $d[$prefix.'_injury'.$suffix.'_d16'] ?? '';
                            if ($roll !== '') {
                                $injuries[] = casualty_label((string)$roll).(($d[$prefix.'_healed'.$suffix] ?? '0') === '1' ? ' ✓' : '');
                            }
                        }
                        $gain = (int)($result['spp'][$pid] ?? 0);
                        $isMvp = (int)($result['mvp'] ?? 0) === (int)$pid;
                        if (!array_sum($stats) && !$injuries && !$gain && !$isMvp) continue;
                ?>
                        <tr>
                            <td><?=e($name)?></td>
                            <th scope="row">#<?=(int)$player['number']?> <?=e($player['name'])?></th>
                            <td class="report-stat"><?=$gain?></td>
                            <td class="report-stat"><?php if ($isMvp): ?><span class="report-mvp"><?=e(t('Sì'))?></span><?php else: ?>—<?php endif ?></td>
                            <?php foreach ($stats as $stat): ?><td class="report-stat"><?=$stat?></td><?php endforeach ?>
                            <td><?=e($injuries ? implode(', ', $injuries) : '—')?></td>
                        </tr>
                <?php endforeach;
                    foreach ($report['snapshot'][$side]['stars'] ?? [] as $starId => $star):
                        $event = $result['star_events'][$starId] ?? ['td'=>0, 'cas'=>0];
                        if (!$event['td'] && !$event['cas']) continue;
                ?>
                        <tr>
                            <td><?=e($name)?></td>
                            <th scope="row"><?=e($star['name'])?> · Star Player</th>
                            <td class="report-stat">0</td>
                            <td class="report-stat">—</td>
                            <td class="report-stat"><?=(int)$event['td']?></td>
                            <td class="report-stat"><?=(int)$event['cas']?></td>
                            <?php for ($i = 0; $i < 4; $i++): ?><td class="report-stat">0</td><?php endfor ?>
                            <td>—</td>
                        </tr>
                <?php endforeach; endforeach ?>
            </tbody>
        </table>
    </div>
</section>
<?php foreach (['live_notes'=>'Diario della partita', 'post_notes'=>'Note post-partita'] as $key => $label):
    if (trim($d[$key] ?? '') === '') continue;
?>
    <section class="panel reference-card report-box report-notes">
        <div class="card-heading"><h3><?=e(t($label))?></h3></div>
        <p><?=nl2br(e($d[$key]))?></p>
    </section>
<?php endforeach ?>
