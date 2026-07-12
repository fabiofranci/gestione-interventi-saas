<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\GeocodingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteGeocodingController extends Controller
{
    public function search(Request $request, string $tenant, string $site, GeocodingService $geocoding): JsonResponse
    {
        $record = $this->site($request, $site);
        try {
            return response()->json(['results' => $geocoding->search(['street' => $record->address, 'city' => $record->city, 'postalcode' => $record->postal_code, 'state' => $record->province, 'country' => 'Italia'])]);
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function reverse(Request $request, string $tenant, string $site, GeocodingService $geocoding): JsonResponse
    {
        $this->site($request, $site);
        $data = $request->validate(['latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180']]);
        try {
            return response()->json(['result' => $geocoding->reverse((float) $data['latitude'], (float) $data['longitude'])]);
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function update(Request $request, string $tenant, string $site): JsonResponse
    {
        $record = $this->site($request, $site);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'], 'longitude' => ['required', 'numeric', 'between:-180,180'],
            'source' => ['required', 'in:manual,address_geocoding,device_location,map_marker'], 'display_name' => ['nullable', 'string', 'max:2000'],
            'verify' => ['sometimes', 'boolean'], 'use_detected_address' => ['sometimes', 'boolean'], 'address_components' => ['nullable', 'array'],
        ]);
        $updates = ['latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'coordinates_source' => $data['source'], 'geocoding_display_name' => $data['display_name'] ?? null];
        if ($data['source'] === 'address_geocoding') {
            $updates['geocoded_at'] = now();
            $updates['geocoding_provider'] = 'nominatim';
        }
        if ($data['verify'] ?? false) {
            $updates['coordinates_verified_at'] = now();
            $updates['coordinates_verified_by'] = $request->user('tenant_web')->id;
        }
        if ($data['use_detected_address'] ?? false) {
            $address = $data['address_components'] ?? [];
            $updates += ['address' => trim(($address['road'] ?? $record->address).' '.($address['house_number'] ?? '')), 'city' => $address['city'] ?? $address['town'] ?? $address['village'] ?? $record->city, 'postal_code' => $address['postcode'] ?? $record->postal_code, 'province' => substr((string) ($address['ISO3166-2-lvl6'] ?? $record->province), -2)];
        }
        $record->update($updates);

        return response()->json(['message' => 'Posizione aggiornata.', 'site' => $record->fresh()]);
    }

    private function site(Request $request, string $id): Site
    {
        abort_unless($request->user('tenant_web')?->is_admin, 403);

        return Site::query()->findOrFail($id);
    }
}
