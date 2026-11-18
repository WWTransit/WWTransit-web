<?php

namespace App\Services;

use App\Models\Stop;
use App\Models\StopIdentifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StopRegistry
{
    private const int MATCH_DISTANCE_METERS = 250;

    public function __construct(private StopNameNormalizer $normalizer) {}

    /** @param array{id: string, name: string, country?: ?string, tz?: ?string, lat: float|int|string, lon: float|int|string} $selected */
    public function register(array $selected): Stop
    {
        return Cache::lock('stops:register', 10)->block(3, fn (): Stop => DB::transaction(function () use ($selected): Stop {
            $identifier = StopIdentifier::query()
                ->where('source', 'transitous')
                ->where('external_id', $selected['id'])
                ->first();

            if ($identifier !== null) {
                return $identifier->stop;
            }

            $country = isset($selected['country']) ? strtoupper($selected['country']) : null;
            $name = $this->normalizer->displayName($selected['name'], $country);
            $normalizedName = $this->normalizer->normalize($selected['name'], $country);
            $latitude = (float) $selected['lat'];
            $longitude = (float) $selected['lon'];

            $matches = Stop::query()
                ->where('normalized_name', $normalizedName)
                ->where('country_code', $country)
                ->whereBetween('latitude', [$latitude - 0.003, $latitude + 0.003])
                ->get()
                ->filter(fn (Stop $stop): bool => $stop->normalized_name === $normalizedName
                    && $this->distanceInMeters($stop, $latitude, $longitude) <= self::MATCH_DISTANCE_METERS);

            $stop = $matches->count() === 1 ? $matches->first() : Stop::create([
                'name' => $name,
                'normalized_name' => $normalizedName,
                'country_code' => $country,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]);

            $stop->identifiers()->create([
                'source' => 'transitous',
                'external_id' => $selected['id'],
                'name' => $selected['name'],
                'latitude' => $latitude,
                'longitude' => $longitude,
                'timezone' => $selected['tz'] ?? null,
            ]);

            return $stop;
        }));
    }

    private function distanceInMeters(Stop $stop, float $latitude, float $longitude): float
    {
        $latitudeDifference = deg2rad($latitude - $stop->latitude);
        $longitudeDifference = deg2rad($longitude - $stop->longitude);
        $haversine = sin($latitudeDifference / 2) ** 2
            + cos(deg2rad($stop->latitude)) * cos(deg2rad($latitude)) * sin($longitudeDifference / 2) ** 2;

        return 6_371_000 * 2 * asin(sqrt(min(1, max(0, $haversine))));
    }
}
