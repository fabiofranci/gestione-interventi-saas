# Test manuale allegati tenant

## Prerequisiti

La migration tenant `2026_07_13_000019_create_attachments` deve essere applicata esplicitamente nell'ambiente da verificare. I file sono salvati nel disk privato `tenant_private`, sotto `storage/app/tenant-private`, e non sono raggiungibili tramite `/storage`.

I limiti applicativi sono:

- immagini JPEG/PNG/WebP: 15 MB;
- PDF, DOC/DOCX, XLS/XLSX e TXT: 25 MB;
- video MP4/MOV/WebM: 150 MB.

Verificare anche `upload_max_filesize` e `post_max_size`: se PHP o il reverse proxy hanno limiti inferiori, la richiesta viene rifiutata prima di raggiungere Laravel. Questa implementazione non modifica `php.ini`, Apache o PHP-FPM.

## Allegato operativo del cantiere

1. Accedere a `/t/{tenant}/admin/sites` come amministratore tenant.
2. Aprire un cantiere e compilare “Informazioni operative”, inclusi accesso, orari, chiavi e rischi.
3. Aprire il RelationManager “Allegati” e selezionare “Carica allegato”.
4. Caricare un'immagine o un PDF, scegliere una categoria e abilitare “Disponibile agli operatori”.
5. Verificare titolo, categoria, dimensione, data documento e scadenza.
6. Usare “Visualizza” e “Scarica”: l'URL deve contenere una UUID e non il percorso fisico.
7. Accedere come operatore assegnato a un intervento odierno sul cantiere.
8. Aprire il dettaglio intervento e verificare note operative e metadata dell'allegato.
9. Scaricare il file online. Il contenuto non deve essere inserito automaticamente in IndexedDB.

## Documento riservato dell'operatore

1. Accedere a `/t/{tenant}/admin/operators` e aprire un operatore.
2. Nel RelationManager “Documenti” caricare contratto, cedolino, documento di identità o idoneità sanitaria.
3. Verificare che il documento venga salvato come riservato anche se il toggle non viene selezionato.
4. Impostare una scadenza trascorsa e una entro 30 giorni; verificare badge, filtri e contatori dashboard.
5. Accedere come operatore e verificare che questi documenti non compaiano né nella PWA né nel dataset offline.
6. Scaricare il documento da amministratore e verificare la registrazione dell'evento `confidential_download` senza contenuto o path del file.

## Ciclo di vita

1. Sostituire il file e verificare che metadata e UUID dell'allegato restino invariati.
2. Eliminare normalmente: il record deve essere in soft delete e il file deve restare conservato.
3. Ripristinare e verificare che download e anteprima tornino disponibili.
4. Eliminare nuovamente e usare “Elimina definitivamente” con conferma forte.
5. Verificare la rimozione fisica e l'evento audit `force_delete`.

## Limitazioni intenzionali

- Nessun contenuto binario viene incluso nel dataset offline; sono sincronizzati soltanto metadata e URL autenticato.
- Il controller usa lo streaming del filesystem Laravel, ma non implementa una gestione Range HTTP dedicata per video molto grandi.
- Non vengono calcolati “attestati mancanti”: non esiste ancora una matrice obbligatoria attendibile per ruolo o mansione.
