# Verifica manuale PWA operatore e identità visiva

La PWA usa esclusivamente gli asset locali in `public/images/brand`. Il nome del tenant resta dinamico; il marchio comune è Gestione Interventi.

## Procedura

1. Aprire da smartphone `/t/{tenant}/operatore/login`, verificare logo, tenant, campi e tastiera email, quindi accedere online.
2. Installare la PWA dal browser e verificare nome `Interventi`, icona quadrata e assenza di deformazioni.
3. Avviare l'app dalla schermata Home e verificare apertura nel percorso dello stesso tenant, senza interfaccia del browser.
4. Controllare icona e colore di splash, logo in login, header e pagina offline.
5. Nella dashboard verificare che intervento corrente o prossimo preceda gli strumenti di timbratura e mostri cliente, cantiere, indirizzo, orario, squadra e ruolo.
6. Provare `Leggi NFC`: verificare stato di lettura, conferma esplicita e feedback testuale.
7. Provare `Scansiona QR`: verificare fotocamera posteriore, chiusura scanner, conferma e fallback controllato.
8. Provare `Timbratura libera`: selezionare l'intervento, acquisire GPS, confermare e verificare il messaggio finale.
9. Dopo una sincronizzazione, disattivare la rete: verificare badge Offline, data ultimo aggiornamento, scadenza autorizzazione e accesso ai dati previsti.
10. Creare un evento offline, riattivare la rete e verificare contatore pending, sincronizzazione e scomparsa dalla coda solo dopo l'esito server.
11. Ripetere installazione, NFC/QR e offline su Android Chrome compatibile.
12. Su iPhone verificare installazione da Safari, safe area, icona e fallback NFC/QR compatibile con il dispositivo.
13. Verificare il layout a 320, 360, 390 e 430 px: nessun overflow, campi almeno 16 px e pulsanti facilmente selezionabili.
14. Ruotare in landscape e verificare che header, contenuti, scanner e navigazione restino utilizzabili.

Il service worker può eliminare soltanto le vecchie Cache Storage della shell statica. Non deve cancellare IndexedDB né gli eventi `pending_attendance_events`.
