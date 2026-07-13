@vite('resources/js/intervention-calendar.js')

<x-filament-panels::page>
    <section
        class="gi-calendar-shell"
        data-intervention-calendar
        data-calendar-config='@json($calendarConfig)'
        aria-labelledby="calendar-heading"
    >
        <header class="gi-calendar-heading">
            <div>
                <h2 id="calendar-heading">Calendario interventi</h2>
                <p>Consulta, filtra e riprogramma gli interventi della squadra.</p>
            </div>
            <span class="gi-filter-indicator" data-filter-indicator hidden>Filtri attivi</span>
        </header>

        <div class="gi-calendar-filters" aria-label="Filtri calendario">
            @foreach ([
                'operator_id' => 'Operatore',
                'site_id' => 'Cantiere',
                'client_id' => 'Cliente',
                'status' => 'Stato',
            ] as $name => $label)
                <label>
                    <span>{{ $label }}</span>
                    <select data-calendar-filter="{{ $name }}">
                        <option value="">Tutti</option>
                        @foreach ($calendarConfig['filters'][match ($name) {
                            'operator_id' => 'operators',
                            'site_id' => 'sites',
                            'client_id' => 'clients',
                            default => 'statuses',
                        }] as $option)
                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <button type="button" class="gi-reset-filters" data-reset-calendar-filters>Azzera filtri</button>
        </div>

        <div class="gi-calendar-legend" aria-label="Legenda stati">
            @foreach ($calendarConfig['legend'] as $item)
                <span><i style="--legend-color: {{ $item['color'] }}"></i>{{ $item['label'] }}</span>
            @endforeach
            <span><i class="is-overlap"></i>Sovrapposizione</span>
        </div>

        <div class="gi-calendar-feedback" aria-live="polite">
            <span data-calendar-loading hidden>Caricamento interventi…</span>
            <span data-calendar-message hidden></span>
            <span data-calendar-error hidden></span>
            <span data-calendar-empty hidden>Nessun intervento nell’intervallo selezionato.</span>
        </div>

        <div class="gi-calendar" data-calendar-container></div>
        <div class="gi-calendar-popover" data-calendar-popover hidden role="dialog" aria-label="Dettaglio intervento"></div>
    </section>
</x-filament-panels::page>
