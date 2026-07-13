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
3. Nella scheda **Timbratura libera** selezionare un intervento assegnato.
4. Verificare cliente, cantiere, orario, stato personale e azione proposta.
5. Premere il pulsante di inizio o termine, autorizzare il GPS e verificare distanza e precisione nella conferma.
6. Se la posizione è anomala, inserire una motivazione e confermare.
7. Nel registro amministrativo verificare metodo **Libera**, origine **Online**, motivazione, GPS, distanza e warning.

## Timbratura libera offline

1. Dopo una sincronizzazione valida, disattivare la connettività.
2. Ripetere la timbratura libera e verificare la presenza dell'evento nella coda offline.
3. Verificare che compaia la scheda **Timbrature da sincronizzare** e che l'orario sia leggibile nel fuso locale del dispositivo, senza suffissi UTC tecnici.
4. Ripristinare la connettività e usare **Sincronizza ora**.
5. Verificare che l'evento sparisca dalla coda e compaia una sola volta nel registro con origine **Offline** e senza punto o scansione associati.

## Targhetta A5

1. Nel pannello tenant aprire **Punti di timbratura** e usare **Stampa targhetta**.
2. Verificare in alto marchio, nome del cantiere, indirizzo completo e nome del punto.
3. Verificare QR e riquadro NFC quando NFC è attivo.
4. Controllare che l'istruzione per aprire la PWA resti su una sola riga e che il token completo non sia stampato come testo.
