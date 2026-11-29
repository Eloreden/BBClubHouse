# BBClubHouse

Gestore di leghe Blood Bowl.

Applicazione PHP/MySQL. Nessuna dipendenza Composer o Node. Richiede PHP 8.2+ con PDO MySQL e mbstring, MySQL 8 o MariaDB con InnoDB, HTTPS in produzione.

## Funzioni implementate

- Registrazione, accesso, uscita; password hash, sessione rigenerata, cookie HttpOnly/SameSite, CSRF e limite tentativi per IP (20 ogni 15 minuti).
- Squadre associate all'account, con nome, scelta roster e pagina di gestione della rosa.
- Creazione leghe pubbliche o private: il creatore è organizzatore della propria lega, senza privilegi sulle altre. Ogni lega riceve un codice casuale univoco di sei caratteri.
- Iscrizione autonoma di una propria squadra; un allenatore per lega.
- Calendario di sola andata o andata e ritorno, anche con numero dispari: chi non compare nella giornata riposa. Avvio e chiusura delle iscrizioni sono atomici.
- Risultati applicati dopo le conferme dei due allenatori oppure dopo la convalida diretta del master di lega; classifica ricalcolata 3/1/0, differenza TD, TD fatti. Il registro conserva la convalida. I risultati già inseriti prima del referto restano consultabili in sola lettura.
- Le leghe pubbliche compaiono negli elenchi; quelle private sono raggiungibili tramite codice o link condiviso. Il codice è mostrato nella pagina solo all’organizzatore. Referti dettagliati e storico modifiche restano accessibili solo agli allenatori coinvolti e all’organizzatore.

## Visibilità e condivisione delle leghe

L'organizzatore sceglie la visibilità quando crea la lega e può cambiarla nella pagina della lega. Il codice univoco è generato dal server, non coincide con l'ID del database, e resta invariato al cambio di visibilità. Il link `index.php?code=ABC123` e il modulo **Ricerca Lega** aprono la stessa pagina tramite la stessa ricerca. Gli ID numerici già usati internamente continuano a funzionare per le leghe pubbliche, per il proprietario e per gli iscritti; per una lega privata non consentono accesso o iscrizione ad altri utenti.

Per aggiornare un database esistente, fare un backup e importare manualmente `database/migrations/007-league-sharing.sql` tramite il client MySQL o phpMyAdmin. La migrazione aggiunge `is_public` e `share_code`, assegna via query un codice casuale distinto a ciascuna lega esistente, impone l'unicità del codice e lascia pubbliche le leghe precedenti. Applicarla prima di aggiornare i file PHP. Le installazioni nuove usano già lo schema aggiornato.

Queste sono scelte applicative per il prototipo, non prescrizioni del regolamento Blood Bowl. I profili e i costi sono inclusi nei cataloghi locali. High Elf usa la scheda editoriale 2026 del progetto.

## Installazione locale

1. Installare PHP 8.2 o successivo con le estensioni `pdo_mysql` e `mbstring`, e MySQL 8 o MariaDB.
2. Creare un database vuoto e un utente dedicato. L'utente dell'app richiede i permessi `SELECT`, `INSERT`, `UPDATE` e `DELETE` sul database. Importare `database/schema.sql` nel database vuoto, per esempio con `mysql -u UTENTE_AMMINISTRATORE -p NOME_DATABASE < database/schema.sql`.
3. Copiare `config.example.php` in `config.php` e sostituire i segnaposto con host, nome del database, utente e password scelti. Per l'uso locale tramite HTTP impostare `secure_cookie` a `false`. `config.php` è escluso da Git.
4. Dalla cartella del repository avviare `php -S 127.0.0.1:8080 -t public` e aprire `http://127.0.0.1:8080`. Il primo account si crea tramite il modulo di registrazione; non esistono credenziali predefinite.

Su sistemi con Bash si può usare `bash bin/start-local.sh`: verifica il database e crea una directory privata per le sessioni. Per un'installazione esposta in rete servono HTTPS e `secure_cookie=true`.

## Formato e calendario con abbinamenti obbligati

Il formato è un parametro della lega, scelto alla creazione e modificabile dall’organizzatore finché il calendario non è stato generato. Le leghe esistenti mantengono la sola andata. Per aggiornare un database esistente, applicare `database/migrations/008-league-schedule-format.sql` prima di aggiornare i file PHP; le installazioni nuove usano già la colonna. Il ritorno replica l’ordine delle giornate dell’andata, invertendo casa e trasferta. Dopo un reset consentito del calendario, il formato può essere cambiato prima di rigenerarlo.

Dopo aver creato la lega e iscritto le squadre con rose confermate, solo il creatore può usare **Configura abbinamenti obbligati**. Per ogni vincolo sceglie giornata, casa e trasferta: può fissare una parte di una giornata o incontri in giornate diverse. I vincoli riguardano sempre l’andata; nel formato doppio il ritorno viene generato dopo l’ultima giornata di andata, con gli stessi abbinamenti e casa/trasferta invertite. Il sistema completa gli incontri mancanti, con riposi per le leghe dispari, e presenta un’anteprima. Coppie duplicate, squadre impegnate due volte nella stessa giornata e vincoli incompatibili vengono rifiutati. Nessun risultato viene importato. Lasciando vuote le righe si genera un calendario senza vincoli.

Per integrare un campionato già in corso, fissare tutti gli abbinamenti già disputati prima di confermare. Poi compilare manualmente i referti (anche in modalità postuma, riservata al master) e il post-partita in ordine cronologico per ogni squadra. Le rose devono rappresentare la situazione precedente alle partite da registrare, perché il normale post-partita applica SPP, tesoreria e modifiche alla squadra.

La conferma chiude le iscrizioni e salva il calendario in un’unica transazione. L’anteprima è legata agli iscritti e ai vincoli: se cambiano occorre rigenerarla. La ricerca su più giornate ha un limite deterministico di 50.000 nodi; al raggiungimento chiede di ridurre i vincoli senza salvare un calendario parziale.

Il creatore può usare **Reset del calendario** finché nessun referto è stato aperto (anche solo in pre-partita) e nessun risultato o storico è presente. Dopo una conferma esplicita, vengono eliminate tutte le giornate e riaperte le iscrizioni, conservando squadre e rose. Il controllo viene ripetuto sul server nella transazione; apertura dei referti e reset acquisiscono prima lo stesso lock sulla lega. I vecchi risultati eventualmente già importati restano protetti e impediscono il reset.

Verifiche: `php tests/domain.php` e `python3 tests/calendar-http.py` (database temporaneo isolato, configurazione opzionale tramite `BB_TEST_CONFIG`).

## Verifica

`php tests/domain.php` verifica calendari pari/dispari, abbinamenti unici, assenza di partite simultanee per squadra, classifiche e correzioni. Eseguire `php -l` sui file PHP.

Il driver PDO MySQL locale si abilita con `php -d extension=pdo_mysql`; sono stati eseguiti test HTTP su un database temporaneo isolato. Prima dell'uso reale verificare con due account: proprietà squadre; rifiuto operazioni sull'altra lega; iscrizione e avvio concorrenti; convalida del referto e blocco dei doppi accrediti; CSRF; limite tentativi; impossibilità di accedere a configurazione e sorgenti privati via HTTP.

## Gestione completa della rosa

Aprire una squadra dal suo nome nella home o nella lega. La pagina `team.php` permette:

- Cataloghi locali con 31 roster e 72 Abilità. Le quattro errata di maggio 2026 su Chaos Renegade Ogre, Dwarf Runner, Altern Forest Treeman e Orc Goblin Lineman sono presenti nel catalogo. High Elf 2026 è identificato separatamente come aggiornamento editoriale.
- Bozza con budget di 1.000.000 gp, acquisto/rimozione con rimborso, numeri di maglia unici, limiti posizionali e gruppi condivisi dei Big Guy. Conferma con almeno 11 giocatori e massimo 16; necessaria per iscrizione e avvio lega.
- Acquisto di staff, Dedicated Fans iniziali, reroll al doppio dopo la conferma. Licenziamenti senza rimborso in stagione e con controllo degli 11 disponibili; divieto di rimuovere reroll.
- Profili, Abilità e Tratti, SPP disponibili, sei avanzamenti, costi crescenti, Abilità Élite, categorie ammesse, principali incompatibilità e prerequisiti. I risultati dei D6 e del D8 sono inseriti dai giocatori e restano salvati con gli SPP spesi.
- Infortuni permanenti e cronici, MNG, rientro manuale dopo la partita saltata, morte e ritiro temporaneo. Archivio dei rimossi. Limiti caratteristiche e massimo due aumenti per caratteristica.
- TV/CTV, Low Cost Linemen, Brawlin' Brutes e Team Captain.
- Organizzatore di una lega cui è iscritta la squadra: registra eventi che generano SPP, esiti delle ferite, accrediti/addebiti e Dedicated Fans, con motivo obbligatorio. L'allenatore non può autoassegnarsi SPP o denaro, salvo essere anche organizzatore.
- Storico con autore, motivo, stato precedente/successivo. Transazioni e revisione impediscono modifiche parziali e sovrascritture da pagine obsolete.

Per un database già esistente: `bash bin/migrate-teams.sh` dalla radice del progetto. Fa un backup in `var/backups/` e aggiunge solo due tabelle; non elimina account o squadre. Richiede sudo locale. Per altri ambienti, applicare `database/migrations/002-team-management.sql` dopo il backup. Le squadre esistenti partono come bozze senza giocatori; il vecchio sito non conteneva una rosa da migrare.

Riferimenti: pp. 12, 30–31, 43–49, 64–65, A-2 e schede B dei roster. I profili restano una copia generata; i Markdown originali non vengono modificati.

## Partite e referti

Chi crea la lega sceglie l'assegnazione automatica o la convalida del master. Chiude le iscrizioni avviando la stagione; il calendario può essere azzerato soltanto finché non sono presenti referti o risultati. Solo i due allenatori e il master possono aprire la pagina della partita. All'apertura si sceglie la modalità del singolo referto: **guidato** per procedere per fasi, **libero** per compilare anche sezioni successive e ritornarci finché la fase corrente non è convalidata, oppure **postumo** per la compilazione riservata al master dopo la partita. In modalità libera i dati obbligatori della pre-partita e del gioco restano necessari prima del rispettivo passaggio, perché determinano la rosa e gli incassi. La sequenza è:

1. Conferma di apertura e pre-partita: tifosi, meteo, Journeymen, CTV, incentivi e calcio iniziale.
2. Gioco: risultato, azioni dei giocatori e diario del referto. La bozza condivisa è salvata sul server e nel browser, con controllo delle revisioni.
3. Post-partita: esiti delle ferite per singolo giocatore, MVP e tifosi; poi avanzamenti dei giocatori e scelte di rosa. Si possono scegliere abilità primarie o secondarie, tirare abilità primarie casuali e aumenti di caratteristica, anche più volte per giocatore finché gli SPP lo permettono. I dadi si inseriscono dal tavolo o si automatizzano per il singolo avanzamento; quelli automatici sono registrati e non possono essere modificati liberamente. Se una scelta precedente rende non valido un tiro automatico successivo, il sistema impedisce la modifica; i referti già in questa condizione possono riparare solo il risultato incompatibile, conservando i valori originali nello storico. Gli SPP possono essere conservati, salvo quando bastano per un aumento di caratteristica: allora serve un avanzamento. Ogni allenatore può comprare nuovi giocatori, licenziarne, mettere in ritiro temporaneo chi ha subito una riduzione permanente, modificare staff e reroll e ingaggiare i Journeymen che hanno giocato, conservando gli SPP e gli eventuali avanzamenti. I Journeymen sono entrati gratuitamente nella formazione temporanea durante la pre-partita; quelli non ingaggiati se ne vanno. Gli acquisti ordinari restano facoltativi e si possono rimandare alla pagina della squadra. Le spese confermate riducono la tesoreria prima degli Errori Costosi.
4. Nei referti guidati e liberi, conferma dei due allenatori. Con assegnazione automatica, il sistema applica risultato, SPP, incassi, infortuni, tifosi e tesoreria una sola volta. Con convalida del master, il referto rimane in attesa: il master può correggerlo e poi usare **Automatizza assegnazione**. Se gli allenatori non possono confermare, il master può usare **Convalida senza conferme degli allenatori** dopo aver completato il post-partita e bloccato entrambe le scelte di rosa, anche in un referto guidato o libero. La stessa transazione applica tutti gli effetti una sola volta e registra il master come attore; le conferme mancanti restano mancanti nello storico. La partita resta bloccata finché gli effetti non sono stati applicati. Nel referto postumo il master compila i risultati e conferma da solo.
5. La partita diventa definitiva. Il calendario mostra il risultato e un menu espandibile con touchdown e casualty.

Gli effetti sono applicati in una transazione; le rose sono bloccate dall'apertura fino alla convalida. La pagina della squadra mostra un banner con il collegamento al referto o alle conferme. Il browser conserva una copia recuperabile se la connessione cade; il referto definitivo può essere stampato.

Gli Star Player disponibili per il roster si scelgono durante gli incentivi pre-partita; il costo iniziale deve rientrare nel budget degli incentivi. Uno Star Player trattenuto da una squadra non è ingaggiabile da un'altra nella stessa lega. Gli Star Player già trattenuti partecipano automaticamente alla partita, contribuiscono al TV/CTV e occupano posti nella rosa. Prima delle conferme finali ogni allenatore sceglie per ciascuno se riconfermarlo o lasciarlo. La riconferma addebita **l'intero costo** in anticipo dalla tesoreria dopo incasso ed Errori Costosi. Se i fondi non bastano, lo Star Player è rimosso dalla rosa alla convalida e il riepilogo ne mostra il motivo. I suoi touchdown e casualty entrano nel referto, senza assegnargli SPP o MVP. La regola di trattenimento è una regola della lega richiesta per questa app. Anche nella convalida diretta del master, gli effetti su contratti e tesoreria vengono applicati dal normale calcolo del referto.

Su un database esistente già aggiornato con la migrazione 005, eseguire `bash bin/migrate-match-workflow.sh` dalla radice del progetto (backup e sudo locale). Per altri ambienti, applicare `database/migrations/006-match-workflow.sql` dopo un backup. Per installazioni precedenti alla 005, applicare prima quella migrazione. Le nuove installazioni includono già le colonne. Test: `php tests/matches.php` e `python3 tests/matches-http.py`; il secondo usa un database temporaneo isolato.

## Confini operativi

Gli incentivi comuni sono selezionati per tipo e quantità nella pre-partita; prezzi, limiti, restrizioni di roster, fondo cassa e tesoreria sono controllati dal server. I Mercenari e gli Esordienti Ribelli partecipano al referto come giocatori temporanei; i secondi possono essere ingaggiati dopo la partita come gli altri Journeymen. I risultati delle Preghiere e degli Esordienti Ribelli possono provenire da dadi fisici o dal pulsante Automatizza. L'effetto «Passaggio perfetto» aggiunge automaticamente gli SPP dei passaggi; gli altri bonus SPP delle Preghiere si annotano per giocatore, mentre gli effetti da applicare sul campo restano responsabilità degli allenatori e si documentano nel diario.

Il referto accetta fino a quattro ferite per giocatore, nell’ordine in cui sono state risolte; i risultati D16 vanno inseriti dopo la scelta delle eventuali cure e prima del modificatore per NI. Durante il gioco si possono registrare i reclutamenti di **Masters of Undeath** e **Plague Ridden**: il nuovo Lineman entra subito nelle riserve e compare nel referto. Il server verifica roster, bersaglio, limiti d’uso e ferita mortale non annullata nel post-partita; per Plague Ridden richiede anche una Ferita registrata per il giocatore che lo ha attivato. L’origine da Azione Blocco va confermata dagli allenatori sul campo. Nelle scelte post-partita il Lineman di Masters of Undeath si può trattenere gratuitamente, quello di Plague Ridden pagando il suo valore corrente; entrambi conservano SPP e avanzamenti. Il bersaglio deve essere un giocatore con profilo presente nella fotografia della partita: gli Star Player non sono ancora disponibili come bersagli perché il referto non ne gestisce gli esiti delle ferite. Fonti interne: p. 64 e p. A-10 del manuale italiano V1.2.

Redraft e concessioni richiedono ancora un modello dedicato. Al punto 1 il pulsante Reset cancella la selezione e l'eventuale bozza locale. Dopo l'apertura un allenatore può azzerare il referto prima delle conferme; in seguito può farlo solo il master, sempre prima della convalida. Il reset torna al punto 1, elimina bozza e conferme e rimborsa le spese iniziali degli incentivi. Una convalida definitiva non può essere annullata da questa interfaccia.

I referti chiusi in passato con la vecchia opzione di chiusura manuale restano nello storico: la rimozione dell'opzione non modifica retroattivamente le rose. Prima di usare una di quelle squadre in una nuova partita, il master deve verificare e registrare gli effetti mancanti.

## Verifiche gestione squadra

`php tests/teams.php` copre roster, budget, proprietà, maglie uniche, minimo giocatori, staff, limiti condivisi, capitano, SPP, avanzamenti Élite, tiri persistenti, infortuni e CTV. Test HTTP eseguiti con due account e database MySQL/MariaDB temporaneo isolato: registrazione, negazione modifiche altrui, acquisti, conferma, conflitti di revisione, iscrizioni e progressione. I dati del database reale non sono usati nei test. Il collaudo visuale nel browser resta separato.

## Predisposizione multilingua

`src/i18n.php` espone `t()`, `app_locale()`, `skill_description()` e `localized_skill()`. I testi statici estratti dalle pagine e i messaggi di validazione usano cataloghi JSON. L'italiano è l'unica lingua attiva per ora; il catalogo inglese è uno scheletro con valori null, da tradurre e revisionare. Alcune frasi composte nelle viste vanno ancora convertite in messaggi con parametri prima di attivare un'altra lingua: non si tratta di una versione inglese completa.

- `locales/it/messages.json`: testi italiani.
- `locales/en/messages.json`: struttura predisposta per le traduzioni inglesi.
- `locales/{lingua}/skills.json`: descrizioni per nome originale di Abilità. I campi null indicano descrizioni ancora da inserire, non descrizioni ufficiali vuote. Per aggiungere Tratti usare lo stesso schema e il nome originale completo.
- I nomi di Abilità/Tratti restano originali, anche se il catalogo contiene una traduzione della descrizione. Non tradurre i nomi usati dal motore delle regole.
- Non tradurre contenuti inseriti dagli utenti, nomi delle squadre/giocatori, motivazioni e storico.
- Dopo il completamento, abilitare `locales => ['it','en']` in configurazione. `?lang=en` cambia la lingua della sessione; valori non abilitati vengono ignorati. Non c'è ancora un selettore visibile per lingue non pronte.
- Traduzione mancante: fallback italiano, poi chiave originale. Supporto parametri: `t('Ciao {name}', ['name' => $name])`. Il chiamante deve eseguire escaping HTML con `e()`.
- Il tag HTML e `Content-Language` rispecchiano la lingua attiva; ordinamento dei testi e formato degli importi la seguono.

Test: `php tests/i18n.php`. Nessuna migrazione database richiesta.

## Accesso persistente (90 giorni)

Applicare sui database esistenti `bash bin/migrate-login.sh` dalla radice del progetto. La migrazione esegue prima un backup e aggiunge `remembered_logins`; per altri ambienti, applicare `database/migrations/003-remember-login.sql`. Senza la tabella continua a funzionare soltanto la sessione ordinaria.

Il login e la registrazione emettono automaticamente `clubhouse_remember`, valido 90 giorni e rinnovato a ogni richiesta autenticata valida. Anche le sessioni già aperte ricevono il cookie dopo la migrazione. Il cookie contiene un selettore e un segreto casuale da 256 bit, non email/password; nel database il segreto è salvato come SHA-256. Il fingerprint della password invalida i token dopo un cambio password. La perdita della sessione PHP viene recuperata dal token valido, rigenerando ID sessione e CSRF. Il logout revoca il token del dispositivo e cancella i cookie. Ogni dispositivo ha un token indipendente. HTTPS in produzione con `secure_cookie=true`; HttpOnly, SameSite=Lax e path=/ sono sempre applicati. In sviluppo HTTP serve `secure_cookie=false`.

Novanta giorni senza usare il sito fanno scadere il token; cancellazione cookie o logout richiedono nuovo accesso. Il rinnovo avviene durante l'utilizzo, non mentre il dispositivo è offline. I token scaduti sono eliminati all'emissione di nuovi token.

Verifiche: `php tests/remember-login.php`; collaudo HTTP su database isolato per cookie e durata, ripristino senza sessione, logout e riutilizzo negato di un token revocato.

## Accesso con nickname

Login e registrazione richiedono nome allenatore/nickname e password; l’email non è più richiesta. Gli indirizzi esistenti restano conservati. Applicare una sola volta `bash bin/migrate-nickname.sh` dalla radice del progetto (backup automatico e sudo locale); per altri ambienti, applicare `database/migrations/004-nickname-login.sql` dopo il backup. Le nuove installazioni usano già lo schema aggiornato. Fino alla migrazione la registrazione è bloccata con un messaggio esplicito.

Il vincolo `users_nickname_unique` protegge anche da registrazioni simultanee: la chiave generata normalizza spazi iniziali/finali e maiuscole/minuscole. La collation utf8mb4_unicode_ci considera equivalenti anche varianti accentate. Il login applica lo stesso confronto. Eventuali duplicati preesistenti fanno fallire l’ALTER senza rinominare o eliminare account; risolverli prima di riprovare. Password, squadre e token persistenti restano invariati.
