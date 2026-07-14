@php
    $tenantContext = app(\App\Services\TenantManager::class)->current();
    $tenantName = $tenantContext?->name ?? 'Gestione Interventi';
    $operatorUser = $tenantContext ? auth('tenant_web')->user() : null;
    $operatorProfile = $operatorUser?->operator;
    $isAuthenticatedOperator = $operatorProfile?->active === true;
@endphp
<!doctype html>
<html lang="it" data-tenant-slug="{{ $tenantContext?->slug }}" data-pwa-version="2026.07.14.1">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#2563EB">
    @unless(request()->routeIs('offline'))
        <meta name="csrf-token" content="{{ csrf_token() }}">
    @endunless
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ \Illuminate\Support\Str::limit($tenantName, 20, '') }}">
    <link rel="manifest" href="{{ $tenantContext ? route('operator.manifest', ['tenant' => $tenantContext->slug]) : '/manifest.webmanifest' }}">
    <link rel="icon" type="image/svg+xml" href="/images/brand/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/images/brand/favicon-32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/brand/apple-touch-icon.png">
    <title>@yield('title', 'Gestione Interventi')</title>
    @fonts(['instrument-sans'])
    @vite(['resources/css/operator.css', 'resources/js/operator-offline.js', 'resources/js/operator-pwa.js'])
    @stack('head')
</head>
<body class="@yield('bodyClass')">
@if($isAuthenticatedOperator && ! View::hasSection('hideAppChrome'))
    <header class="app-header">
        <div class="app-header__inner">
            <img class="app-header__logo" src="/images/brand/logo-mark.svg" width="46" height="46" alt="Gestione Interventi">
            <div class="app-header__identity">
                <p class="app-header__tenant">{{ $tenantName }}</p>
                <p class="app-header__operator">{{ $operatorProfile->name }}</p>
            </div>
            <span id="header-pending" class="badge badge--pending" hidden aria-live="polite"></span>
            <span id="connection-pill" class="connection-pill" data-state="online"><span class="status-dot" aria-hidden="true"></span><span id="connection-status">Online</span></span>
            <details class="header-menu">
                <summary aria-label="Apri menu"><span aria-hidden="true">☰</span></summary>
                <div class="header-menu__panel">
                    <p><strong>{{ $operatorProfile->name }}</strong><br><span class="muted">{{ $tenantName }}</span></p>
                    <a class="header-menu__link" href="{{ route('operator.home') }}#install-app">Installa app</a>
                    <form id="header-logout" method="post" action="{{ route('operator.logout') }}">@csrf<button class="btn ghost" type="submit">Esci dall’app</button></form>
                </div>
            </details>
        </div>
    </header>
@endif

<main class="app-main">
    <div id="pwa-update-banner" class="update-banner" role="status" aria-live="polite" hidden>
        <span>È disponibile una nuova versione.</span>
        <button id="pwa-update-button" class="btn" type="button">Aggiorna</button>
    </div>
    @if(session('success'))<div class="alert ok" role="status">{{ session('success') }}</div>@endif
    @if($errors->any() && ! View::hasSection('fieldErrors'))<div class="alert" role="alert">{{ $errors->first() }}</div>@endif
    @yield('content')
</main>

@if($isAuthenticatedOperator && ! View::hasSection('hideAppChrome'))
    <nav class="bottom-nav" aria-label="Navigazione principale">
        <div class="bottom-nav__inner">
            <a href="{{ route('operator.home') }}" aria-current="page"><span aria-hidden="true">⌂</span><span>Oggi</span></a>
            <a href="{{ route('operator.home') }}#active-interventions"><span aria-hidden="true">▣</span><span>Interventi</span></a>
            <a href="{{ route('operator.home') }}#attendance-actions"><span aria-hidden="true">◎</span><span>Timbratura</span></a>
            <a href="{{ route('operator.home') }}#offline-queue-card"><span aria-hidden="true">↻</span><span>Coda</span></a>
        </div>
    </nav>
@endif

<script>
const updateGlobalNetworkState = () => {
    const pill = document.querySelector('#connection-pill');
    const status = document.querySelector('#connection-status');
    if (!pill || !status) return;
    const online = navigator.onLine;
    pill.dataset.state = online ? 'online' : 'offline';
    status.textContent = online ? 'Online' : 'Offline';
};
addEventListener('online', updateGlobalNetworkState);
addEventListener('offline', updateGlobalNetworkState);
updateGlobalNetworkState();
</script>
@stack('scripts')
</body>
</html>
