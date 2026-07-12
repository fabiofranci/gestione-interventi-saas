<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-2">
        @foreach ($this->checklist() as $item)
            <div class="flex items-center justify-between rounded-xl border p-4 {{ $item['complete'] ? 'border-success-300 bg-success-50' : 'border-danger-300 bg-danger-50' }}">
                <div class="flex items-center gap-3">
                    <span class="text-2xl">{{ $item['complete'] ? '✓' : '✕' }}</span>
                    <span class="font-medium">{{ $item['label'] }}</span>
                </div>
                <a class="text-primary-600 font-semibold" href="{{ $item['url'] }}">{{ $item['complete'] ? 'Verifica' : 'Configura' }}</a>
            </div>
        @endforeach
    </div>
    <p class="text-sm text-gray-500">La checklist non crea dati automaticamente. Ogni configurazione richiede una conferma esplicita dell’amministratore.</p>
</x-filament-panels::page>
