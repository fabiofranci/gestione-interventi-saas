<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeocodingService
{
    public function search(array $address): array
    {
        $params = array_filter([
            'street' => trim((string) ($address['street'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')),
            'postalcode' => trim((string) ($address['postalcode'] ?? '')),
            'state' => trim((string) ($address['state'] ?? '')),
            'country' => trim((string) ($address['country'] ?? 'Italia')),
            'countrycodes' => 'it', 'format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'it', 'limit' => 5,
        ]);
        if (blank($params['street'] ?? null) && blank($params['city'] ?? null)) {
            throw new RuntimeException('Indirizzo insufficiente per la ricerca.');
        }

        return $this->request('/search', $params);
    }

    public function reverse(float $latitude, float $longitude): ?array
    {
        $results = $this->request('/reverse', ['lat' => $latitude, 'lon' => $longitude, 'format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'it']);

        return $results[0] ?? null;
    }

    private function request(string $path, array $params): array
    {
        if (config('geocoding.provider') !== 'nominatim') {
            throw new RuntimeException('Provider di geocodifica non supportato.');
        }
        ksort($params);
        $key = 'geocoding:'.hash('sha256', $path.'|'.http_build_query($params));

        return Cache::remember($key, config('geocoding.nominatim.cache_seconds'), function () use ($path, $params): array {
            return Cache::lock('geocoding:nominatim:request', 10)->block(10, function () use ($path, $params): array {
                $last = (float) Cache::get('geocoding:nominatim:last_request', 0);
                $wait = 1 - (microtime(true) - $last);
                if ($wait > 0) {
                    usleep((int) ($wait * 1_000_000));
                }
                try {
                    $response = Http::acceptJson()->withUserAgent(config('geocoding.nominatim.user_agent'))->timeout(config('geocoding.nominatim.timeout'))->get(rtrim(config('geocoding.nominatim.base_url'), '/').$path, $params);
                    if (! $response->successful()) {
                        throw new RuntimeException('Servizio di geocodifica temporaneamente non disponibile.');
                    }
                    $json = $response->json();
                    if ($path === '/reverse') {
                        $json = $json ? [$json] : [];
                    }

                    return collect($json)->take(5)->map(fn (array $item): array => $this->normalize($item))->all();
                } catch (ConnectionException $exception) {
                    throw new RuntimeException('Impossibile contattare il servizio di geocodifica.', previous: $exception);
                } finally {
                    Cache::put('geocoding:nominatim:last_request', microtime(true), 60);
                }
            });
        });
    }

    private function normalize(array $item): array
    {
        return ['latitude' => (float) $item['lat'], 'longitude' => (float) $item['lon'], 'display_name' => (string) ($item['display_name'] ?? ''), 'place_id' => $item['place_id'] ?? null, 'osm_type' => $item['osm_type'] ?? null, 'osm_id' => $item['osm_id'] ?? null, 'importance' => isset($item['importance']) ? (float) $item['importance'] : null, 'address' => (array) ($item['address'] ?? [])];
    }
}
