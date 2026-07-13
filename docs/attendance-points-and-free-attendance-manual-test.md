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

1. Accedere online alla PWA operatore e sincronizzare i dati.
2. Nella scheda **Timbratura libera** selezionare un intervento assegnato.
3. Verificare cliente, cantiere, orario, stato personale e azione proposta.
4. Premere il pulsante di inizio o termine, autorizzare il GPS e verificare distanza e precisione nella conferma.
5. Se la posizione è anomala, inserire una motivazione e confermare.
6. Nel registro amministrativo verificare metodo **Libera**, origine **Online**, motivazione, GPS, distanza e warning.

## Timbratura libera offline

1. Dopo una sincronizzazione valida, disattivare la connettività.
2. Ripetere la timbratura libera e verificare la presenza dell'evento nella coda offline.
3. Ripristinare la connettività e sincronizzare.
4. Verificare che l'evento sparisca dalla coda e compaia una sola volta nel registro con origine **Offline** e senza punto o scansione associati.
