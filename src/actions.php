<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 try {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf']??''))) throw new DomainException(t('Sessione scaduta. Ricarica la pagina.'));
    $action = $_POST['action']??'';
    if (in_array($action,['login','register'],true)) {
        $name = field('name',80);
        $password = (string)($_POST['password']??'');
        if (strlen($password)>72) throw new DomainException(t('Password troppo lunga (massimo 72 byte).'));
        $bucket=hash('sha256',($_SERVER['REMOTE_ADDR']??'local'));
        $now=time();
        query('INSERT INTO login_attempts(bucket,attempts,expires_at) VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(expires_at<?,1,attempts+1), expires_at=IF(expires_at<?,VALUES(expires_at),expires_at)',[$bucket,$now+900,$now,$now]);
        if ((int)query('SELECT attempts FROM login_attempts WHERE bucket=?',[$bucket])->fetchColumn()>20) throw new DomainException(t('Troppi tentativi. Riprova tra 15 minuti.'));
        if ($action==='register') {
            if (!query("SHOW INDEX FROM users WHERE Key_name='users_nickname_unique'")->fetch()) throw new DomainException(t('Aggiorna il database per abilitare la registrazione con nickname.'));
            if ($password !== (string)($_POST['password_confirmation']??'')) throw new DomainException(t('Le password non coincidono.'));
            if (strlen($password)<12) throw new DomainException(t('Usa una password di almeno 12 caratteri.'));
            query('INSERT INTO users(name,password) VALUES (?,?)',[$name,password_hash($password,PASSWORD_DEFAULT)]);
            $uid=$db->lastInsertId();
        } else {
            $user=query('SELECT * FROM users WHERE LOWER(TRIM(name)) COLLATE utf8mb4_unicode_ci = LOWER(?) COLLATE utf8mb4_unicode_ci',[$name])->fetch();
            $hash=$user['password']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            if (!password_verify($password,$hash) || !$user) throw new DomainException(t('Nickname o password non corretti.'));
            $uid=$user['id'];
        }
        session_regenerate_id(true); $_SESSION['uid']=$uid; $_SESSION['csrf']=bin2hex(random_bytes(32)); remember_issue((int)$uid); redirect();
    }
    if (!$me) throw new DomainException(t('Accedi per continuare.'));
    if ($action==='logout') { remember_forget(); $_SESSION=[]; setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>(bool)$config['secure_cookie'],'httponly'=>true,'samesite'=>'Lax']); session_destroy(); redirect(); }
    if ($action==='team') {
        $roster=field('roster'); if (!in_array($roster,$rosters,true)) throw new DomainException(t('Roster non valido.'));
        query('INSERT INTO teams(user_id,name,roster) VALUES (?,?,?)',[$me['id'],field('name'),$roster]);
        $_SESSION['flash']='Squadra creata. Componi ora il roster.'; redirect('team.php?id='.$db->lastInsertId());
    }
    if ($action==='league') {
        $description=trim((string)($_POST['description']??''));
        if (mb_strlen($description)>5000) throw new DomainException(t('Descrizione troppo lunga: massimo 5000 caratteri.'));
        $mode=(string)($_POST['settlement_mode']??'master');
        if(!in_array($mode,['auto','master'],true)) throw new DomainException(t('Modalità di convalida non valida.'));
        $format=$_POST['schedule_format']??'single';
        if(!is_string($format) || !in_array($format,['single','double'],true))throw new DomainException(t('Formato del campionato non valido.'));
        $public=$_POST['is_public']??'1';
        if(!in_array($public,['0','1'],true))throw new DomainException(t('Visibilità della lega non valida.'));
        if(!(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='leagues' AND column_name='settlement_mode'")->fetchColumn()) throw new DomainException(t('Aggiorna il database per le regole delle partite.'));
        if(!(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='leagues' AND column_name='share_code'")->fetchColumn()) throw new DomainException(t('Aggiorna il database per la condivisione delle leghe.'));
        if(!(bool)query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='leagues' AND column_name='schedule_format'")->fetchColumn()) throw new DomainException(t('Aggiorna il database per il formato del campionato.'));
        $name=field('name');
        $created=false;
        for($attempt=0;$attempt<10;$attempt++){
            try {
                query('INSERT INTO leagues(owner_id,name,description,schedule_format,settlement_mode,is_public,share_code) VALUES (?,?,?,?,?,?,?)',[$me['id'],$name,$description,$format,$mode,(int)$public,new_league_code()]);
                $created=true;break;
            } catch(PDOException $ex) {
                if($ex->getCode()!=='23000' || (int)($ex->errorInfo[1]??0)!==1062 || !str_contains($ex->getMessage(),'league_share_code_unique'))throw $ex;
            }
        }
        if(!$created)throw new DomainException(t('Codice lega non disponibile. Riprova.'));
        redirect('index.php?league='.$db->lastInsertId());
    }
    $leagueId=filter_var($_POST['league_id']??null,FILTER_VALIDATE_INT);
    $db->beginTransaction();
    $league=query('SELECT * FROM leagues WHERE id=? FOR UPDATE',[$leagueId])->fetch();
    if (!$league) throw new DomainException(t('Lega non trovata.'));
    if ($action==='visibility') {
        if ((int)$league['owner_id']!==(int)$me['id']) throw new DomainException(t('Operazione riservata all’organizzatore.'));
        $public=$_POST['is_public']??'';
        if(!in_array($public,['0','1'],true))throw new DomainException(t('Visibilità della lega non valida.'));
        query('UPDATE leagues SET is_public=? WHERE id=?',[(int)$public,$leagueId]);
    } elseif ($action==='schedule_format') {
        if ((int)$league['owner_id']!==(int)$me['id']) throw new DomainException(t('Operazione riservata all’organizzatore.'));
        if ($league['status']!=='open' || query('SELECT 1 FROM matches WHERE league_id=? LIMIT 1',[$leagueId])->fetchColumn())throw new DomainException(t('Il formato non può essere cambiato dopo la generazione del calendario.'));
        $format=$_POST['schedule_format']??null;
        if(!is_string($format) || !in_array($format,['single','double'],true))throw new DomainException(t('Formato del campionato non valido.'));
        query('UPDATE leagues SET schedule_format=? WHERE id=?',[$format,$leagueId]);
    } elseif ($action==='join') {
        if ($league['status']!=='open') throw new DomainException(t('Iscrizioni chiuse.'));
        if (!(int)$league['is_public'] && (int)$league['owner_id']!==(int)$me['id'] && empty($_SESSION['league_access'][$leagueId])) throw new DomainException(t('Apri prima il link condiviso della lega.'));
        $team=query('SELECT * FROM teams WHERE id=? AND user_id=? FOR UPDATE',[$_POST['team_id']??0,$me['id']])->fetch();
        if (!$team) throw new DomainException(t('Puoi iscrivere solo una tua squadra.'));
        if (!team_storage_ready()) throw new DomainException(t('Aggiorna il database per abilitare la gestione delle squadre.'));
        if (team_state_read((int)$team['id'])['phase']!=='ready') throw new DomainException(t('Conferma il roster iniziale nella pagina della squadra prima di iscriverti.'));
        query('INSERT INTO entries(league_id,team_id,user_id) VALUES (?,?,?)',[$leagueId,$team['id'],$me['id']]);
    } elseif ($action==='start') {
        if ((int)$league['owner_id']!==(int)$me['id']) throw new DomainException(t('Operazione riservata all’organizzatore.'));
        if ($league['status']!=='open') throw new DomainException(t('Calendario già generato.'));
        $ids=query('SELECT team_id FROM entries WHERE league_id=? ORDER BY team_id',[$leagueId])->fetchAll(PDO::FETCH_COLUMN);
        if (!team_storage_ready()) throw new DomainException(t('Aggiorna prima il database della gestione squadre.'));
        foreach ($ids as $teamId) {
            query('SELECT id FROM teams WHERE id=? FOR UPDATE',[$teamId])->fetch();
            if (team_state_read((int)$teamId)['phase']!=='ready') throw new DomainException(t('Tutte le squadre devono confermare il roster iniziale prima di avviare la lega.'));
        }
        if(query('SELECT id FROM matches WHERE league_id=? LIMIT 1',[$leagueId])->fetch()) throw new DomainException(t('Calendario già generato.'));
        $format=$league['schedule_format']??'single';
        $calendarMode=$_POST['calendar_mode']??'automatic';
        if($calendarMode==='constrained'){
            $plan=schedule_with_constraints($ids,$_POST['constraints']??[],$format);
            if(!is_string($_POST['schedule_digest']??null) || !hash_equals(schedule_plan_digest($ids,$plan,$_SESSION['csrf']),$_POST['schedule_digest'])) throw new DomainException(t('Le squadre o gli abbinamenti sono cambiati. Genera nuovamente l’anteprima del calendario.'));
            $games=$plan['games'];
        }elseif($calendarMode==='automatic')$games=schedule_for_format($ids,$format);
        else throw new DomainException(t('Modalità del calendario non valida.'));
        foreach ($games as [$round,$home,$away]) {
            query('INSERT INTO matches(league_id,round_no,home_id,away_id) VALUES (?,?,?,?)',[$leagueId,$round,$home,$away]);
        }
        query("UPDATE leagues SET status='active' WHERE id=?",[$leagueId]);
    } elseif ($action==='reset_calendar') {
        if ((int)$league['owner_id']!==(int)$me['id']) throw new DomainException(t('Operazione riservata all’organizzatore.'));
        if (($_POST['confirm_reset']??'')!=='yes') throw new DomainException(t('Conferma la rimozione del calendario per continuare.'));
        if ($league['status']!=='active' || !match_storage_ready()) throw new DomainException(t('Reset del calendario non disponibile.'));
        // Match writes also lock the league first, so opening a report and resetting cannot race.
        if(calendar_has_activity((int)$leagueId,true)) throw new DomainException(t('Il calendario non può essere azzerato: è già stato aperto un referto o registrato un risultato.'));
        query('DELETE FROM matches WHERE league_id=?',[$leagueId]);
        query("UPDATE leagues SET status='open' WHERE id=?",[$leagueId]);
    } elseif ($action==='score') {
        throw new DomainException(t('Registra il risultato dalla pagina della partita.'));
    } else throw new DomainException(t('Operazione non valida.'));
    $db->commit(); $_SESSION['flash']='Modifica salvata.'; redirect('index.php?league='.$leagueId);
 } catch (DomainException $ex) { if ($db->inTransaction()) $db->rollBack(); $error=$ex->getMessage(); }
 catch (PDOException $ex) { if ($db->inTransaction()) $db->rollBack(); $error=$ex->getCode()==='23000' ? t(($action??'')==='register' ? 'Nickname già utilizzato. Scegli un altro nome allenatore.' : 'Dati già presenti: allenatore già iscritto alla lega.') : t('Salvataggio non riuscito. Riprova.'); error_log('Blood Bowl database error: '.$ex->getCode()); }
}
