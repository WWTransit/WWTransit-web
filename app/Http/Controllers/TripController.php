<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

class TripController extends Controller
{
    public function show(Request $request): Response
    {
        $validated = $request->validate([
            'tripId' => ['required', 'string', 'max:2048'],
            'stopId' => ['sometimes', 'required', 'string', 'max:512'],
            'tz' => ['nullable', 'string', 'timezone'],
            'mode' => ['nullable', 'string', Rule::in(array_keys(config('services.transitous.modes')))],
            'dateTime' => ['nullable', 'string', 'date_format:Y-m-d\TH:i,d-m-Y H:i'],
        ]);
        $timezone = $validated['tz'] ?? 'Europe/Amsterdam';
        $boardUrl = route('departures.index', array_intersect_key($validated, array_flip(['stopId', 'tz', 'mode', 'dateTime'])));
        $tripUrl = route('trips.show', $validated);
        $legs = [];
        $error = null;
        $status = 200;

        try {
            $response = Http::acceptJson()
                ->withUserAgent(config('services.transitous.user_agent'))
                ->connectTimeout(15)
                ->timeout(25)
                ->get(rtrim(config('services.transitous.base_url'), '/').'/trip', [
                    'tripId' => $validated['tripId'],
                    'language' => 'nl',
                    'detailedLegs' => 'true',
                    'joinInterlinedLegs' => 'true',
                ]);

            if ($response->notFound()) {
                $status = 404;
                $error = 'Deze rit is niet meer beschikbaar. Kies een rit vanuit de vertrekstaat.';
            } else {
                $payload = $response->throw()->json();

                if (! is_array($payload) || ! is_array($payload['legs'] ?? null) || $payload['legs'] === []) {
                    throw new UnexpectedValueException('Transitous returned no valid trip legs.');
                }

                $legs = array_map(fn (mixed $leg): array => $this->normalizeLeg($leg, $timezone), $payload['legs']);
            }
        } catch (ConnectionException|RequestException|UnexpectedValueException|InvalidFormatException $exception) {
            Log::warning('Transitous trip details unavailable.', ['exception' => $exception::class]);
            $status = 503;
            $error = 'De ritdetails zijn tijdelijk niet beschikbaar. Probeer het over een moment opnieuw.';
        }

        return response()->view('trips.show', [
            'legs' => $legs,
            'error' => $error,
            'boardUrl' => $boardUrl,
            'tripUrl' => $tripUrl,
            'timezone' => $timezone,
            'updatedAt' => CarbonImmutable::now($timezone),
        ], $status)->header('Cache-Control', 'no-store');
    }

    /**
     * @return array{
     *     line: string, destination: string, date: ?CarbonImmutable, cancelled: bool,
     *     stops: list<array{name: string, coordinates: ?array, cancelled: bool, track: ?string, scheduled_track: ?string, arrival: ?array, departure: ?array}>,
     *     map: array{geometry: ?array, stops: list<array{name: string, coordinates: ?array}>}
     * }
     */
    private function normalizeLeg(mixed $leg, string $timezone): array
    {
        if (! is_array($leg) || ! is_array($leg['from'] ?? null) || ! is_array($leg['to'] ?? null)
            || ! is_array($leg['intermediateStops'] ?? [])) {
            throw new UnexpectedValueException('Transitous returned an invalid trip leg.');
        }

        $cancelled = ($leg['cancelled'] ?? false) === true;
        $places = [$leg['from'], ...($leg['intermediateStops'] ?? []), $leg['to']];
        $stops = array_map(function (mixed $place) use ($timezone, $cancelled): array {
            if (! is_array($place) || ! is_string($place['name'] ?? null)) {
                throw new UnexpectedValueException('Transitous returned an invalid trip stop.');
            }

            $stopCancelled = $cancelled || ($place['cancelled'] ?? false) === true;

            return [
                'name' => $place['name'],
                'coordinates' => is_numeric($place['lat'] ?? null) && is_numeric($place['lon'] ?? null)
                    ? [(float) $place['lat'], (float) $place['lon']]
                    : null,
                'cancelled' => $stopCancelled,
                'track' => is_string($place['track'] ?? null) ? $place['track'] : ($place['scheduledTrack'] ?? null),
                'scheduled_track' => $place['scheduledTrack'] ?? null,
                'arrival' => $this->normalizeTime($place, 'arrival', $timezone, $stopCancelled),
                'departure' => $this->normalizeTime($place, 'departure', $timezone, $stopCancelled),
            ];
        }, $places);

        $line = ($leg['displayName'] ?? '') ?: (($leg['routeShortName'] ?? '') ?: 'OV');
        $tripNumber = is_string($leg['tripShortName'] ?? null) ? trim($leg['tripShortName']) : '';

        if ($tripNumber !== '' && ! preg_match('/(?<!\d)'.preg_quote($tripNumber, '/').'(?!\d)/u', $line)) {
            $line .= ' '.$tripNumber;
        }

        $date = $stops[0]['departure']['scheduled'] ?? null;

        if ($date === null && is_string($leg['scheduledStartTime'] ?? null) && trim($leg['scheduledStartTime']) !== '') {
            $date = CarbonImmutable::parse($leg['scheduledStartTime'])->setTimezone($timezone);
        }

        return [
            'line' => $line,
            'destination' => $leg['headsign'] ?? $leg['to']['name'],
            'date' => $date,
            'cancelled' => $cancelled,
            'stops' => $stops,
            'map' => [
                'geometry' => is_array($leg['legGeometry'] ?? null) ? $leg['legGeometry'] : null,
                'stops' => array_map(fn (array $stop): array => [
                    'name' => $stop['name'],
                    'coordinates' => $stop['coordinates'],
                ], $stops),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $place
     * @return array{scheduled: CarbonImmutable, expected: CarbonImmutable, status: string, status_class: string}|null
     */
    private function normalizeTime(array $place, string $event, string $timezone, bool $cancelled): ?array
    {
        $scheduled = $place['scheduled'.ucfirst($event)] ?? null;

        if ($scheduled === null) {
            return null;
        }

        if (! is_string($scheduled) || trim($scheduled) === '') {
            throw new UnexpectedValueException('Transitous returned an invalid scheduled time.');
        }

        $scheduled = CarbonImmutable::parse($scheduled)->setTimezone($timezone);
        $realtime = ! $cancelled
            && in_array($place[$event.'TimestampReason'] ?? null, ['OBSERVED', 'PROPAGATED', 'PREDICTED'], true)
            && is_string($place[$event] ?? null) && trim($place[$event]) !== '';
        $expected = $realtime ? CarbonImmutable::parse($place[$event])->setTimezone($timezone) : $scheduled;
        $delay = $expected->getTimestamp() - $scheduled->getTimestamp();
        $statusClass = match (true) {
            $cancelled => 'cancelled',
            ! $realtime => 'scheduled',
            $delay > 0 => 'delayed',
            $delay < 0 => 'early',
            default => 'live',
        };
        $difference = abs($delay) < 60 ? abs($delay).' sec' : (int) ceil(abs($delay) / 60).' min';

        return [
            'scheduled' => $scheduled,
            'expected' => $expected,
            'status_class' => $statusClass,
            'status' => match ($statusClass) {
                'cancelled' => 'Uitgevallen',
                'scheduled' => 'Gepland',
                'delayed' => '+'.$difference,
                'early' => '−'.$difference,
                default => 'Op tijd',
            },
        ];
    }
}
