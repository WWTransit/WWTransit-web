<?php

namespace App\Services;

use App\Models\Stop;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class NearbyStopSearch
{
    public const array MODE_LABELS = ['train' => 'Trein', 'bus' => 'Bus', 'tram' => 'Tram', 'metro' => 'Metro', 'other' => 'Overig'];

    private const int RADIUS_METERS = 1000;

    private const int EARTH_RADIUS_METERS = 6_371_000;

    /** @return list<array{id: string, name: string, names: list<string>, member_ids: list<string>, latitude: float, longitude: float, timezone: ?string, distance_meters: float, modes: list<string>}> */
    public function find(Stop $stop): array
    {
        $candidates = collect();

        foreach ($this->boundingBoxes($stop) as $box) {
            $payload = Http::acceptJson()
                ->withUserAgent(config('services.transitous.user_agent'))
                ->connectTimeout(3)->timeout(10)
                ->get(rtrim(config('services.transitous.base_url'), '/').'/map/stops', [
                    'min' => $box['min'], 'max' => $box['max'], 'grouped' => 'false', 'language' => 'nl',
                ])->throw()->json();

            if (! is_array($payload) || ! array_is_list($payload)) {
                throw new UnexpectedValueException('Transitous returned an invalid nearby stop list.');
            }

            foreach ($payload as $place) {
                if (! is_array($place)
                    || ! is_string($place['stopId'] ?? null) || trim($place['stopId']) === '' || mb_strlen($place['stopId']) > 512
                    || ! is_string($place['name'] ?? null) || trim($place['name']) === ''
                    || ! is_numeric($place['lat'] ?? null) || abs((float) $place['lat']) > 90
                    || ! is_numeric($place['lon'] ?? null) || abs((float) $place['lon']) > 180) {
                    continue;
                }

                $distance = $this->distanceInMeters($stop, (float) $place['lat'], (float) $place['lon']);

                if ($distance > self::RADIUS_METERS) {
                    continue;
                }

                $modes = [];

                foreach (is_array($place['modes'] ?? null) ? $place['modes'] : [] as $apiMode) {
                    $modes[] = match ($apiMode) {
                        'HIGHSPEED_RAIL', 'LONG_DISTANCE', 'NIGHT_RAIL', 'REGIONAL_FAST_RAIL', 'REGIONAL_RAIL', 'SUBURBAN' => 'train',
                        'BUS', 'COACH' => 'bus',
                        'TRAM' => 'tram',
                        'SUBWAY' => 'metro',
                        default => 'other',
                    };
                }

                $parentId = $place['parentId'] ?? null;

                if (! is_string($parentId) || trim($parentId) === '' || mb_strlen($parentId) > 512) {
                    $parentId = null;
                }

                $candidates->push([
                    'id' => $place['stopId'], 'parent_id' => $parentId, 'name' => $place['name'],
                    'latitude' => (float) $place['lat'], 'longitude' => (float) $place['lon'],
                    'timezone' => is_string($place['tz'] ?? null) ? $place['tz'] : null,
                    'distance_meters' => $distance, 'modes' => array_values(array_unique($modes)),
                ]);
            }
        }

        $parentsById = $candidates->whereNotNull('parent_id')->pluck('parent_id', 'id');

        return $candidates->sortBy('distance_meters')
            ->groupBy(fn (array $candidate): string => $parentsById->get($candidate['id']) ?? $candidate['id'])
            ->map(function (Collection $members, string $id): array {
                $nearest = $members->first();

                return [
                    'id' => $id, 'name' => $nearest['name'],
                    'names' => $members->pluck('name')->unique()->values()->all(),
                    'member_ids' => $members->pluck('id')->unique()->values()->all(),
                    'latitude' => $nearest['latitude'], 'longitude' => $nearest['longitude'],
                    'timezone' => $nearest['timezone'],
                    'distance_meters' => $nearest['distance_meters'],
                    'modes' => $members->pluck('modes')->flatten()->unique()->values()->all(),
                ];
            })
            ->sortBy('distance_meters')->values()->all();
    }

    /** @return list<array{min: string, max: string}> */
    private function boundingBoxes(Stop $stop): array
    {
        $angle = self::RADIUS_METERS / self::EARTH_RADIUS_METERS;
        $latitudeDelta = rad2deg($angle);
        $minLatitude = max(-90, $stop->latitude - $latitudeDelta);
        $maxLatitude = min(90, $stop->latitude + $latitudeDelta);

        if ($minLatitude <= -90 || $maxLatitude >= 90) {
            return [['min' => $minLatitude.',-180', 'max' => $maxLatitude.',180']];
        }

        $longitudeDelta = rad2deg(asin(min(1, sin($angle) / cos(deg2rad($stop->latitude)))));
        $minLongitude = $stop->longitude - $longitudeDelta;
        $maxLongitude = $stop->longitude + $longitudeDelta;

        if ($minLongitude < -180) {
            return [
                ['min' => $minLatitude.','.($minLongitude + 360), 'max' => $maxLatitude.',180'],
                ['min' => $minLatitude.',-180', 'max' => $maxLatitude.','.$maxLongitude],
            ];
        }

        if ($maxLongitude > 180) {
            return [
                ['min' => $minLatitude.','.$minLongitude, 'max' => $maxLatitude.',180'],
                ['min' => $minLatitude.',-180', 'max' => $maxLatitude.','.($maxLongitude - 360)],
            ];
        }

        return [['min' => $minLatitude.','.$minLongitude, 'max' => $maxLatitude.','.$maxLongitude]];
    }

    private function distanceInMeters(Stop $stop, float $latitude, float $longitude): float
    {
        $latitudeDifference = deg2rad($latitude - $stop->latitude);
        $longitudeDifference = deg2rad($longitude - $stop->longitude);
        $haversine = sin($latitudeDifference / 2) ** 2
            + cos(deg2rad($stop->latitude)) * cos(deg2rad($latitude)) * sin($longitudeDifference / 2) ** 2;

        return 2 * self::EARTH_RADIUS_METERS * asin(sqrt(min(1, max(0, $haversine))));
    }
}
