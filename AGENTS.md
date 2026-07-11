# Gestione Interventi SaaS

## Obiettivo

Realizzare una piattaforma SaaS multitenant per la gestione di:

- aziende di servizi;
- clienti e cantieri;
- operatori;
- interventi programmati;
- timbrature tramite NFC, QR code, GPS e web app PWA;
- controllo presenze e anomalie.

La priorità immediata è una demo funzionante da presentare a Modo Service.

## Stack

- PHP 8.3
- Laravel 13
- Filament 5
- Livewire 4
- MariaDB
- Apache con PHP-FPM
- Vite
- PWA web per gli operatori

## Ambiente

Dominio DEV/demo:

```text
https://demo.gestione-interventi.it

Directory progetto:

/srv/gestione-interventi

Branch di lavoro:

demo-mvp
Architettura multitenant

Il sistema deve usare:

un database centrale;
un database separato per ogni tenant;
connessioni tenant selezionate dinamicamente;
migration centrali separate dalle migration tenant.

Database DEV esistenti:

gestione_interventi_central_dev
gestione_interventi_tenant_demo

Il database centrale contiene:

tenants;
domini;
utenti amministrativi centrali;
piani e abbonamenti futuri;
stato e scadenza demo;
configurazione database tenant.

Il database tenant contiene:

utenti;
operatori;
clienti;
cantieri;
interventi;
punti di timbratura;
timbrature;
dispositivi;
anomalie;
impostazioni azienda.

Non inserire dati operativi dei clienti nel database centrale.

Struttura applicativa

Il pannello Filament è destinato ad amministratori e responsabili.

Percorso:

/admin

La web app operatore deve essere separata da Filament.

Percorsi previsti:

/operatore
/timbra/{token}

La PWA deve essere ottimizzata per smartphone.

Demo MVP

La demo deve consentire:

login amministratore;
gestione operatori;
gestione clienti;
gestione cantieri;
creazione interventi;
assegnazione intervento a un operatore;
apertura della web app operatore;
scansione NFC o QR tramite URL;
identificazione del cantiere;
richiesta posizione GPS;
avvio intervento;
chiusura intervento;
visualizzazione della durata;
visualizzazione della timbratura nel pannello Filament;
segnalazione di eventuale distanza eccessiva dal cantiere.
Metodi di timbratura

Valori previsti:

nfc
qr
gps
app
manual
badge
kiosk

Per la demo implementare:

nfc
qr
manual

Il GPS è un controllo aggiuntivo, non un metodo autonomo obbligatorio.

Flusso NFC e QR

NFC e QR aprono un URL con token casuale:

/timbra/{token}

Il token:

non deve essere un ID progressivo;
deve essere lungo e non prevedibile;
deve identificare il punto di timbratura;
deve poter essere disattivato;
non deve contenere dati sensibili.

Per la prima versione NFC e QR possono utilizzare lo stesso token.

La scansione non deve registrare automaticamente la timbratura.

Deve mostrare:

[ Inizia intervento ]

oppure:

[ Termina intervento ]
Regole timbrature

Ogni timbratura deve registrare almeno:

tenant;
operatore;
cantiere;
intervento;
punto di timbratura;
tipo entrata/uscita;
metodo;
data e ora del server;
coordinate GPS;
precisione GPS;
distanza dal cantiere;
dispositivo/browser;
indirizzo IP;
stato;
eventuale anomalia.

Gli orari devono essere generati dal server.

Non fidarsi dell’orario del dispositivo client.

Dispositivo

La web app può associare un browser tramite token casuale persistente.

Non tentare di leggere:

IMEI;
MAC address;
numero seriale;
identificativi hardware non accessibili al browser.

Il dispositivo è un controllo informativo, non una prova assoluta.

Modelli minimi MVP
Operator

Campi minimi:

id
user_id
name
phone
active
Client
id
company_name
contact_name
email
phone
notes
Site
id
client_id
name
address
latitude
longitude
allowed_radius_meters
active
Intervention
id
site_id
operator_id
scheduled_start
scheduled_end
actual_start
actual_end
status
notes

Stati iniziali:

scheduled
in_progress
completed
cancelled
AttendancePoint
id
site_id
name
token_hash
nfc_enabled
qr_enabled
active
AttendanceRecord
id
intervention_id
operator_id
site_id
attendance_point_id
type
method
recorded_at
latitude
longitude
accuracy
distance_from_site
device_token
ip_address
status
anomaly_reason

Tipi:

start
end

Stati:

valid
warning
rejected
corrected
Sicurezza
Non committare mai .env.
Non inserire password o chiavi nel repository.
Non esporre ID progressivi nei token pubblici.
Usare autorizzazioni Laravel.
Validare sempre il tenant attivo.
Impedire accesso a record appartenenti ad altri tenant.
Non usare chmod 777.
Non usare migrate:fresh senza conferma esplicita.
Non eseguire comandi distruttivi sul database.
Non modificare configurazioni Apache o sistema operativo senza richiesta esplicita.
Regole per Codex

Prima di modificare codice:

leggere i file coinvolti;
verificare lo stato Git;
descrivere brevemente il piano;
fare modifiche piccole e verificabili.

Dopo ogni modifica:

eseguire i test pertinenti;
eseguire php artisan test;
eseguire php artisan route:list quando vengono aggiunte route;
eseguire php artisan migrate:status quando vengono aggiunte migration;
eseguire npm run build quando viene modificato il frontend;
mostrare il riepilogo dei file modificati;
non fare commit automaticamente salvo richiesta esplicita.
Priorità

Ordine di sviluppo:

infrastruttura multitenant;
tenant demo funzionante;
anagrafiche tenant;
interventi;
punti NFC/QR;
web app operatore;
GPS;
dashboard demo;
PWA installabile;
rifinitura grafica.
Fuori scope per la demo

Non implementare ora:

pagamenti;
fatturazione;
abbonamenti reali;
onboarding automatico;
notifiche push;
funzionamento offline completo;
beacon Bluetooth;
badge fisici;
geofencing in background;
report PDF complessi;
personalizzazioni specifiche non riutilizzabili.