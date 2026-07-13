# Test manuale calendario interventi

URL tenant demo: `/t/modo-service-demo/admin/calendario`.

1. Verificare le viste Mese, Settimana, Giorno ed Elenco, i pulsanti precedente, successivo e Oggi e il formato italiano a 24 ore.
2. Applicare singolarmente e insieme i filtri operatore, cantiere, cliente e stato; cambiare data e vista, quindi azzerare i filtri.
3. Selezionare uno spazio vuoto e verificare la pagina di creazione con inizio e fine precompilati, senza salvataggio automatico.
4. Aprire un evento; su desktop verificare click e Ctrl/Cmd-click, su mobile il dettaglio al tap e il pulsante “Apri intervento”.
5. Spostare e ridimensionare un intervento programmato, confermare e verificare il refetch; annullare una conferma e verificare il ripristino.
6. Creare una sovrapposizione di squadra, verificare il bordo rosso e la seconda conferma con elenco dei conflitti.
7. Verificare che interventi completati e annullati non siano trascinabili o ridimensionabili.
8. Ripetere a larghezza mobile e tablet controllando assenza di overflow e vista iniziale Elenco su mobile.
9. Passare tra tema chiaro e scuro e controllare bordi, oggi, eventi, tooltip e focus.
10. Navigare fuori e dentro la pagina con la navigazione Filament, anche avanti/indietro, verificando un solo calendario e nessun listener duplicato.
