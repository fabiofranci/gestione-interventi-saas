# Verifica manuale timbrature e consuntivo

## Presenza singola

1. Accedere alla PWA come operatore con un intervento programmato per oggi.
2. Registrare l'inizio tramite NFC, QR o timbratura libera.
3. Verificare che la card e il dettaglio mostrino **In corso**.
4. Attendere un intervallo verificabile e registrare l'uscita.
5. Verificare il messaggio **Intervento terminato**, la durata personale e lo spostamento automatico nella sezione **Completati**.
6. Nel pannello tenant aprire l'intervento e verificare la sezione **Consuntivo**: primo ingresso, ultima uscita, durata cronologica, ore uomo, operatori entrati/terminati e zero presenze aperte.
7. Nella tabella **Presenze della squadra** verificare ingresso, uscita, durata, metodo e anomalie.

## Squadra e ore uomo

1. Assegnare Mario e Laura allo stesso intervento.
2. Registrare Mario 08:00–10:00 e Laura 08:30–10:00.
3. Dopo l'uscita di Mario, mentre Laura è ancora attiva, verificare che lo stato resti **In corso** e che sia indicata una presenza aperta.
4. Dopo l'uscita di Laura verificare lo stato **Completato**.
5. Verificare **Durata cronologica: 02:00:00** e **Ore uomo: 03:30:00**.
6. Ripetere lasciando un terzo operatore assegnato che non entra: il suo mancato ingresso non deve bloccare il completamento.

## Offline e idempotenza

1. Dopo la sincronizzazione giornaliera, registrare start ed end senza connessione.
2. Ripristinare la rete e sincronizzare.
3. Verificare durata e consuntivo nel dettaglio amministrativo.
4. Ripetere l'invio dello stesso evento e verificare che restino una sola uscita e una sola durata, senza incremento delle ore uomo.

La migration tenant del consuntivo deve essere applicata soltanto dopo autorizzazione esplicita. Non usare `migrate:fresh`.
