@extends('operator.layout')
@section('title', $intervention->title.' · Gestione Interventi')
@section('content')
<header class="page-intro">
    <p class="eyebrow">Dettaglio intervento</p>
    <h1>{{ $intervention->title }}</h1>
</header>

<section class="card card--primary">
    <span class="badge">{{ $intervention->status->label() }}</span>
    <h2>{{ $intervention->site->client->company_name }}</h2>
    <p><strong>{{ $intervention->site->name }}</strong><br><span class="muted">{{ $intervention->site->full_address }}</span></p>
    <div class="intervention-meta">
        <div class="meta-box"><small>Orario previsto</small><strong>{{ $intervention->scheduled_start->format('d/m H:i') }}–{{ $intervention->scheduled_end->format('H:i') }}</strong></div>
        <div class="meta-box"><small>Squadra</small><strong>{{ $intervention->team_summary }}</strong></div>
    </div>
    <p><strong>Componenti e ruoli</strong><br><span class="muted">{{ $intervention->teamOperators->map(fn ($member) => $member->name.' ('.$member->pivot->role.')')->implode(', ') }}</span></p>
    @if($lastActual)
        <p><strong>Ultima presenza</strong><br>{{ $lastActual->started_at->format('d/m H:i') }}–{{ $lastActual->ended_at->format('H:i') }} · {{ sprintf('%02d:%02d:%02d', intdiv($lastActual->duration_seconds, 3600), intdiv($lastActual->duration_seconds % 3600, 60), $lastActual->duration_seconds % 60) }}</p>
    @endif
    @if($intervention->notes)<p><strong>Note intervento</strong><br>{{ $intervention->notes }}</p>@endif
    <a class="btn alt" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($intervention->site->full_address) }}">Apri navigazione</a>
</section>

@if($intervention->site->operational_notes || $intervention->site->access_instructions || $intervention->site->opening_hours || $intervention->site->access_contact_name || $intervention->site->keys_required || $intervention->site->hazards_notes)
    <section class="card">
        <h2>Informazioni operative</h2>
        <div class="operational-list">
            @if($intervention->site->hazards_notes)<div class="operational-item operational-item--danger"><strong>Rischi e avvertenze</strong><br>{{ $intervention->site->hazards_notes }}</div>@endif
            @if($intervention->site->access_instructions)<div class="operational-item"><strong>Istruzioni di accesso</strong><br>{{ $intervention->site->access_instructions }}</div>@endif
            @if($intervention->site->keys_required)<div class="operational-item"><strong>Chiavi richieste</strong><br>{{ $intervention->site->keys_instructions ?: 'Verifica la disponibilità delle chiavi prima di iniziare.' }}</div>@endif
            @if($intervention->site->opening_hours)<div class="operational-item"><strong>Orari di accesso</strong><br>{{ $intervention->site->opening_hours }}</div>@endif
            @if($intervention->site->access_contact_name)<div class="operational-item"><strong>Referente</strong><br>{{ $intervention->site->access_contact_name }} @if($intervention->site->access_contact_phone)· <a href="tel:{{ $intervention->site->access_contact_phone }}">{{ $intervention->site->access_contact_phone }}</a>@endif</div>@endif
            @if($intervention->site->operational_notes)<div class="operational-item"><strong>Note del cantiere</strong><br>{{ $intervention->site->operational_notes }}</div>@endif
        </div>
    </section>
@endif

@if($intervention->site->attachments->isNotEmpty())
    <section class="card">
        <h2>Allegati operativi</h2>
        <div class="operational-list">
            @foreach($intervention->site->attachments as $attachment)
                <div class="operational-item"><strong>{{ $attachment->title }}</strong><br><span class="muted">{{ \App\Support\AttachmentCategories::label($attachment->category) }} · {{ \Illuminate\Support\Number::fileSize($attachment->size_bytes) }}</span><br><a href="{{ route('attachments.download', ['attachment' => $attachment]) }}">Scarica online</a></div>
            @endforeach
        </div>
        <p class="muted">I file non vengono salvati automaticamente per l'uso offline.</p>
    </section>
@endif

<a class="btn ghost" href="{{ route('operator.home') }}#active-interventions">Torna agli interventi</a>
@endsection
