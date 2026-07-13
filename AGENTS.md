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
- il primo end non completa l’intervento per tutta la squadra;
- il completamento complessivo resta un’azione amministrativa/manuale esplicita.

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

- NFC: `nfc_token_hash`, `nfc_token_prefix`, `nfc_last_used_at`;
- QR: `qr_token_hash`, `qr_token_prefix`, `qr_last_used_at`.

Formato fisico definitivo:

```text
NFC: GI1:N:{codice-casuale}
QR:  GI1:Q:{codice-casuale}
```

I codici:

- sono casuali, indipendenti, non prevedibili e con almeno 32 byte di entropia;
- non contengono dati sensibili o ID progressivi;
- sono memorizzati esclusivamente come SHA-256;
- sono disponibili in chiaro solo durante creazione o rigenerazione;
- non devono essere registrati integralmente nei log;
- possono essere rigenerati o disattivati separatamente.
- identificano un `AttendancePoint`;
- non contengono URL, tenant, cantiere, operatore o ID progressivi;
- usano `GI1` come versione del formato;
- determinano il metodo tramite `N` oppure `Q`, mai tramite parametri modificabili.

Il formato potrà essere affinato mantenendo il versionamento `GI1`.

Rigenerare NFC non invalida QR e viceversa. Se il token QR viene perso deve essere rigenerato: non è recuperabile dal database.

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
```

I comandi devono inizializzare il tenant, usare solo il database tenant e dimenticarlo nel `finally`. Mostrare i token una sola volta e non salvarli in chiaro.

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
