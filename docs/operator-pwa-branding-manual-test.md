# Verifica manuale installazione e aggiornamento PWA operatore

La PWA usa soltanto asset locali in `public/images/brand`. Il manifest è disponibile in `/t/{tenant}/operatore/manifest.webmanifest`; nome, identità, percorso iniziale, scope e cache sono specifici del tenant. Lo scope non comprende il pannello tenant o quello centrale.

## Preparazione comune

1. Aprire `/t/{tenant}/operatore/login` in HTTPS e autenticarsi online come operatore attivo.
2. Verificare che nel menu sia presente **Installa app** e che il collegamento porti alla relativa scheda.
3. Espandere **Stato installazione e aggiornamenti**: browser e service worker devono risultare compatibili/attivi, la versione deve essere valorizzata e lo spazio locale leggibile quando supportato.
4. Verificare che nome tenant, logo e icone siano corretti e che non compaia il nome di un altro tenant.

## Android con Chrome

1. Aprire la PWA con Chrome e attendere l'attivazione del service worker.
2. Toccare **Installa su questo dispositivo** quando il browser rende disponibile il prompt. In alternativa usare il menu Chrome **Installa app**.
3. Confermare e avviare l'icona dalla schermata Home.
4. Verificare apertura senza barra del browser, sul percorso `/t/{tenant}/operatore`, con nome e icona corretti.
5. Tornare alla scheda installazione: deve indicare **Installata** e **Modalità app: Attiva**.

## iPhone e iPad con Safari

1. Aprire la PWA in Safari; la guida iOS deve essere visibile e non deve simulare un prompt automatico.
2. Toccare **Condividi**, scegliere **Aggiungi alla schermata Home**, controllare nome e icona e confermare.
3. Avviare dalla Home e verificare modalità standalone, safe area, orientamento verticale e assenza di overflow.
4. Verificare che NFC riporti il fallback compatibile col dispositivo e che scanner QR/timbratura libera restino utilizzabili.

## Desktop Chrome o Edge

1. Aprire la PWA e usare **Installa su questo dispositivo** o l'icona di installazione nella barra indirizzi.
2. Avviare la finestra installata e verificare nome tenant, icona, ridimensionamento e percorso iniziale.
3. Controllare che `/admin` e `/t/{tenant}/admin` si aprano nel browser e non siano controllati dallo scope della PWA.

## Offline e dati locali

1. Con rete attiva attendere la sincronizzazione automatica del dataset operativo.
2. Disattivare la rete e ricaricare una pagina operatore: deve apparire la shell **Connessione assente**.
3. Verificare che mostri soltanto profilo, tenant, interventi già autorizzati, ultimo aggiornamento e numero di timbrature pendenti.
4. Verificare che non mostri credenziali, token o dati appartenenti ad altri tenant.
5. Creare una timbratura offline, riattivare la rete e verificare che resti in IndexedDB finché il server non restituisce un esito.

## Aggiornamento controllato

1. Aumentare la versione PWA in `resources/views/operator/layout.blade.php`, ricostruire gli asset e ricaricare una scheda online senza cancellare i dati del sito.
2. Quando il nuovo worker è installato e in attesa, verificare l'avviso **È disponibile una nuova versione dell'app**.
3. Toccare **Aggiorna**: il worker deve ricevere `SKIP_WAITING`, diventare controller e causare un solo reload.
4. Verificare la nuova versione e l'orario di aggiornamento nella scheda stato.
5. Controllare in DevTools che la vecchia cache dello stesso tenant sia stata rimossa, che le cache di altri tenant siano rimaste e che IndexedDB, incluse le timbrature pending, non sia stato cancellato.

## Regressioni funzionali e responsive

1. Provare NFC, QR e timbratura libera: lettura e geolocalizzazione non devono creare una timbratura senza conferma esplicita.
2. Verificare login, logout, coda offline e sincronizzazione con risposte JSON non memorizzate dal service worker.
3. Controllare il layout a 320, 360, 390 e 430 px e in landscape: niente overflow, pulsanti touch-friendly e navigazione sempre raggiungibile.
4. Installare due tenant sullo stesso dispositivo: ciascuno deve aprire il proprio percorso e avere cache `gi-operator-{tenant}-{versione}` distinta.

Il cambio di versione invalida soltanto la cache statica precedente dello stesso tenant. La Cache Storage non è la sorgente dei dati operativi: quelli autorizzati restano in IndexedDB e seguono le regole di login giornaliero, logout, revoca e sincronizzazione.
