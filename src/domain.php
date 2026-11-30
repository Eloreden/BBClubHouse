<?php
declare(strict_types=1);
require_once __DIR__.'/i18n.php';
function schedule(array $teams): array {
    if (count($teams) < 2) throw new DomainException(t('Servono almeno due squadre.'));
    if (count($teams) % 2) $teams[] = null;
    $games = []; $n = count($teams);
    for ($round = 1; $round < $n; $round++) {
        for ($i = 0; $i < $n / 2; $i++) {
            $a = $teams[$i]; $b = $teams[$n - 1 - $i];
            if ($a !== null && $b !== null) $games[] = [$round, ...($round % 2 ? [$a, $b] : [$b, $a])];
        }
        $last = array_pop($teams); array_splice($teams, 1, 0, [$last]);
    }
    return $games;
}
function schedule_for_format(array $teams,string $format):array {
    if(!in_array($format,['single','double'],true))throw new DomainException(t('Formato del campionato non valido.'));
    $games=schedule($teams);
    if($format==='double'){
        $rounds=count($teams)%2?count($teams):count($teams)-1;
        $games=schedule_return_leg($games,$rounds);
    }
    return $games;
}
/** Complete a round robin from optional, numbered home/away constraints. */
function schedule_with_constraints(array $teams, mixed $rows,string $format='single'): array {
    if(!in_array($format,['single','double'],true))throw new DomainException(t('Formato del campionato non valido.'));
    if($format==='double'){
        $count=count($teams);$legRounds=$count%2?$count:$count-1;
        $plan=schedule_with_constraints($teams,$rows);
        return ['constraints'=>$plan['constraints'],'games'=>schedule_return_leg($plan['games'],$legRounds)];
    }
    $teams=array_map('intval',$teams);sort($teams);$count=count($teams);
    if($count<2 || count(array_unique($teams))!==$count || min($teams)<1) throw new DomainException(t('Servono almeno due squadre distinte.'));
    $rounds=$count%2?$count:$count-1;
    if(!is_array($rows) || count($rows)>$count*($count-1)/2) throw new DomainException(t('Abbinamenti non validi.'));
    $constraints=[];$busy=[];$pairs=[];
    foreach($rows as $row){
        if(!is_array($row)) throw new DomainException(t('Abbinamento non valido.'));
        if(($row['home']??'')==='' && ($row['away']??'')==='' && ($row['round']??'')==='')continue;
        $round=filter_var($row['round']??null,FILTER_VALIDATE_INT);
        if($round===false || $round<1 || $round>$rounds) throw new DomainException(t('Numero della giornata non valido per questo girone.'));
        $home=filter_var($row['home']??null,FILTER_VALIDATE_INT);$away=filter_var($row['away']??null,FILTER_VALIDATE_INT);
        if(!in_array($home,$teams,true) || !in_array($away,$teams,true)) throw new DomainException(t('Seleziona due squadre iscritte per ogni incontro.'));
        if($home===$away || isset($busy[$round][$home]) || isset($busy[$round][$away])) throw new DomainException(t('Ogni squadra può comparire una sola volta nella giornata.'));
        $key=min($home,$away).'-'.max($home,$away);
        if(isset($pairs[$key])) throw new DomainException(t('Due squadre possono incontrarsi una sola volta nel girone.'));
        $busy[$round][$home]=true;$busy[$round][$away]=true;$pairs[$key]=true;
        $constraints[]=['round'=>$round,'home'=>$home,'away'=>$away];
    }
    usort($constraints,fn($a,$b)=>[$a['round'],$a['home'],$a['away']]<=>[$b['round'],$b['home'],$b['away']]);
    if(!$constraints)return ['constraints'=>[],'games'=>schedule($teams)];
    // One partially specified round always has a circle-method completion.
    if(count($busy)===1){
        $anchor=$constraints[0]['round'];$n=$count+($count%2);$rotation=array_fill(0,$n,null);$i=0;
        foreach($constraints as $row){$rotation[$i]=$row['home'];$rotation[$n-1-$i]=$row['away'];$i++;}
        $rest=array_values(array_diff($teams,array_keys($busy[$anchor])));
        while($i<$n/2){$rotation[$i]=array_shift($rest);$rotation[$n-1-$i]=array_shift($rest);$i++;}
        $games=schedule($rotation);
        foreach($games as &$game)$game[0]=($game[0]+$anchor-2)%$rounds+1;
        unset($game);
    }else{
        // Exact edge colouring with fixed rounds. A dummy team represents the bye.
        $players=$teams;if($count%2)$players[]=0;
        $free=[];$unused=[];$fixed=[];
        for($r=1;$r<=$rounds;$r++)$free[$r]=array_fill_keys($players,true);
        foreach($players as $a)foreach($players as $b)if($a!==$b)$unused[$a][$b]=true;
        foreach($constraints as $row){
            ['round'=>$r,'home'=>$a,'away'=>$b]=$row;
            unset($free[$r][$a],$free[$r][$b],$unused[$a][$b],$unused[$b][$a]);$fixed[]=[$r,$a,$b];
        }
        $nodes=0;$extra=[];
        $search=function()use(&$search,&$nodes,&$free,&$unused,&$extra):bool{
            // Deterministic budget keeps confirmation reproducible and bounds server work.
            if(++$nodes>50000)throw new DomainException(t('La ricerca del calendario è troppo complessa. Riduci gli abbinamenti obbligati e riprova.'));
            $best=null;$options=[];
            foreach($free as $r=>$available)foreach($available as $a=>$_){
                $candidates=array_keys(array_intersect_key($unused[$a],$available));
                if(!$candidates)return false;
                if($best===null || count($candidates)<count($options)){$best=[$r,$a];$options=$candidates;}
            }
            if($best===null)return true;
            // Every unused pair must still have at least one shared free round.
            foreach($unused as $a=>$opponents)foreach($opponents as $b=>$_)if($a<$b){
                $possible=false;
                foreach($free as $available)if(isset($available[$a],$available[$b])){$possible=true;break;}
                if(!$possible)return false;
            }
            [$r,$a]=$best;sort($options);
            foreach($options as $b){
                unset($free[$r][$a],$free[$r][$b],$unused[$a][$b],$unused[$b][$a]);$extra[]=[$r,$a,$b];
                if($search())return true;
                array_pop($extra);$free[$r][$a]=true;$free[$r][$b]=true;$unused[$a][$b]=true;$unused[$b][$a]=true;
            }
            return false;
        };
        if(!$search())throw new DomainException(t('Gli abbinamenti obbligati non consentono un calendario completo. Modifica le giornate o le coppie selezionate.'));
        $games=array_values(array_filter(array_merge($fixed,$extra),fn($game)=>$game[1]!==0 && $game[2]!==0));
    }
    usort($games,fn($a,$b)=>$a<=>$b);
    return ['constraints'=>$constraints,'games'=>$games];
}
function schedule_return_leg(array $games,int $legRounds):array {
    $return=[];
    foreach($games as [$round,$home,$away])$return[]=[$round+$legRounds,$away,$home];
    return array_merge($games,$return);
}
function schedule_plan_digest(array $teams,array $plan,string $key):string {
    $teams=array_map('intval',$teams);sort($teams);
    return hash_hmac('sha256',json_encode([$teams,$plan],JSON_THROW_ON_ERROR),$key);
}
function standings(array $teams, array $matches): array {
    $rows = [];
    foreach ($teams as $t) $rows[$t['id']] = ['name'=>$t['name'],'played'=>0,'points'=>0,'for'=>0,'against'=>0,'cas_for'=>0,'cas_against'=>0,'cas_complete'=>true];
    foreach ($matches as $m) {
        if ($m['home_score'] === null) continue;
        $h = &$rows[$m['home_id']]; $a = &$rows[$m['away_id']];
        $hs = (int)$m['home_score']; $as = (int)$m['away_score'];
        $h['played']++; $a['played']++; $h['for'] += $hs; $h['against'] += $as;
        $a['for'] += $as; $a['against'] += $hs;
        if (isset($m['home_cas_for'], $m['home_cas_against'], $m['away_cas_for'], $m['away_cas_against'])) {
            $h['cas_for'] += (int)$m['home_cas_for']; $h['cas_against'] += (int)$m['home_cas_against'];
            $a['cas_for'] += (int)$m['away_cas_for']; $a['cas_against'] += (int)$m['away_cas_against'];
        } else {
            $h['cas_complete'] = $a['cas_complete'] = false;
        }
        $h['points'] += $hs > $as ? 3 : ($hs === $as ? 1 : 0);
        $a['points'] += $as > $hs ? 3 : ($hs === $as ? 1 : 0);
        unset($h, $a);
    }
    foreach ($rows as &$row) {
        if (!$row['cas_complete']) $row['cas_for'] = $row['cas_against'] = null;
        unset($row['cas_complete']);
    }
    unset($row);
    usort($rows, fn($a,$b) => [$b['points'],$b['for']-$b['against'],$b['for']] <=> [$a['points'],$a['for']-$a['against'],$a['for']] ?: strcmp($a['name'],$b['name']));
    return $rows;
}
