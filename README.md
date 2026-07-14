# Gestione Interventi SaaS

Piattaforma Laravel multitenant per aziende di servizi: clienti, cantieri, operatori, interventi programmati, timbrature NFC/QR/libere, GPS, anomalie e operatività PWA online/offline.

La priorità corrente è una demo mobile realmente utilizzabile per Modo Service.

## Stack

- PHP 8.3, Laravel 13
- Filament 5, Livewire 4
- MariaDB con database centrale e un database per tenant
- Vite, Leaflet 1.9.4 e FullCalendar 6
- PWA mobile-first con service worker e IndexedDB
- `endroid/qr-code` 6.0.9 per QR SVG/PNG generati localmente

Non aggiungere dipendenze senza autorizzazione esplicita.

## Architettura multitenant

Il database centrale contiene esclusivamente dati di piattaforma e configurazione dei tenant. Tutti i dati operativi risiedono nel database tenant e i relativi modelli usano esplicitamente la connessione `tenant`.

Le migration sono separate:

- `database/migrations`: piattaforma centrale;
- `database/migrations/tenant`: dati operativi tenant.

L'inizializzazione tenant deve precedere sessione, autenticazione `tenant_web`, binding e Livewire. Il pannello centrale non deve caricare Resource tenant.

## Accessi principali

- Pannello centrale: `/admin`
- Pannello tenant: `/t/{tenant}/admin`
- Login operatore: `/t/{tenant}/operatore/login`
- PWA operatore: `/t/{tenant}/operatore`
- Manifest PWA tenant-aware: `/t/{tenant}/operatore/manifest.webmanifest`

Nel pannello tenant le sezioni operative sono presentate con etichette rivolte al cliente: **Utenti e accessi**, **Punti di timbratura**, **Scansioni NFC/QR** e **Timbrature**.

## Stato implementato

- autenticazione centrale, tenant e operatore;
- anagrafiche, cantieri, operatori e utenti di accesso;
- interventi multi-operatore con caposquadra e calendario;
- interventi ricorrenti settimanali con squadra predefinita, anteprima, generazione idempotente ed eccezioni per singola occorrenza;
- geocodifica Nominatim/OpenStreetMap e mappa Leaflet con asset locali;
- allegati privati tenant-aware per cantieri e operatori, informazioni operative, scadenze e audit;
- identità visiva PWA basata su asset locali Gestione Interventi, manifest tenant-aware, icone normali/maskable, installazione guidata e shell offline versionata;
- credenziali NFC e QR indipendenti nel formato versionato `GI1`, validate tramite hash e ristampabili dal ciphertext Laravel protetto da `APP_KEY`;
- QR locali SVG/PNG e targhetta A5 con cantiere, indirizzo, punto, QR e NFC;
- PWA con lettura NFC, scanner QR interno e fallback manuale;
- timbratura libera, GPS e anomalie strutturate;
- consuntivo persistito con pairing start/end, durata cronologica e ore uomo distinte;
- dataset offline limitato agli interventi assegnati;
- autorizzazione offline giornaliera, coda IndexedDB e sincronizzazione batch idempotente;
- validazione server, ricalcolo GPS, audit e gestione esplicita dei conflitti.

## Esperienza PWA e timestamp

Il dataset offline viene sincronizzato automaticamente e senza mostrare informazioni tecniche durante l'uso normale. La scheda **Timbrature da sincronizzare** appare solo in presenza di eventi locali che richiedono invio o attenzione.

Ogni tenant ha `id`, `start_url`, scope e cache del service worker separati. La cache contiene soltanto asset locali della shell; contenuti autenticati, API, login, token e dati operativi restano esclusi. L'installazione è proposta dal browser su Android/desktop, mentre su iPhone e iPad la PWA mostra la procedura Safari **Condividi → Aggiungi alla schermata Home**. Gli aggiornamenti pronti vengono applicati soltanto dopo conferma dell'operatore.

I timestamp autorevoli e di audit restano memorizzati in UTC. Quando la PWA mostra un orario locale, lo formatta nel fuso del dispositivo senza alterare il valore originale.

Il primo accesso della giornata deve avvenire online. Password e relativi hash non vengono salvati nel browser.

## Sviluppo e verifiche

Non applicare migration reali durante lo sviluppo senza autorizzazione e non usare `migrate:fresh` sui database del progetto.

Comandi di verifica ordinari:

```bash
vendor/bin/pint
php artisan test
npm run build
git diff --check
```

Comandi tenant disponibili:

```text
tenant:migrate
tenant:seed-demo
tenant:make-user
tenant:create-attendance-point
tenant:regenerate-attendance-credential
tenant:generate-recurring-interventions
```

## Verifiche manuali

- [Punti di timbratura, targhetta, PWA e timbratura libera](docs/attendance-points-and-free-attendance-manual-test.md)
- [Coordinate e mappa cantiere](docs/site-coordinate-manual-test.md)
- [Calendario interventi](docs/intervention-calendar-manual-test.md)
- [Timbrature e consuntivo intervento](docs/intervention-actuals-manual-test.md)
- [Allegati tenant e informazioni operative](docs/tenant-attachments-manual-test.md)

`AGENTS.md` è la specifica operativa completa e deve essere aggiornato insieme al codice quando cambiano architettura, flussi o stato della demo.
