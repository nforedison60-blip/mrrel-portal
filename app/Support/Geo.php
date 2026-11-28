<?php

namespace App\Support;

use App\Models\Provider;
use App\Models\ServiceRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Location helpers: turns an address into coordinates and decides which providers can see which requests.
 * Address search uses OpenStreetMap's Nominatim service (free, South Africa only).
 */
class Geo
{
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    // "Claremont, Cape Town" -> ['lat' => -33.98, 'lng' => 18.46], or null if it cannot be found
    public static function geocode(string $address): ?array
    {
        $address = trim($address);
        if ($address === '') {
            return null;
        }

        $key = 'geo:' . md5(mb_strtolower($address));
        if ($hit = Cache::get($key)) {
            return $hit;
        }

        try {
            $response = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'MrRel/1.0 (' . (config('mail.from.address') ?: 'support@mrrel.co.za') . ')'])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $address,
                    'format' => 'json',
                    'limit' => 1,
                    'countrycodes' => 'za',
                ]);

            $first = $response->successful() ? ($response->json()[0] ?? null) : null;
            if (!$first || !isset($first['lat'], $first['lon'])) {
                return null;
            }
            $found = ['lat' => round((float) $first['lat'], 7), 'lng' => round((float) $first['lon'], 7)];
            Cache::put($key, $found, now()->addDays(30));
            return $found;
        } catch (\Throwable $e) {
            Log::warning('Geocoding failed: ' . $e->getMessage());
            return null;
        }
    }

    public static function hasLocation(?Provider $provider): bool
    {
        return $provider && $provider->base_lat !== null && $provider->base_lng !== null;
    }

    public static function radiusOf(Provider $provider): int
    {
        return max(1, (int) ($provider->service_radius_km ?: 50));
    }

    // Every open request, newest first. Movers are no longer limited to an area.
    public static function openRequestsFor(?Provider $provider, array $excludeIds = []): Collection
    {
        return ServiceRequest::where('status', 'Active')
            ->when($excludeIds, fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->latest()->get();
    }

    // Any verified mover can quote on any open request
    public static function requestInArea(?Provider $provider, ServiceRequest $request): bool
    {
        return true;
    }

    // Every verified mover (the arguments are kept so older calls still work)
    public static function providersCovering(float $lat = 0, float $lng = 0): Collection
    {
        return Provider::where('verification_status', 'Verified')->get();
    }

}
