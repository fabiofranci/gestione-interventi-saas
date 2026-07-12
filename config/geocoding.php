<?php

return [
    'provider' => 'nominatim',
    'nominatim' => [
        'base_url' => 'https://nominatim.openstreetmap.org',
        'user_agent' => 'GestioneInterventi/1.0 (demo.gestione-interventi.it)',
        'timeout' => 8,
        'cache_seconds' => 86400 * 30,
    ],
];
