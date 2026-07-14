@extends('operator.layout')
@section('title', 'Connessione assente')
@section('bodyClass', 'auth-screen')
@section('hideAppChrome', '1')
@section('content')
<div class="auth-brand"><img class="offline-brand" src="/images/brand/logo.svg" width="330" height="64" alt="Gestione Interventi"></div>
<div class="card auth-card">
    <p class="eyebrow">Modalità offline</p>
    <h1>Connessione assente</h1>
    <p>I dati già sincronizzati e le timbrature accodate restano sul dispositivo. Puoi consultare qui le informazioni operative già autorizzate.</p>
    <div id="offline-overview" class="offline-overview" aria-live="polite">
        <p id="offline-profile" class="muted">Lettura dei dati disponibili…</p>
        <p id="offline-metadata" class="muted"></p>
        <ul id="offline-interventions"></ul>
    </div>
    <button class="btn" type="button" onclick="location.reload()">Riprova</button>
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', async () => {
    const profile = document.getElementById('offline-profile');
    const metadata = document.getElementById('offline-metadata');
    const list = document.getElementById('offline-interventions');
    const format = value => {
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat('it-IT', { dateStyle: 'short', timeStyle: 'short' }).format(date);
    };

    try {
        const data = await window.GIOffline.offlineOverview();
        if (!data.available) {
            profile.textContent = 'Nessun dato operativo disponibile su questo dispositivo.';
            return;
        }

        profile.textContent = [data.profile?.name, data.profile?.tenant].filter(Boolean).join(' · ');
        metadata.textContent = `${data.expired ? 'Autorizzazione scaduta' : 'Dati offline autorizzati'}${data.synced_at ? ` · aggiornati ${format(data.synced_at)}` : ''} · ${data.pending_count} timbrature da sincronizzare`;

        data.interventions.forEach(intervention => {
            const item = document.createElement('li');
            const title = document.createElement('strong');
            const details = document.createElement('span');
            title.textContent = intervention.title || 'Intervento';
            details.className = 'muted';
            details.textContent = [intervention.site_name, intervention.site_address, format(intervention.scheduled_start)].filter(Boolean).join(' · ');
            item.append(title, document.createElement('br'), details);
            list.append(item);
        });

        if (!data.interventions.length) {
            const item = document.createElement('li');
            item.textContent = 'Nessun intervento disponibile offline.';
            list.append(item);
        }
    } catch {
        profile.textContent = 'I dati offline non sono leggibili. Riprova quando torna la connessione.';
    }
});
</script>
@endpush
