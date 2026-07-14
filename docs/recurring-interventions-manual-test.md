# Verifica manuale interventi ricorrenti

## Creazione e anteprima

1. Accedere al pannello tenant e aprire **Interventi > Interventi ricorrenti**.
2. Creare una serie scegliendo cliente, cantiere, data iniziale, orari e almeno un giorno della settimana.
3. Selezionare **Ogni 2 settimane** e verificare il riepilogo leggibile e le prossime 10 date.
4. Assegnare un caposquadra e uno o più membri attivi; verificare che il caposquadra sia incluso automaticamente.
5. Salvare e verificare che nessun intervento venga generato dal semplice caricamento della pagina o del calendario.

## Generazione e idempotenza

1. Usare **Genera interventi ora** e annotare creati, già esistenti, ignorati ed errori.
2. Ripetere subito l'azione: il numero dei creati deve essere zero e le date devono risultare già esistenti.
3. Aprire calendario, elenco interventi e PWA operatore: ogni occorrenza deve apparire come un normale intervento con la propria squadra.
4. Verificare nel calendario il simbolo ricorrente e nel tooltip nome e frequenza della serie.

## Eccezione e sostituzione

1. Aprire una singola occorrenza e modificare titolo, orario, cantiere o squadra.
2. Salvare un motivo eccezione e verificare badge/indicatore **Eccezione** nel calendario.
3. Dalla stessa occorrenza usare **Sostituisci operatore**, selezionare assente, sostituto attivo e motivo.
4. Verificare che ruolo e leadership siano mantenuti e che le occorrenze successive conservino la squadra predefinita originale.
5. Modificare la serie e usare **Aggiorna occorrenze future non modificate**: l'eccezione non deve essere sovrascritta.

## Sospensione e annullamento

1. Usare **Disattiva serie**: gli interventi già generati devono rimanere invariati e non devono essere create nuove occorrenze.
2. Usare **Annulla occorrenze future non modificate** e confermare l'avviso forte.
3. Verificare che siano impostate su `cancelled` soltanto occorrenze future non completate e non eccezione, senza eliminazioni fisiche.
4. Riattivare la serie e generare nuovamente: le date già presenti, incluse quelle annullate, non devono essere duplicate.

## Comando e scheduler Laravel

Simulazione per un tenant:

```bash
php artisan tenant:generate-recurring-interventions modo-service-demo --until=2026-12-31 --dry-run
```

Generazione per tutti i tenant attivi:

```bash
php artisan tenant:generate-recurring-interventions
```

Se in futuro si autorizza l'esecuzione pianificata, la configurazione applicativa equivalente da aggiungere a `routes/console.php` è:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('tenant:generate-recurring-interventions')->dailyAt('02:00')->withoutOverlapping();
```

Questa riga non è stata attivata e non è stato modificato il cron o altro componente di sistema.
