<?php

use Illuminate\Support\Facades\Cache;
use Stevebauman\Location\Facades\Location;

if (! function_exists('getDistanceBetweenTwoPoints')) {
    function getDistanceBetweenTwoPoints($latitude1, $longitude1, $latitude2, $longitude2): float
    {
        $earth_radius = 6371;
        $dLat         = deg2rad($latitude2 - $latitude1);
        $dLon         = deg2rad($longitude2 - $longitude1);
        $a            = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($latitude1)) * cos(deg2rad($latitude2)) * sin($dLon / 2) * sin($dLon / 2);
        $c            = 2              * asin(sqrt($a));

        return $earth_radius * $c;
    }
}

if (! function_exists('resolveCoords')) {
    /**
     * Hierarchical coordinate resolution.
     * Why: Centralized logic + safe normalization.
     */
    function resolveCoords($lat = null, $lng = null): array
    {
        # 1) Explicit args
        if (is_numeric($lat) && is_numeric($lng)) {
            return [(float) $lat, (float) $lng];
        }

        # 2) From request payload/query
        $rLat = request()->input('lat');
        $rLng = request()->input('lng');
        if (is_numeric($rLat) && is_numeric($rLng)) {
            return [(float) $rLat, (float) $rLng];
        }

        # 3) From authenticated user's profile (adjust column names if needed)
        $user = auth()->user();
        if ($user && isset($user->lat, $user->lng) && is_numeric($user->lat) && is_numeric($user->lng)) {
            return [(float) $user->lat, (float) $user->lng];
        }

        # 4) From IP GeoIP (stevebauman/location); cached per IP
        $ip = request()->ip();
        if ($ip) {
            $cacheKey = "geoip:{$ip}";
            $loc      = Cache::remember($cacheKey, now()->addHours(6), function () use ($ip) {
                try {
                    # stevebauman/location alternative:
                    if (class_exists(Location::class)) {
                        $record = Location::get($ip);
                        if ($record && is_numeric($record->latitude) && is_numeric($record->longitude)) {
                            return ['lat' => (float) $record->latitude, 'lng' => (float) $record->longitude];
                        }
                    }
                } catch (Throwable $e) {
                    log_activity('GeoIP Error', "Failed to get location for IP {$ip}: ".$e->getMessage(), 'error');
                }

                return null;
            });

            if (is_array($loc) && isset($loc['lat'], $loc['lng'])) {
                return [(float) $loc['lat'], (float) $loc['lng']];
            }
        }

        # 5) No reliable coords found
        return [null, null];
    }
}
