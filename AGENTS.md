# Gestione Interventi SaaS

## Obiettivo e stato corrente

Gestione Interventi è una piattaforma SaaS multitenant per aziende di servizi, clienti, cantieri, operatori, interventi programmati, timbrature e controllo anomalie.

La priorità è consolidare una demo realmente utilizzabile da smartphone per Modo Service. Sono già disponibili infrastruttura multitenant, anagrafiche tenant, interventi, pannelli amministrativi, web app operatore, flusso NFC/QR/GPS, registro scansioni, dashboard timbrature e PWA installabile.

## Stack

- PHP 8.3
- Laravel 13
- Filament 5
- Livewire 4
- MariaDB
- Apache con PHP-FPM
- Vite
- PWA operatore mobile-first
- IndexedDB per dati operativi e coda offline
- service worker
- `endroid/qr-code` 6.0.9 per QR locali SVG e PNG
- Web NFC tramite `NDEFReader` quando supportato
- scanner QR interno alla PWA

Non aggiungere dipendenze senza autorizzazione esplicita.

## Ambiente

```text
Dominio DEV/demo: https://demo.gestione-interventi.it
Directory: /srv/gestione-interventi
Branch: demo-mvp
Database centrale DEV: gestione_interventi_central_dev
Database tenant demo: gestione_interventi_tenant_demo
```

## Architettura database-per-tenant

Il sistema usa, senza pacchetti multitenancy esterni:

- un database centrale;
- un database separato per ogni tenant;
- una connessione `tenant` selezionata dinamicamente;
- migration centrali in `database/migrations`;
- migration operative in `database/migrations/tenant`.

Il database centrale contiene esclusivamente dati di piattaforma: tenant, domini, amministratori centrali, configurazione database tenant, stato demo e futuri piani o abbonamenti.

Il database tenant contiene tutti i dati operativi: utenti tenant, operatori, clienti, cantieri, interventi, punti e credenziali di timbratura, scansioni, timbrature, dispositivi, anomalie e impostazioni azienda.

Non inserire mai dati operativi nel database centrale. Tutti i modelli operativi devono usare esplicitamente la connessione `tenant` e devono fallire se il tenant non è inizializzato.

## Stato implementato

Sono già presenti:

- database centrale e database separati per tenant;
- `TenantManager` e middleware tenant-aware;
- autenticazione centrale, tenant e operatore;
- pannello Filament centrale e pannello Filament tenant;
- utenti tenant, operatori, clienti e cantieri;
- interventi, calendario e dashboard;
- interventi multi-operatore con caposquadra e squadra molti-a-molti;
- serie settimanali ricorrenti con squadra predefinita e generazione idempotente di vere occorrenze `Intervention`;
- `AttendancePoint`, `AttendanceRecord`, `AttendanceScan` e `OperatorDevice`;
- acquisizione GPS e calcolo distanza;
- anomalie strutturate e rettifiche amministrative non distruttive;
- token NFC e QR distinti;
- QR locali SVG e PNG;
- targhetta HTML stampabile;
- PWA operatore con lettura NFC, scanner QR interno e fallback manuale controllato;
- dataset operativo in IndexedDB, autorizzazione offline giornaliera e sincronizzazione automatica;
- coda offline e endpoint batch idempotente con validazione server e gestione conflitti;
- timbratura libera online e offline;
- geocodifica OpenStreetMap/Nominatim e mappa Leaflet locale per i cantieri;
- gestione documentale tenant-aware con allegati privati per cantieri e operatori, audit e scadenze;
- route pubbliche NFC/QR e route unificata legacy.

Restano da consolidare soprattutto le prove su dispositivi reali, la rifinitura grafica, i dati demo Modo Service e il manuale cliente finale.

## Pannelli e autenticazione

Sono presenti:

- pannello centrale Filament: `/admin`;
- pannello Filament tenant: `/t/{tenant}/admin`.

Il pannello centrale non deve registrare Resource tenant. Il pannello tenant usa il guard `tenant_web` ed è destinato ad amministratori e responsabili.

La web app operatore è separata da Filament. Richiede login tenant e risolve `Operator` tramite `operator.tenant_user_id`. Rifiutare l’accesso quando il `TenantUser` non è associato a un operatore attivo. Un amministratore non deve simulare automaticamente un operatore.

Route operatore:

```text
/t/{tenant}/operatore/login
/t/{tenant}/operatore
/t/{tenant}/operatore/interventi
/t/{tenant}/operatore/interventi/{intervention}
```

## Squadre e interventi multi-operatore

Un intervento può essere assegnato a più operatori tramite la pivot tenant `intervention_operator`. Il campo `interventions.operator_id` resta disponibile come operatore principale o caposquadra per compatibilità e deve coincidere con l’unico membro della pivot marcato `is_leader`.

Ruoli supportati:

```text
leader
member
support
```

Il caposquadra deve essere incluso nella pivot. La sincronizzazione della squadra deve avvenire esplicitamente e in transazione tramite `InterventionTeamService`; non usare observer impliciti.

Ogni operatore timbra esclusivamente per sé. Non implementare timbrature collettive e non consentire al caposquadra di timbrare per gli altri membri.

La PWA e il dataset offline includono un intervento quando l’operatore è il responsabile principale oppure un membro della pivot. Gli eventi online e offline, i controlli start/end e le anomalie restano personali per operatore.

Policy stato intervento per la demo:

- il primo start valido porta l’intervento in `in_progress`;
- gli start e gli end dei membri sono presenze individuali;
- con un solo operatore, il suo end completa l’intervento;
- con una squadra, l’intervento resta `in_progress` finché esiste almeno una presenza aperta;
- quando non restano presenze aperte e almeno una presenza è stata completata, l’intervento passa a `completed`;
- un operatore assegnato che non ha mai iniziato non blocca il completamento;
- il completamento amministrativo manuale resta disponibile per gestire eccezioni e rettifiche operative.

Le righe `AttendanceRecord` start/end restano la fonte primaria e immutabile. L’end valido è collegato allo start tramite `paired_record_id` e persiste `started_at`, `ended_at` e `duration_seconds`. `InterventionActualsService` è l’unico servizio che abbina le presenze, aggiorna gli aggregati e ricalcola lo stato dopo una timbratura online o offline.

Gli aggregati dell’intervento distinguono:

- `first_started_at` e `last_ended_at`: estremi delle presenze registrate, disponibili anche durante un intervento ancora in corso;
- `total_work_seconds`: durata cronologica tra primo start e ultimo end;
- `total_operator_seconds`: somma delle durate personali, cioè ore uomo;
- conteggi di operatori entrati, terminati e presenze aperte.

## Interventi ricorrenti

Le configurazioni ricorrenti tenant sono salvate in `recurring_intervention_series`; la squadra predefinita usa `recurring_intervention_operator`. Per la demo è supportata la frequenza settimanale con intervallo 1, 2 o 3 e giorni ISO da 1 (lunedì) a 7 (domenica).

La settimana contenente `start_date`, con lunedì come primo giorno ISO, è la settimana zero. Una data candidata è valida quando il suo giorno ISO è selezionato e `settimane_trascorse % interval === 0`. Questo rende stabile anche la cadenza quindicinale.

`RecurringInterventionGeneratorService` genera esplicitamente normali record `Intervention`, collegati tramite `recurring_series_id`, `recurrence_date` e chiave univoca. La generazione è tenant-aware, transazionale e idempotente; non deve avvenire durante query, accessor o caricamento del calendario.

Ogni occorrenza copia cantiere, titolo, descrizione, orari, caposquadra e pivot squadra. PWA, dataset offline e timbrature usano esclusivamente l'occorrenza e `intervention_operator`, mai direttamente la squadra della serie. Una modifica rilevante alla singola occorrenza imposta `is_recurrence_exception`; gli aggiornamenti massivi futuri ignorano eccezioni, completati e annullati.

## Ordine critico dei middleware tenant

Sulle route tenant operatore, NFC/QR e sull’endpoint Livewire, `InitializeTenantBySlug` deve precedere:

- `StartSession`;
- ripristino di `TenantUser` tramite `tenant_web`;
- `AuthenticateSession`, quando presente;
- `SubstituteBindings` e query su modelli tenant;
- esecuzione dei componenti Livewire.

Ordine atteso semplificato:

```text
EncryptCookies
AddQueuedCookiesToResponse
InitializeTenantBySlug
StartSession
PersistTenantSlugInSession
Authenticate / AuthenticateSession
SubstituteBindings
```

`InitializeTenantBySlug` deve preferire lo slug della route, inizializzare `TenantManager`, impostare `URL::defaults` e dimenticare sempre il tenant nel `finally`.

Per POST Livewire senza `{tenant}`, usare Referer o sessione come fallback. Sulle richieste Livewire centrali prive di contesto tenant il middleware deve restare neutro. `PersistTenantSlugInSession` salva lo slug dopo l’avvio della sessione.

Non applicare il middleware tenant a `/admin`. Non usare route model binding tenant quando può essere eseguito prima dell’inizializzazione; preferire query esplicite dopo il middleware.

## Web app operatore e PWA

La web app operatore è Blade mobile-first, separata da Filament e ottimizzata per smartphone. Mostra interventi giornalieri, dettaglio cantiere, stato e azioni esplicite di inizio e termine.

La PWA comprende manifest, service worker, IndexedDB, stato online/offline, lettore NFC interno e scanner QR interno. Il service worker non deve inventare risposte di login o timbratura: gli eventi offline vengono accodati esplicitamente in IndexedDB e validati dal server alla sincronizzazione.

L'identità visiva della PWA usa gli asset locali ufficiali in `public/images/brand`, la palette centralizzata in `resources/css/operator.css` e un manifest tenant-aware in `/t/{tenant}/operatore/manifest.webmanifest`. Nome, `id`, `start_url` e `scope` sono specifici del tenant; lo scope è limitato all'area operatore e non include mai `/admin`.

Il service worker viene registrato esclusivamente dall'area operatore con identità e Cache Storage separate per tenant (`gi-operator-{tenant}-{versione}`). Può memorizzare soltanto la shell statica locale e può eliminare esclusivamente versioni precedenti della cache dello stesso tenant. Non deve memorizzare HTML autenticato, login, API, risposte JSON, token, credenziali o dati operativi e non deve eliminare IndexedDB o eventi di timbratura pending.

La pagina operatore espone **Installa app**, la guida manuale iOS, lo stato di supporto/installazione e un avviso esplicito quando una nuova versione è pronta. L'aggiornamento richiede conferma dell'utente e il reload dopo `controllerchange` deve essere protetto da loop. La shell offline può leggere da IndexedDB soltanto il sottoinsieme operativo già autorizzato per mostrare profilo, interventi e numero di eventi pendenti.

La sincronizzazione del dataset operativo avviene automaticamente e senza mostrare dettagli tecnici nella schermata ordinaria. La scheda **Timbrature da sincronizzare** compare soltanto quando esistono eventi locali pendenti, rifiutati o in conflitto. Gli eventuali orari mostrati dalla PWA sono formattati nel fuso locale del dispositivo; i timestamp UTC originali restano conservati per audit e sincronizzazione.

Route principali:

```text
/admin
/t/{tenant}/admin
/t/{tenant}/operatore
/t/{tenant}/operatore/*
POST /t/{tenant}/operatore/offline-data/sync
POST /t/{tenant}/operatore/offline-attendance/sync
```

Non documentare `/n/{code}` come architettura definitiva.

## Login giornaliero e autorizzazione offline

- Il primo accesso della giornata deve avvenire online.
- L’operatore deve autenticarsi prima dell’inizio del turno.
- Dopo il login la PWA riceve un’autorizzazione offline giornaliera firmata o verificabile dal server.
- Non implementare login completamente offline né PIN locale nella demo.
- Non salvare password o hash password nel browser.
- L’autorizzazione offline scade a fine giornata o dopo una durata configurabile dal server.
- Dopo la scadenza è obbligatorio un nuovo login online.
- Una revoca utente o dispositivo deve invalidare l’uso offline alla prima sincronizzazione utile.

## Credenziali e payload fisici NFC/QR

Ogni `AttendancePoint` dispone di credenziali indipendenti:

- NFC: `nfc_token_hash`, `nfc_token_encrypted`, `nfc_token_prefix`, `nfc_generated_at`, `nfc_last_used_at`, `nfc_revoked_at`;
- QR: `qr_token_hash`, `qr_token_encrypted`, `qr_token_prefix`, `qr_generated_at`, `qr_last_used_at`, `qr_revoked_at`.

Formato fisico definitivo:

```text
NFC: GI1:N:{codice-casuale}
QR:  GI1:Q:{codice-casuale}
```

I codici:

- sono casuali, indipendenti, non prevedibili e con almeno 32 byte di entropia;
- non contengono dati sensibili o ID progressivi;
- usano l'hash SHA-256 per la risoluzione e la validazione operativa;
- sono conservati anche cifrati a riposo tramite il cast Laravel `encrypted`, basato su `APP_KEY`, esclusivamente per ristampa e gestione amministrativa autorizzata;
- non dipendono dalla sessione browser e restano ristampabili fino a rigenerazione o revoca;
- non devono essere registrati integralmente nei log;
- possono essere rigenerati o disattivati separatamente.
- identificano un `AttendancePoint`;
- non contengono URL, tenant, cantiere, operatore o ID progressivi;
- usano `GI1` come versione del formato;
- determinano il metodo tramite `N` oppure `Q`, mai tramite parametri modificabili.

Il formato potrà essere affinato mantenendo il versionamento `GI1`.

Rigenerare NFC non invalida QR e viceversa. La rigenerazione sostituisce immediatamente hash e valore cifrato della sola credenziale interessata e registra un evento di audit privo del token. Disattivare il punto rende entrambe le credenziali inutilizzabili senza cancellarne il ciphertext; riattivarlo riusa quelle esistenti se non revocate.

I punti legacy che possiedono soltanto l'hash non permettono di ricostruire il codice originale: il pannello mostra **Credenziale da rigenerare** e richiede una rigenerazione esplicita, senza modifiche automatiche durante visualizzazione o stampa. La sostituzione di `APP_KEY` rende indecifrabili i token già salvati e richiede la rigenerazione esplicita delle credenziali interessate.

`public_token_hash` e `token_prefix` sono legacy temporanei, mantenuti solo per compatibilità con dati esistenti. Non usarli per nuovi punti e non introdurre nuove dipendenze da questi campi.

Route correnti:

```text
/t/{tenant}/timbra/nfc/{token}
/t/{tenant}/timbra/qr/{token}
```

Route legacy temporanea:

```text
/t/{tenant}/timbra/{token}
```

La route legacy non deve essere usata per nuovi punti. Il metodo deriva dalla credenziale risolta, mai da un parametro query modificabile.

Le route pubbliche esistenti sono temporanee/legacy. NFC e QR non devono più aprire il flusso operativo principale tramite browser o fotocamera di sistema.

## Flusso operativo definitivo

1. L’operatore apre la PWA.
2. Effettua il login online giornaliero.
3. Il sistema associa il `TenantUser` al relativo `Operator`.
4. La PWA sincronizza i dati operativi necessari.
5. L’operatore sceglie `Leggi NFC` oppure `Scansiona QR`.
6. La PWA identifica localmente il punto di timbratura.
7. Acquisisce la posizione GPS.
8. Online invia immediatamente la timbratura al server.
9. Offline salva l’evento in IndexedDB come `pending`.
10. Al ritorno online sincronizza l’evento e lo sottopone alla validazione server.

La lettura deve avvenire esclusivamente dall’interno della PWA autenticata. L’operatore deve sempre confermare esplicitamente `Inizia intervento` o `Termina intervento`.

La lettura del payload non deve creare automaticamente una timbratura.

Disattivare `nfc_enabled` rifiuta NFC senza influire su QR. Disattivare `qr_enabled` rifiuta QR senza influire su NFC. Non mostrare dettagli del cantiere prima dell’autenticazione.

## IndexedDB e dati precaricati

Store previsti:

```text
offline_profile
offline_authorization
offline_interventions
offline_sites
offline_attendance_points
offline_credentials
pending_attendance_events
sync_metadata
```

Precaricare soltanto:

- operatore autenticato;
- interventi assegnati per oggi e domani;
- relativi cantieri, coordinate e raggio GPS;
- relativi punti NFC/QR e hash delle credenziali;
- istruzioni operative minime;
- ultima sincronizzazione e scadenza dei dati.

Non sincronizzare tutti i cantieri del tenant.

Eliminare i dati locali al logout, cambio utente, cambio tenant, revoca dispositivo o scadenza prevista dalle politiche. Non salvare password o hash password in IndexedDB.

## Lettura NFC interna

- Avviare la lettura soltanto da un pulsante esplicito.
- Usare `NDEFReader` quando Web NFC è supportato.
- Accettare esclusivamente record testuali nel formato `GI1:N:`.
- Confrontare localmente la credenziale tramite SHA-256.
- Non effettuare lettura continua.
- Offrire fallback QR o inserimento manuale controllato quando NFC non è disponibile.

## Scanner QR interno

- Usare la fotocamera direttamente dalla PWA.
- Accettare esclusivamente payload `GI1:Q:`.
- Non dipendere dalla fotocamera di sistema per il flusso principale.
- Consentire uso offline per i codici precaricati.
- Prevedere fallback manuale per test e dispositivi incompatibili.
- Non usare servizi QR esterni.

## Timbratura offline

Un evento offline contiene almeno:

```text
client_event_uuid
type: start | end
intervention reference
site reference
attendance point reference
credential_type: nfc | qr
credential hash/reference
client_recorded_at
latitude
longitude
accuracy
local_sequence
device_token
last_sync_at
status: pending
```

Il server aggiunge `server_received_at`, ritardo di sincronizzazione, esito di validazione, anomalie ed eventuali conflitti. La sincronizzazione deve essere idempotente tramite `client_event_uuid` univoco.

Una timbratura offline deve restare riconoscibile come tale e `pending` fino alla validazione server.

## Timestamp online e offline

- Online: `recorded_at` deriva esclusivamente dal server.
- Offline: `client_recorded_at` viene conservato senza alterazioni.
- `server_received_at` viene sempre impostato dal server alla ricezione.
- Il server decide il `recorded_at` definitivo secondo le regole di validazione.
- Non descrivere mai l’orario offline come certificato dal server.
- Conservare sia ora dispositivo sia ora ricezione.
- Rilevare scarti di orologio, ritardi e incoerenze temporali.

## Sincronizzazione batch

L'endpoint batch tenant-aware è implementato. Il server deve continuare a:

- autenticare utente e dispositivo;
- verificare l’autorizzazione offline giornaliera;
- garantire idempotenza per evento;
- ordinare gli eventi tramite sequenza e tempi disponibili;
- controllare coerenza start/end;
- verificare credenziale, punto, intervento e assegnazione;
- ricalcolare sempre la distanza GPS;
- rilevare dati locali obsoleti;
- restituire un esito separato per ogni evento;
- non modificare o eliminare eventi originali senza audit;
- segnalare i conflitti senza risolverli silenziosamente.

## Registro AttendanceScan

`AttendanceScan` registra nel database tenant le aperture NFC/QR, anche senza successiva timbratura. Contiene punto, cantiere, operatore e intervento quando noti, tipo credenziale, timestamp server, autenticazione, esito, GPS, precisione, distanza, hash dispositivo, IP, user agent, stato, anomalie e metadata.

Stati:

```text
opened
authenticated
attendance_created
warning
rejected
```

Usare una deduplicazione basata su sessione e finestra temporale per evitare record incontrollati durante refresh immediati o aggiornamenti Livewire.

## AttendanceRecord e anomalie strutturate

Ogni timbratura registra intervento, operatore, cantiere, punto, scansione originaria, tipo `start`/`end`, metodo, timestamp server, GPS, precisione, distanza, dispositivo/browser, IP, stato e anomalie.

Per un end correttamente abbinato sono inoltre persistiti `paired_record_id`, `started_at`, `ended_at` e `duration_seconds`. Non calcolare durate sommando liberamente tutte le righe: usare esclusivamente coppie chiuse prodotte da `InterventionActualsService`.

Stati:

```text
valid
warning
rejected
corrected
```

Le anomalie sono memorizzate in `anomaly_codes` e `anomaly_details`. `anomaly_reason` rimane il riepilogo leggibile in italiano.

Codici correnti:

```text
gps_missing
site_coordinates_missing
outside_allowed_radius
gps_low_accuracy
new_device
revoked_device
operator_not_assigned
schedule_mismatch
duplicate_start
end_without_start
inactive_point
invalid_credential
offline_event
offline_authorization_expired
client_clock_mismatch
client_time_before_last_sync
sync_delayed
duplicate_client_event
offline_sequence_conflict
credential_revoked_before_sync
credential_revoked_after_client_time
stale_intervention_data
offline_gps_missing
```

Regole demo:

- fuori raggio: warning;
- precisione GPS oltre 100 metri: warning;
- dispositivo nuovo: warning;
- dispositivo revocato: rejected;
- punto o credenziale disattivati: rejected;
- doppio start: rejected;
- end senza start: rejected;
- coordinate cantiere mancanti: warning;
- GPS richiesto ma mancante: warning o rejected secondo configurazione.

Impedire due start consecutivi e un end senza intervento in corso. Usare transazioni tenant e `InterventionService` per le transizioni.

## Rettifiche amministrative

Le timbrature non devono essere eliminate normalmente. La rettifica:

- richiede motivazione;
- imposta `corrected`;
- registra `corrected_at`, `corrected_by` e `correction_reason`;
- conserva il record originale e l’audit essenziale.

## GPS, privacy e valore probatorio

Il GPS è un controllo aggiuntivo, non un metodo autonomo obbligatorio. Acquisire la posizione soltanto al click esplicito di inizio o fine.

Non usare tracking continuo, `watchPosition`, GPS in background, biometria o fingerprinting invasivo. Non tentare di leggere IMEI, MAC address, seriali o identificativi hardware non accessibili al browser.

In modalità offline salvare coordinate e precisione insieme all’evento. Coordinate e raggio del sito sono disponibili localmente solo per feedback immediato; la distanza autorevole viene sempre ricalcolata dal server. Posizione mancante o poco precisa genera un’anomalia.

Il browser può generare un token casuale persistente in `localStorage`; il server salva soltanto l’hash. Il dispositivo è un controllo informativo, non una prova assoluta.

NFC e QR statici non costituiscono da soli prova assoluta di presenza. La verifica combina:

- login operatore;
- token del punto/cantiere;
- GPS e relativa precisione;
- distanza dal cantiere;
- dispositivo/browser;
- intervento assegnato o compatibile;
- sequenza degli eventi;
- timestamp client e server.

I payload statici possono essere copiati. Nessun singolo controllo certifica in modo assoluto la presenza. Le timbrature offline restano pending fino alla validazione server e i conflitti non devono essere risolti silenziosamente.

## QR locale e targhetta

I QR sono generati localmente con `endroid/qr-code` 6.0.9. Non usare servizi esterni. Per il flusso definitivo il contenuto fisico è esclusivamente il payload `GI1:Q:{codice-casuale}`. Gli URL HTTPS nei QR appartengono soltanto al flusso legacy temporaneo.

Sono disponibili SVG, PNG e targhetta HTML stampabile A5 con layout NFC + QR oppure solo QR. La targhetta non deve stampare il token come testo, non deve includere la navigazione Filament e deve indicare che la posizione viene richiesta esclusivamente durante la timbratura.

La targhetta mostra in alto nome e indirizzo completo del cantiere, oltre al nome del punto. L'istruzione di accesso alla PWA deve restare compatta su una sola riga nel layout A5.

Non generare PDF server-side per la targhetta nella demo.

## Filament e dashboard timbrature

Il gruppo tenant `Timbrature` usa le etichette **Punti di timbratura**, **Scansioni NFC/QR** e **Timbrature**. Il gruppo `Anagrafiche` usa **Utenti e accessi** per la gestione delle credenziali tenant.

La dashboard tenant mostra:

- operatori attualmente in intervento;
- timbrature odierne;
- scansioni NFC e QR odierne;
- anomalie GPS;
- dispositivi nuovi;
- interventi programmati senza timbratura;
- durata media degli interventi completati;
- tabella delle ultime anomalie.

Tutte le query devono usare esclusivamente il database tenant.

## Allegati e informazioni operative

Gli allegati tenant sono record polimorfici `Attachment` collegati tramite morph map esplicita `site`, `operator` e `tenant_user`. I file non sono salvati nel database né in `public/storage`: il disk `tenant_private` usa `storage/app/tenant-private` e il percorso include UUID tenant, alias dell'entità, UUID pubblico dell'entità e nome fisico casuale.

Il database conserva soltanto metadata e percorso privato. MIME ed estensione vengono determinati lato server. Sono bloccati SVG, eseguibili, script e archivi; i limiti applicativi sono 15 MB per immagini, 25 MB per documenti e 150 MB per video. Limiti inferiori di PHP o web server restano prevalenti e non devono essere aggirati modificando l'infrastruttura.

Gli allegati cantiere destinati alla PWA richiedono `is_operational=true` e `is_confidential=false`. Il dataset offline include esclusivamente metadata e URL autenticato, mai file binari. Gli allegati operatore sono documenti HR riservati all'amministrazione tenant e non vengono esposti automaticamente all'operatore.

Il record usa soft delete e conserva normalmente il file. Sostituzione, upload, download riservato, modifica metadata, eliminazione, ripristino ed eliminazione definitiva producono `AttachmentEvent` privi di contenuto e path. L'eliminazione definitiva è riservata al ruolo più elevato attualmente disponibile nel tenant, `is_admin`.

## Sicurezza

- Non committare mai `.env`.
- Non inserire password, chiavi o token pubblici nel repository.
- Non esporre ID progressivi come credenziali.
- Usare autorizzazioni Laravel e verificare il ruolo amministrativo.
- Validare sempre il tenant attivo e l’isolamento dei record.
- Applicare rate limit alle route di scansione.
- Usare CSRF sulle azioni POST.
- Usare timestamp server.
- Conservare distintamente timestamp client e ricezione per eventi offline.
- Non salvare password o hash password in IndexedDB.
- Non inserire token completi nei log.
- Non usare IMEI, MAC address, biometria o fingerprinting invasivo.
- Non usare servizi QR esterni.
- Non usare `chmod 777`.
- Non usare `migrate:fresh` senza conferma esplicita.
- Non eseguire comandi distruttivi sui database.
- Non modificare Apache, PHP-FPM o sistema operativo senza richiesta.

## Comandi tenant

```text
tenant:migrate
tenant:seed-demo
tenant:make-user
tenant:create-attendance-point
tenant:regenerate-attendance-credential
tenant:generate-recurring-interventions
```

I comandi devono inizializzare il tenant, usare solo il database tenant e dimenticarlo nel `finally`. I token non devono essere salvati in chiaro: il database conserva hash e ciphertext Laravel.

## Regole per Codex

Prima di modificare codice:

- leggere `AGENTS.md` e i file coinvolti;
- verificare lo stato Git;
- descrivere brevemente il piano;
- preservare modifiche non correlate;
- fare modifiche piccole e verificabili.

Dopo ogni modifica:

- eseguire i test pertinenti e `php artisan test`;
- eseguire `php artisan route:list` quando si aggiungono route;
- eseguire `php artisan migrate:status` quando si aggiungono migration;
- eseguire `npm run build` quando cambia il frontend;
- eseguire `git diff --check`;
- aggiornare `AGENTS.md`, `README.md` o la procedura in `docs/` quando cambiano architettura, stato implementato, flussi utente o procedure operative;
- riepilogare i file modificati;
- non fare commit salvo richiesta esplicita.

Non applicare migration reali durante lo sviluppo senza richiesta esplicita. Non installare pacchetti senza autorizzazione.

## Attività residue della demo

1. Test reali con tag NFC e dispositivi Android compatibili.
2. Test reali dello scanner QR sui browser target e verifica dei fallback.
3. Rifinitura grafica del pannello tenant e della PWA.
4. Dati demo Modo Service.
5. Manuale cliente PDF finale obbligatorio.

## Fuori scope per la demo

Non implementare ora:

- pagamenti, fatturazione e abbonamenti reali;
- onboarding automatico;
- notifiche push;
- funzionamento offline general-purpose oltre dati assegnati e coda timbrature prevista;
- beacon Bluetooth e badge fisici;
- geofencing in background;
- report PDF complessi diversi dal manuale cliente finale;
- personalizzazioni specifiche non riutilizzabili.
