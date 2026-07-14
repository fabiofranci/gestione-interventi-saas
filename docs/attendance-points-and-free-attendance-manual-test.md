# Verifica manuale punti di timbratura e timbratura libera

## Punto mai utilizzato

1. Nel pannello tenant aprire un cantiere e la sezione **Punti di timbratura**.
2. Creare un nuovo punto senza effettuare scansioni o timbrature.
3. Usare **Elimina** e confermare.
4. Verificare la notifica **Punto eliminato definitivamente** e l'assenza del punto dall'elenco.

## Punto già utilizzato

1. Selezionare un punto presente nello storico scansioni o timbrature.
2. Usare **Elimina** e confermare.
3. Verificare la notifica che informa della disattivazione per preservare lo storico.
4. Verificare il badge **Inattivo**, l'assenza del punto nella PWA e la permanenza dei riferimenti nei registri.
5. Usare **Riattiva** e verificare la notifica **Punto riattivato**.

## Timbratura libera online

1. Accedere online alla PWA operatore e attendere la sincronizzazione automatica dei dati.
2. Verificare che, in assenza di eventi locali, non siano mostrate schede tecniche su IndexedDB o sincronizzazione.
3. Senza selezionare un intervento, premere il pulsante e verificare il messaggio che richiede la selezione senza inviare timbrature.
4. Selezionare un intervento assegnato e verificare che il pulsante diventi **Inizia con timbratura libera** oppure **Termina con timbratura libera**.
5. Verificare cliente, cantiere, orario, stato personale e azione proposta.
6. Premere il pulsante, autorizzare il GPS e verificare distanza e precisione nella conferma.
7. Se la posizione è anomala, inserire una motivazione e confermare.
8. Verificare il messaggio di successo vicino alla form e l'aggiornamento immediato dello stato dell'intervento a **In corso** dopo l'inizio.
9. Registrare l'uscita: con un solo operatore lo stato complessivo deve diventare **Completato**; con una squadra deve rimanere **In corso** finché tutti gli operatori assegnati non hanno terminato.
10. Nel registro amministrativo verificare metodo **Libera**, origine **Online**, motivazione, GPS, distanza e warning.

## Timbratura libera offline

1. Dopo una sincronizzazione valida, disattivare la connettività.
2. Ripetere la timbratura libera e verificare la presenza dell'evento nella coda offline.
3. Verificare che compaia la scheda **Timbrature da sincronizzare** e che l'orario sia leggibile nel fuso locale del dispositivo, senza suffissi UTC tecnici.
4. Ripristinare la connettività e usare **Sincronizza ora**.
5. Verificare che l'evento sparisca dalla coda e compaia una sola volta nel registro con origine **Offline** e senza punto o scansione associati.

## Targhetta A5

1. Nel pannello tenant aprire **Punti di timbratura** e usare **Stampa etichetta**.
2. Verificare in alto marchio, nome del cantiere, indirizzo completo e nome del punto.
3. Verificare QR e riquadro NFC quando NFC è attivo.
4. Controllare che l'istruzione per aprire la PWA resti su una sola riga e che il token completo non sia stampato come testo.
5. Uscire dal pannello, effettuare nuovamente il login e ristampare la targhetta anche da una nuova sessione/browser.
6. Verificare che il QR sia identico e che la ristampa non aggiorni la data di generazione.
7. Usare **Rigenera QR**, confermare l'avviso che il codice precedente smetterà immediatamente di funzionare e verificare che il nuovo QR sia diverso.
8. Per un punto legacy con il solo hash, verificare il badge **Da rigenerare** e il messaggio italiano che richiede la rigenerazione esplicita, senza generazione automatica.

Le credenziali ristampabili sono cifrate con `APP_KEY`. Una sostituzione della chiave rende il ciphertext esistente illeggibile e richiede la rigenerazione esplicita; hash e storico operativo restano conservati.
