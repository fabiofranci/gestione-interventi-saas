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
- PWA web operatore
- `endroid/qr-code` 6.0.9 per QR locali SVG e PNG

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

La PWA comprende manifest, service worker e pagina offline informativa. La cache deve riguardare soltanto asset statici essenziali. Non intercettare o simulare offline login, POST o timbrature. Il funzionamento offline completo non fa parte della demo.

## Credenziali NFC e QR

Ogni `AttendancePoint` dispone di credenziali indipendenti:

- NFC: `nfc_token_hash`, `nfc_token_prefix`, `nfc_last_used_at`;
- QR: `qr_token_hash`, `qr_token_prefix`, `qr_last_used_at`.

I token:

- sono casuali, indipendenti, non prevedibili e con almeno 32 byte di entropia;
- non contengono dati sensibili o ID progressivi;
- sono memorizzati esclusivamente come SHA-256;
- sono disponibili in chiaro solo durante creazione o rigenerazione;
- non devono essere registrati integralmente nei log;
- possono essere rigenerati o disattivati separatamente.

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

## Flusso di scansione e timbratura

L’apertura di una credenziale valida:

1. inizializza il tenant;
2. risolve il token tramite hash;
3. registra o recupera una `AttendanceScan` deduplicata;
4. aggiorna l’ultimo utilizzo NFC o QR;
5. richiede il login, se necessario;
6. individua gli interventi compatibili;
7. mostra `Inizia intervento` oppure `Termina intervento`.

La scansione non deve creare automaticamente una timbratura. Solo il click esplicito dell’operatore crea un `AttendanceRecord`.

Disattivare `nfc_enabled` rifiuta NFC senza influire su QR. Disattivare `qr_enabled` rifiuta QR senza influire su NFC. Non mostrare dettagli del cantiere prima dell’autenticazione.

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

Il GPS è un controllo aggiuntivo, non un metodo autonomo obbligatorio. Richiedere la posizione con `navigator.geolocation.getCurrentPosition` soltanto durante l’azione di timbratura.

Non usare tracking continuo, `watchPosition`, GPS in background, biometria o fingerprinting invasivo. Non tentare di leggere IMEI, MAC address, seriali o identificativi hardware non accessibili al browser.

Il browser può generare un token casuale persistente in `localStorage`; il server salva soltanto l’hash. Il dispositivo è un controllo informativo, non una prova assoluta.

NFC e QR statici non costituiscono da soli prova assoluta di presenza. La verifica combina:

- login operatore;
- token del punto/cantiere;
- GPS e relativa precisione;
- distanza dal cantiere;
- dispositivo/browser;
- intervento assegnato o compatibile;
- timestamp generato dal server.

Non fidarsi mai dell’orario o dello stato dichiarato dal client. Nessun tracking continuo.

## QR locale e targhetta

I QR sono generati localmente con `endroid/qr-code` 6.0.9. Non usare servizi esterni. Il contenuto deve essere esclusivamente un URL HTTPS generato dal server.

Sono disponibili SVG, PNG e targhetta HTML stampabile A5 con layout NFC + QR oppure solo QR. La targhetta non deve stampare il token come testo, non deve includere la navigazione Filament e deve indicare che la posizione viene richiesta esclusivamente durante la timbratura.

Non generare PDF server-side per la targhetta nella demo.

## Filament e dashboard timbrature

Il gruppo tenant `Timbrature` contiene punti di timbratura, registro scansioni in sola lettura e registro timbrature con anomalie e rettifica.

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
- riepilogare i file modificati;
- non fare commit salvo richiesta esplicita.

Non applicare migration reali durante lo sviluppo senza richiesta esplicita. Non installare pacchetti senza autorizzazione.

## Attività residue della demo

1. Applicare e verificare le migration tenant nell’ambiente demo con procedura controllata.
2. Generare le credenziali reali NFC/QR e programmare i tag NFC.
3. Completare prove end-to-end su smartphone Android e iOS.
4. Rifinire filtri, testi, stati vuoti e feedback della web app operatore.
5. Verificare installazione PWA, permessi GPS e connettività instabile.
6. Preparare dati, checklist e copione della presentazione Modo Service.
7. Completare audit, autorizzazioni e test di isolamento prima della produzione.
8. Preparare, come attività finale, il manuale PDF cliente.

## Fuori scope per la demo

Non implementare ora:

- pagamenti, fatturazione e abbonamenti reali;
- onboarding automatico;
- notifiche push;
- funzionamento offline completo;
- beacon Bluetooth e badge fisici;
- geofencing in background;
- report PDF complessi diversi dal manuale cliente finale;
- personalizzazioni specifiche non riutilizzabili.
