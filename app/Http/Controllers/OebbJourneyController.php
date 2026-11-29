<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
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

                $journeys = array_map($this->normalizeJourney(...), $payload['journeys']);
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
     * @return array{legs: list<array<string, mixed>>, departure: CarbonImmutable, arrival: CarbonImmutable, duration: int, transfers: int, cancelled: bool}
     */
    private function normalizeJourney(mixed $journey): array
    {
        if (! is_array($journey) || ! is_array($journey['legs'] ?? null) || $journey['legs'] === []) {
            throw new UnexpectedValueException('ÖBB returned an invalid journey.');
        }

        $legs = [];

        foreach ($journey['legs'] as $leg) {
            if (! is_array($leg) || ! is_string($leg['origin']['name'] ?? null) || ! is_string($leg['destination']['name'] ?? null)) {
                throw new UnexpectedValueException('ÖBB returned an invalid journey leg.');
            }

            $legs[] = [
                'origin' => $leg['origin']['name'],
                'destination' => $leg['destination']['name'],
                'walking' => ($leg['walking'] ?? false) === true,
                'line' => ($leg['walking'] ?? false) ? 'Lopen' : ($leg['line']['name'] ?? 'OV'),
                'departure' => $this->parseTime($leg['departure'] ?? $leg['plannedDeparture'] ?? null),
                'arrival' => $this->parseTime($leg['arrival'] ?? $leg['plannedArrival'] ?? null),
                'planned_departure' => isset($leg['plannedDeparture']) ? $this->parseTime($leg['plannedDeparture']) : null,
                'planned_arrival' => isset($leg['plannedArrival']) ? $this->parseTime($leg['plannedArrival']) : null,
                'realtime_departure' => isset($leg['departure'], $leg['departureDelay']),
                'realtime_arrival' => isset($leg['arrival'], $leg['arrivalDelay']),
                'departure_platform' => $leg['departurePlatform'] ?? $leg['plannedDeparturePlatform'] ?? null,
                'arrival_platform' => $leg['arrivalPlatform'] ?? $leg['plannedArrivalPlatform'] ?? null,
                'cancelled' => ($leg['cancelled'] ?? false) === true,
            ];
        }

        $departure = $legs[0]['departure'];
        $arrival = $legs[array_key_last($legs)]['arrival'];

        return [
            'legs' => $legs,
            'departure' => $departure,
            'arrival' => $arrival,
            'duration' => (int) ceil(($arrival->getTimestamp() - $departure->getTimestamp()) / 60),
            'transfers' => max(0, count(array_filter($legs, fn (array $leg): bool => ! $leg['walking'])) - 1),
            'cancelled' => in_array(true, array_column($legs, 'cancelled'), true),
        ];
    }

    private function parseTime(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            throw new UnexpectedValueException('ÖBB returned an invalid journey time.');
        }

        return CarbonImmutable::parse($value)->setTimezone('Europe/Vienna');
    }
}
