<section id="install-app" class="card install-card" aria-labelledby="install-app-title">
    <p class="eyebrow">Accesso rapido</p>
    <h2 id="install-app-title">Installa app</h2>
    <p class="muted">Aggiungi Gestione Interventi al dispositivo per aprire direttamente l’area operatore di {{ $installTenantName }}.</p>
    <button id="pwa-install-button" class="btn" type="button" hidden>Installa su questo dispositivo</button>

    <div id="ios-install-guide" class="install-guide" hidden>
        <h3>Installazione su iPhone o iPad</h3>
        <ol>
            <li>Apri questa pagina in Safari.</li>
            <li>Tocca il pulsante <strong>Condividi</strong>.</li>
            <li>Scegli <strong>Aggiungi alla schermata Home</strong> e conferma.</li>
        </ol>
    </div>

    <details class="pwa-status">
        <summary>Stato installazione e aggiornamenti</summary>
        <dl class="pwa-status__grid">
            <div><dt>Browser</dt><dd id="pwa-browser-status">Verifica…</dd></div>
            <div><dt>Installazione</dt><dd id="pwa-install-status">Verifica…</dd></div>
            <div><dt>Service worker</dt><dd id="pwa-worker-status">Verifica…</dd></div>
            <div><dt>Modalità app</dt><dd id="pwa-standalone-status">Verifica…</dd></div>
            <div><dt>Versione</dt><dd id="pwa-version-status">Verifica…</dd></div>
            <div><dt>Ultimo aggiornamento</dt><dd id="pwa-updated-status">Verifica…</dd></div>
            <div><dt>Spazio locale</dt><dd id="pwa-storage-status">Verifica…</dd></div>
        </dl>
    </details>
</section>
