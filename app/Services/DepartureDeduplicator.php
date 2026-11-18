<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use UnexpectedValueException;

class DepartureDeduplicator
{
    /**
     * @param  array<array-key, mixed>  $events
     * @return list<array<string, mixed>>
     */
    public function deduplicate(array $events): array
    {
        $unique = [];

        foreach ($events as $event) {
            if (! is_array($event) || ! is_string($event['tripId'] ?? null)
                || ! is_string($event['place']['scheduledDeparture'] ?? null)) {
                throw new UnexpectedValueException('Transitous returned an invalid departure.');
            }

            $key = $event['tripId'].'|'.$this->scheduledTime($event);
            $unique[$key] = isset($unique[$key]) ? $this->prefer($unique[$key], $event) : $event;
        }

        $result = [];
        $buckets = [];

        foreach ($unique as $event) {
            $number = $this->trainNumber($event);

            if ($number === null) {
                $result[] = $event;

                continue;
            }

            $key = $number.'|'.$this->scheduledTime($event);

            foreach ($buckets[$key] ?? [] as $index) {
                if ($this->sameTrain($result[$index], $event)) {
                    $result[$index] = $this->prefer($result[$index], $event);

                    continue 2;
                }
            }

            $buckets[$key][] = count($result);
            $result[] = $event;
        }

        return $result;
    }

    /** @param array<string, mixed> $event */
    private function scheduledTime(array $event): string
    {
        return CarbonImmutable::parse($event['place']['scheduledDeparture'])->utc()->toIso8601String();
    }

    /** @param array<string, mixed> $event */
    private function trainNumber(array $event): ?string
    {
        if (! in_array($event['mode'] ?? '', ['HIGHSPEED_RAIL', 'LONG_DISTANCE', 'NIGHT_RAIL', 'REGIONAL_FAST_RAIL', 'REGIONAL_RAIL', 'SUBURBAN'], true)) {
            return null;
        }

        $number = $event['tripShortName'] ?? null;

        return is_string($number) && preg_match('/^\d+$/D', $number) ? $number : null;
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    private function sameTrain(array $first, array $second): bool
    {
        $firstSource = explode('/', $first['source'] ?? '')[0];
        $secondSource = explode('/', $second['source'] ?? '')[0];

        if ($firstSource === '' || $secondSource === '' || $firstSource === $secondSource
            || ! $this->sameLocation($first['place'], $second['place'], 250)
            || ! $this->sameLocation($first['tripTo'] ?? [], $second['tripTo'] ?? [], 500)
            || $this->cancelled($first) !== $this->cancelled($second)) {
            return false;
        }

        $firstLive = ($first['realTime'] ?? false) === true;
        $secondLive = ($second['realTime'] ?? false) === true;

        if ($firstLive && $secondLive && ($first['place']['departure'] ?? null) !== ($second['place']['departure'] ?? null)) {
            return false;
        }

        $firstTrack = $first['place']['track'] ?? $first['place']['scheduledTrack'] ?? null;
        $secondTrack = $second['place']['track'] ?? $second['place']['scheduledTrack'] ?? null;

        return $firstLive !== $secondLive || ! $firstTrack || ! $secondTrack || $firstTrack === $secondTrack;
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    private function sameLocation(array $first, array $second, int $maximumDistance): bool
    {
        $firstId = $first['parentId'] ?? $first['stopId'] ?? null;
        $secondId = $second['parentId'] ?? $second['stopId'] ?? null;

        if (is_string($firstId) && $firstId !== '' && $firstId === $secondId) {
            return true;
        }

        foreach ([$first, $second] as $place) {
            if (! is_numeric($place['lat'] ?? null) || ! is_numeric($place['lon'] ?? null)
                || abs((float) $place['lat']) > 90 || abs((float) $place['lon']) > 180) {
                return false;
            }
        }

        $latitudeDifference = deg2rad((float) $first['lat'] - (float) $second['lat']);
        $longitudeDifference = deg2rad((float) $first['lon'] - (float) $second['lon']);
        $haversine = sin($latitudeDifference / 2) ** 2
            + cos(deg2rad((float) $first['lat'])) * cos(deg2rad((float) $second['lat']))
            * sin($longitudeDifference / 2) ** 2;
        $distance = 6_371_000 * 2 * asin(sqrt(min(1, max(0, $haversine))));

        return $distance <= $maximumDistance;
    }

    /** @param array<string, mixed> $event */
    private function cancelled(array $event): bool
    {
        return ($event['cancelled'] ?? false) === true || ($event['tripCancelled'] ?? false) === true
            || ($event['place']['cancelled'] ?? false) === true;
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     * @return array<string, mixed>
     */
    private function prefer(array $first, array $second): array
    {
        $firstScore = (($first['realTime'] ?? false) === true ? 10 : 0)
            + (! empty($first['place']['track']) ? 1 : 0);
        $secondScore = (($second['realTime'] ?? false) === true ? 10 : 0)
            + (! empty($second['place']['track']) ? 1 : 0);

        return $secondScore > $firstScore ? $second : $first;
    }
}
