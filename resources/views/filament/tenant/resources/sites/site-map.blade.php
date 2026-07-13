@php($site = $getRecord())
@if($site)
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <div data-site-map data-state-path="{{ $getStatePath() }}" data-latitude="{{ $mapLatitude }}" data-longitude="{{ $mapLongitude }}" data-radius="{{ $mapRadius }}" data-display-name="{{ $site->geocoding_display_name }}" data-search-url="{{ route('sites.geocoding.search', ['site' => $site]) }}" data-reverse-url="{{ route('sites.geocoding.reverse', ['site' => $site]) }}" data-update-url="{{ route('sites.coordinates.update', ['site' => $site]) }}">
        @if($site->geocoded_at && !$site->coordinates_verified_at)<div class="mb-3 rounded-lg bg-warning-50 p-3">Le coordinate non sono verificate o l’indirizzo è stato modificato: mantienile oppure ricalcolale.</div>@endif
        <div class="mb-3 text-sm"><strong>Indirizzo amministrativo:</strong> {{ $site->full_address }}<br><strong>Indirizzo OSM rilevato:</strong> <span data-detected>{{ $site->geocoding_display_name ?: 'Non disponibile' }}</span><br><strong>Coordinate:</strong> <span data-coordinates>{{ $mapLatitude !== null && $mapLongitude !== null && $mapLatitude !== '' && $mapLongitude !== '' ? $mapLatitude.', '.$mapLongitude : 'Non impostate' }}</span><br><strong>Fonte:</strong> {{ $site->coordinates_source ?: 'Non indicata' }} · <strong>Ultimo calcolo:</strong> {{ $site->geocoded_at?->format('d/m/Y H:i') ?: 'Mai' }} · <strong>Verifica:</strong> {{ $site->coordinates_verified_at ? 'Verificata' : 'Non verificata' }}</div>
        <div data-map class="site-map-canvas"></div>
        <div class="site-map-actions"><button type="button" data-search>{{ $site->geocoded_at ? 'Ricalcola dall’indirizzo' : 'Calcola dall’indirizzo' }}</button><button type="button" data-current>Usa posizione dispositivo</button><button type="button" data-reverse>Rileva indirizzo del marker</button><button type="button" data-save>Salva posizione marker</button><button type="button" data-verify>Verifica posizione</button><button type="button" data-use-address hidden>Usa questo indirizzo nei campi</button><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $site->latitude }}&mlon={{ $site->longitude }}#map=18/{{ $site->latitude }}/{{ $site->longitude }}">Apri su OpenStreetMap</a></div>
        <p data-status class="text-sm text-gray-600">Sposta il marker o fai click sulla mappa; il reverse geocoding avviene solo su comando.</p><div data-results></div>
    </div>
@else
    <p class="text-sm text-gray-500">Salva prima il cantiere per usare geocodifica e mappa.</p>
@endif
