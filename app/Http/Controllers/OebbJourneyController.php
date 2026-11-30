<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use UnexpectedValueException;

class OebbJourneyController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->validate([
            'from' => ['nullable', 'required_with:to,fromName', 'string', 'max:100'],
            'to' => ['nullable', 'required_with:from,toName', 'string', 'max:100', 'different:from'],
            'fromName' => ['nullable', 'required_with:from', 'string', 'max:200'],
            'toName' => ['nullable', 'required_with:to', 'string', 'max:200'],
            'dateTime' => ['nullable', 'string', 'date_format:Y-m-d\TH:i'],
        ], [
            'from.required_with' => 'Kies een vertrekstation uit de suggesties.',
            'to.required_with' => 'Kies een bestemming uit de suggesties.',
            'to.different' => 'Kies een andere bestemming dan je vertrekstation.',
            'dateTime.date_format' => 'Vul een geldige vertrekdatum en tijd in.',
        ]);
        $journeys = [];
        $error = null;
        $status = 200;

        if (isset($search['from'], $search['to'])) {
            try {
                $departure = isset($search['dateTime'])
                    ? CarbonImmutable::parse($search['dateTime'], 'Europe/Vienna')
                    : CarbonImmutable::now('Europe/Vienna');
                $payload = $this->runClient(['journeys', $search['from'], $search['to'], $departure->toIso8601String()]);

                if (! is_array($payload['journeys'] ?? null) || ! array_is_list($payload['journeys'])) {
                    throw new UnexpectedValueException('ÖBB returned invalid journeys.');
                }

                foreach ($payload['journeys'] as $result) {
                    $journey = $this->normalizeJourney($result);
                    $journey['reference'] = null;

                    if (is_string($result['refreshToken'] ?? null) && $result['refreshToken'] !== '') {
                        $journey['reference'] = Str::random(16);
                        Cache::put('oebb:journey:'.$journey['reference'], [
                            'refresh_token' => $result['refreshToken'],
                            'search' => $search,
                        ], now()->addHours(24));
                    }

                    $journeys[] = $journey;
                }
            } catch (RuntimeException|JsonException|InvalidArgumentException $exception) {
                Log::warning('ÖBB journey planning unavailable.', ['exception' => $exception::class]);
                $error = 'De reisplanner is tijdelijk niet beschikbaar. Probeer het opnieuw.';
                $status = 503;
            }
        }

        return response()->view('oebb-planner', [
            'search' => $search,
            'journeys' => $journeys,
            'error' => $error,
            'defaultDateTime' => CarbonImmutable::now('Europe/Vienna')->format('Y-m-d\TH:i'),
        ], $status)->header('Cache-Control', 'no-store');
    }

    public function show(string $journey): Response
    {
        $selection = Cache::get('oebb:journey:'.$journey);
        $details = null;
        $map = ['segments' => [], 'stations' => [], 'incomplete' => false];
        $status = 200;
        $error = null;

        if ($selection === null) {
            $status = 410;
            $error = 'Deze reislink is verlopen of niet meer beschikbaar. Plan je reis opnieuw.';
        } else {
            try {
                $payload = $this->runClient(['journey', $selection['refresh_token']]);
                $details = $this->normalizeJourney($payload['journey'] ?? null, includeStops: true);
                $map = $this->buildMap($payload['journey']['legs']);
            } catch (RuntimeException|JsonException|InvalidArgumentException $exception) {
                Log::warning('ÖBB journey details unavailable.', ['exception' => $exception::class]);
                $status = 503;
                $error = 'De reisdetails zijn tijdelijk niet beschikbaar. Probeer het opnieuw.';
            }
        }

        return response()->view('oebb-journey', [
            'journey' => $details,
            'map' => $map,
            'error' => $error,
            'expired' => $status === 410,
            'searchUrl' => route('oebb-planner.index', $selection['search'] ?? []),
            'refreshUrl' => route('oebb-planner.show', ['journey' => $journey]),
            'updatedAt' => CarbonImmutable::now('Europe/Vienna'),
        ], $status)->header('Cache-Control', 'no-store');
    }

    public function locations(Request $request): JsonResponse
    {
        $validated = $request->validate(['text' => ['required', 'string', 'min:3', 'max:100']]);

        try {
            $payload = $this->runClient(['locations', $validated['text']]);

            if (! is_array($payload['locations'] ?? null) || ! array_is_list($payload['locations'])) {
                throw new UnexpectedValueException('ÖBB returned invalid locations.');
            }

            $locations = collect($payload['locations'])
                ->filter(fn (mixed $location): bool => is_array($location)
                    && in_array($location['type'] ?? null, ['stop', 'station'], true)
                    && is_string($location['id'] ?? null) && $location['id'] !== ''
                    && is_string($location['name'] ?? null) && $location['name'] !== '')
                ->unique('id')
                ->map(fn (array $location): array => ['id' => $location['id'], 'name' => $location['name']])
                ->take(8)->values();

            return response()->json(['data' => $locations])->header('Cache-Control', 'no-store');
        } catch (RuntimeException|JsonException|InvalidArgumentException $exception) {
            Log::warning('ÖBB station search unavailable.', ['exception' => $exception::class]);

            return response()->json(['message' => 'Stations zoeken is tijdelijk niet beschikbaar.'], 503);
        }
    }

    /**
     * @param  list<string>  $arguments
     * @return array<string, mixed>
     */
    private function runClient(array $arguments): array
    {
        $result = Process::path(base_path())->timeout(30)->run([
            config('services.oebb.node_binary'), resource_path('js/oebb-hafas.js'), ...$arguments,
        ]);

        if ($result->failed()) {
            throw new RuntimeException('ÖBB client failed.');
        }

        $payload = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new UnexpectedValueException('ÖBB client returned invalid JSON data.');
        }

        return $payload;
    }

    /**
     * @return array{legs: list<array<string, mixed>>, summary: string, departure: CarbonImmutable, arrival: CarbonImmutable, duration: int, transfers: int, cancelled: bool}
     */
    private function normalizeJourney(mixed $journey, bool $includeStops = false): array
    {
        if (! is_array($journey) || ! is_array($journey['legs'] ?? null) || $journey['legs'] === []) {
            throw new UnexpectedValueException('ÖBB returned an invalid journey.');
        }

        $legs = [];

        $rawLegs = array_values($journey['legs']);

        foreach ($rawLegs as $index => $leg) {
            if (! is_array($leg) || ! is_string($leg['origin']['name'] ?? null) || ! is_string($leg['destination']['name'] ?? null)) {
                throw new UnexpectedValueException('ÖBB returned an invalid journey leg.');
            }

            $walking = ($leg['walking'] ?? false) === true;
            $transfer = $walking && isset($leg['origin']['id'], $leg['destination']['id'])
                && $leg['origin']['id'] === $leg['destination']['id'];
            $departure = $this->parseTime($leg['departure'] ?? $leg['plannedDeparture'] ?? null);
            $arrival = $this->parseTime($leg['arrival'] ?? $leg['plannedArrival'] ?? null);

            if ($transfer && isset($rawLegs[$index + 1])) {
                $next = $rawLegs[$index + 1];
                $arrival = $this->parseTime($next['departure'] ?? $next['plannedDeparture'] ?? null);
            }

            $legs[] = [
                'origin' => $leg['origin']['name'],
                'destination' => $leg['destination']['name'],
                'walking' => $walking,
                'transfer' => $transfer,
                'line' => $transfer ? 'Overstappen' : ($walking ? 'Lopen' : ($leg['line']['name'] ?? 'OV')),
                'departure' => $departure,
                'arrival' => $arrival,
                'duration' => (int) ceil(($arrival->getTimestamp() - $departure->getTimestamp()) / 60),
                'distance' => is_numeric($leg['distance'] ?? null) ? (int) $leg['distance'] : null,
                'planned_departure' => isset($leg['plannedDeparture']) ? $this->parseTime($leg['plannedDeparture']) : null,
                'planned_arrival' => isset($leg['plannedArrival']) ? $this->parseTime($leg['plannedArrival']) : null,
                'realtime_departure' => ! ($leg['cancelled'] ?? false) && isset($leg['departure'], $leg['departureDelay']),
                'realtime_arrival' => ! ($leg['cancelled'] ?? false) && isset($leg['arrival'], $leg['arrivalDelay']),
                'departure_platform' => $leg['departurePlatform'] ?? $leg['plannedDeparturePlatform'] ?? null,
                'arrival_platform' => $leg['arrivalPlatform'] ?? $leg['plannedArrivalPlatform'] ?? null,
                'cancelled' => ($leg['cancelled'] ?? false) === true,
                'stops' => $includeStops && ! $walking ? $this->normalizeStops($leg) : null,
            ];
        }

        $departure = $legs[0]['departure'];
        $arrival = $legs[array_key_last($legs)]['arrival'];

        return [
            'legs' => $legs,
            'summary' => implode(' → ', array_column(array_filter($legs, fn (array $leg): bool => ! $leg['transfer']), 'line')),
            'departure' => $departure,
            'arrival' => $arrival,
            'duration' => (int) ceil(($arrival->getTimestamp() - $departure->getTimestamp()) / 60),
            'transfers' => max(0, count(array_filter($legs, fn (array $leg): bool => ! $leg['walking'])) - 1),
            'cancelled' => in_array(true, array_column($legs, 'cancelled'), true),
        ];
    }

    /**
     * @param  array<string, mixed>  $leg
     * @return list<array{name: string, cancelled: bool, arrival: ?array, departure: ?array, arrival_platform: ?string, departure_platform: ?string, planned_arrival_platform: ?string, planned_departure_platform: ?string}>|null
     */
    private function normalizeStops(array $leg): ?array
    {
        if (! is_array($leg['stopovers'] ?? null)) {
            return null;
        }

        $start = $this->parseTime($leg['plannedDeparture'] ?? $leg['departure'] ?? null);
        $end = $this->parseTime($leg['plannedArrival'] ?? $leg['arrival'] ?? null);
        $stops = [];

        foreach ($leg['stopovers'] as $stop) {
            if (! is_array($stop) || ! is_string($stop['stop']['name'] ?? null)) {
                throw new UnexpectedValueException('ÖBB returned an invalid intermediate stop.');
            }

            foreach (['origin', 'destination'] as $endpoint) {
                $sameId = isset($stop['stop']['id'], $leg[$endpoint]['id'])
                    && $stop['stop']['id'] === $leg[$endpoint]['id'];
                $sameName = ! isset($stop['stop']['id'], $leg[$endpoint]['id'])
                    && $stop['stop']['name'] === $leg[$endpoint]['name'];

                if ($sameId || $sameName) {
                    continue 2;
                }
            }

            $planned = $stop['plannedDeparture'] ?? $stop['plannedArrival'] ?? null;

            if ($planned !== null) {
                $time = $this->parseTime($planned);

                if ($time->lt($start) || $time->gt($end)) {
                    continue;
                }
            }

            $cancelled = ($leg['cancelled'] ?? false) || ($stop['cancelled'] ?? false);
            $stops[] = [
                'name' => $stop['stop']['name'],
                'cancelled' => $cancelled,
                'arrival' => $this->normalizeStopTime($stop, 'arrival', $cancelled),
                'departure' => $this->normalizeStopTime($stop, 'departure', $cancelled),
                'arrival_platform' => $stop['arrivalPlatform'] ?? $stop['plannedArrivalPlatform'] ?? null,
                'departure_platform' => $stop['departurePlatform'] ?? $stop['plannedDeparturePlatform'] ?? null,
                'planned_arrival_platform' => $stop['plannedArrivalPlatform'] ?? null,
                'planned_departure_platform' => $stop['plannedDeparturePlatform'] ?? null,
            ];
        }

        return $stops;
    }

    /**
     * @param  array<string, mixed>  $stop
     * @return array{scheduled: CarbonImmutable, expected: CarbonImmutable, status: string, status_class: string}|null
     */
    private function normalizeStopTime(array $stop, string $event, bool $cancelled): ?array
    {
        $planned = $stop['planned'.ucfirst($event)] ?? null;

        if ($planned === null) {
            return null;
        }

        $scheduled = $this->parseTime($planned);
        $realtime = ! $cancelled && is_string($stop[$event] ?? null)
            && trim($stop[$event]) !== '' && is_numeric($stop[$event.'Delay'] ?? null);
        $expected = $realtime ? $this->parseTime($stop[$event]) : $scheduled;
        $delay = $expected->getTimestamp() - $scheduled->getTimestamp();
        $statusClass = match (true) {
            $cancelled => 'cancelled',
            ! $realtime => 'scheduled',
            $delay > 0 => 'delayed',
            $delay < 0 => 'early',
            default => 'live',
        };

        return [
            'scheduled' => $scheduled,
            'expected' => $expected,
            'status_class' => $statusClass,
            'status' => match ($statusClass) {
                'cancelled' => 'Uitgevallen',
                'scheduled' => 'Geen actuele tijd beschikbaar',
                'delayed' => '+'.(int) ceil($delay / 60).' min',
                'early' => '−'.(int) ceil(abs($delay) / 60).' min',
                default => 'Op tijd',
            },
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $legs
     * @return array{segments: list<array{label: string, walking: bool, approximate: bool, coordinates: list<array{float, float}>}>, stations: list<array{name: string, coordinates: array{float, float}, transfer: bool}>, incomplete: bool}
     */
    private function buildMap(array $legs): array
    {
        $segments = [];
        $stations = [];
        $incomplete = false;

        foreach ($legs as $leg) {
            $transfer = ($leg['walking'] ?? false) && isset($leg['origin']['id'], $leg['destination']['id'])
                && $leg['origin']['id'] === $leg['destination']['id'];
            $places = [$leg['origin']];

            foreach ($leg['stopovers'] ?? [] as $stopover) {
                if (is_array($stopover['stop'] ?? null) && is_string($stopover['stop']['name'] ?? null)) {
                    $places[] = $stopover['stop'];
                }
            }

            $places[] = $leg['destination'];
            $stationPoints = [];

            foreach ($places as $station) {
                $coordinates = $this->coordinates($station['location']['longitude'] ?? null, $station['location']['latitude'] ?? null);

                if ($coordinates !== null) {
                    $key = $station['id'] ?? implode(',', $coordinates);
                    $stations[$key] = [
                        'name' => $station['name'], 'coordinates' => $coordinates,
                        'transfer' => $transfer || ($stations[$key]['transfer'] ?? false),
                    ];
                    if ($coordinates !== end($stationPoints)) {
                        $stationPoints[] = $coordinates;
                    }
                }
            }

            if ($transfer) {
                continue;
            }

            $points = [];

            foreach ($leg['polyline']['features'] ?? [] as $feature) {
                $point = $feature['geometry']['coordinates'] ?? [];
                $coordinates = ($feature['geometry']['type'] ?? null) === 'Point'
                    ? $this->coordinates($point[0] ?? null, $point[1] ?? null) : null;

                if ($coordinates !== null) {
                    $points[] = $coordinates;
                }
            }

            $approximate = count($points) <= 2;

            if ($approximate) {
                $incomplete = true;
                $points = count($stationPoints) >= 2 ? $stationPoints : $points;
            }

            if (count($points) >= 2) {
                $segments[] = [
                    'label' => ($leg['walking'] ?? false) ? 'Lopen' : ($leg['line']['name'] ?? 'OV'),
                    'walking' => ($leg['walking'] ?? false) === true,
                    'approximate' => $approximate,
                    'coordinates' => $points,
                ];
            } else {
                $incomplete = true;
            }
        }

        return ['segments' => $segments, 'stations' => array_values($stations), 'incomplete' => $incomplete];
    }

    /**
     * @return array{float, float}|null
     */
    private function coordinates(mixed $longitude, mixed $latitude): ?array
    {
        if (! is_numeric($longitude) || ! is_numeric($latitude)
            || ! is_finite((float) $longitude) || ! is_finite((float) $latitude)
            || abs((float) $longitude) > 180 || abs((float) $latitude) > 90) {
            return null;
        }

        return [(float) $latitude, (float) $longitude];
    }

    private function parseTime(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            throw new UnexpectedValueException('ÖBB returned an invalid journey time.');
        }

        return CarbonImmutable::parse($value)->setTimezone('Europe/Vienna');
    }
}
