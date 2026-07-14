@extends('operator.layout')
@section('title', 'Accesso operatore')
@section('bodyClass', 'auth-screen')
@section('hideAppChrome', '1')
@section('fieldErrors', '1')
@section('content')
<div class="auth-brand">
    <img src="/images/brand/logo.svg" width="330" height="64" alt="Gestione Interventi">
    <p>{{ app(\App\Services\TenantManager::class)->current()?->name }}</p>
</div>
<div class="card auth-card">
    <p class="eyebrow">Area riservata</p>
    <h1>Accesso operatore</h1>
    <p class="auth-card__tenant">Accedi per vedere gli interventi assegnati.</p>
    @if(session('success'))<div class="alert ok" role="status">{{ session('success') }}</div>@endif
    <form method="post" data-login-form>
        @csrf
        <input type="hidden" name="device_token" data-device-token>
        <label for="operator-email">Email</label>
        <input id="operator-email" class="field" type="email" inputmode="email" name="email" value="{{ old('email') }}" required autocomplete="username" aria-describedby="email-error">
        @error('email')<span id="email-error" class="field-error" role="alert">{{ $message }}</span>@enderror
        <label for="operator-password">Password</label>
        <input id="operator-password" class="field" type="password" name="password" required autocomplete="current-password" aria-describedby="password-error">
        @error('password')<span id="password-error" class="field-error" role="alert">{{ $message }}</span>@enderror
        <label class="check-row"><input type="checkbox" name="remember" value="1"> <span>Ricordami su questo dispositivo</span></label>
        <button class="btn" type="submit" data-login-submit>Accedi online</button>
    </form>
    <p class="muted">Il primo accesso della giornata richiede una connessione internet.</p>
</div>
@endsection
@push('scripts')
<script>
addEventListener('DOMContentLoaded', () => {
    document.querySelector('[data-device-token]').value = window.GIOffline.deviceToken();
    document.querySelector('[data-login-form]').addEventListener('submit', () => {
        const button = document.querySelector('[data-login-submit]');
        button.disabled = true;
        button.textContent = 'Accesso in corso…';
    });
});
</script>
@endpush
