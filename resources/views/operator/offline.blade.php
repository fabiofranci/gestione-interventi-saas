@extends('operator.layout')
@section('title', 'Connessione assente')
@section('bodyClass', 'auth-screen')
@section('hideAppChrome', '1')
@section('content')
<div class="auth-brand"><img class="offline-brand" src="/images/brand/logo.svg" width="330" height="64" alt="Gestione Interventi"></div>
<div class="card auth-card">
    <p class="eyebrow">Modalità offline</p>
    <h1>Connessione assente</h1>
    <p>I dati già sincronizzati e le timbrature accodate restano sul dispositivo. Riapri la schermata Oggi quando torna la connessione.</p>
    <button class="btn" type="button" onclick="location.reload()">Riprova</button>
</div>
@endsection
