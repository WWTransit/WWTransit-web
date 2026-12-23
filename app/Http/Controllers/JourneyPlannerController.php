<?php

namespace App\Http\Controllers;

use App\Services\Transitous;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class JourneyPlannerController extends Controller
{
    public function __construct(private Transitous $transitous) {}

    public function transitous(): View
    {
        return view('transitous-planner');
    }

    public function motis(): View
    {
        return view('motis-planner');
    }

    public function results(Request $request): Response
    {
        $search = $request->validate([
            'provider' => ['required', 'string', Rule::in(['transitous', 'motis'])],
            'from' => ['required', 'string', 'max:512'],
            'to' => ['required', 'string', 'max:512', 'different:from'],
            'fromName' => ['required', 'string', 'max:255'],
            'toName' => ['required', 'string', 'max:255'],
            'dateTime' => ['required', 'string', 'date_format:Y-m-d\TH:i'],
            'tz' => ['nullable', 'string', 'timezone'],
        ], [
            'provider.in' => 'Deze reisplanner wordt nog niet ondersteund.',
            'from.required' => 'Kies een vertrekhalte uit de suggesties.',
            'to.required' => 'Kies een bestemming uit de suggesties.',
            'to.different' => 'Kies een andere bestemming dan je vertrekhalte.',
            'dateTime.date_format' => 'Kies een geldige vertrekdatum en tijd.',
        ]);
        $timezone = $search['tz'] ?? 'Europe/Amsterdam';
        $departure = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $search['dateTime'], $timezone);

        if ($departure->format('Y-m-d\TH:i') !== $search['dateTime']) {
            throw ValidationException::withMessages([
                'dateTime' => 'Dit tijdstip bestaat niet in de gekozen tijdzone. Kies een ander tijdstip.',
            ]);
        }

        $journeys = [];
        $error = null;

        try {
            $payload = match ($search['provider']) {
                'transitous' => $this->transitous->plan($search['from'], $search['to'], $departure),
            };
            $journeys = array_map(
                fn (mixed $journey): array => $this->normalizeJourney($journey, $timezone),
                $payload['itineraries'],
            );
        } catch (ConnectionException|RequestException|UnexpectedValueException|InvalidFormatException $exception) {
            Log::warning('Journey planning unavailable.', [
                'provider' => $search['provider'],
                'exception' => $exception::class,
            ]);
            $error = 'De reisplanner is tijdelijk niet beschikbaar. Probeer het opnieuw.';
        }

        return response()->view('planner-results', [
            'search' => $search,
            'journeys' => $journeys,
            'timezone' => $timezone,
            'error' => $error,
            'retryUrl' => route('planner.results', $search),
        ], $error === null ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    /** @return array{departure: CarbonImmutable, arrival: CarbonImmutable, duration: int, transfers: int, cancelled: bool, legs: list<array<string, mixed>>} */
    private function normalizeJourney(mixed $journey, string $timezone): array
    {
        $validator = Validator::make(is_array($journey) ? $journey : [], [
            'startTime' => ['required', 'string', 'date'],
            'endTime' => ['required', 'string', 'date', 'after_or_equal:startTime'],
            'duration' => ['required', 'integer', 'min:0'],
            'transfers' => ['required', 'integer', 'min:0'],
            'legs' => ['required', 'array', 'min:1'],
            'legs.*' => ['required', 'array'],
            'legs.*.from.name' => ['required', 'string'],
            'legs.*.to.name' => ['required', 'string'],
            'legs.*.from.id' => ['nullable', 'string'],
            'legs.*.to.id' => ['nullable', 'string'],
            'legs.*.from.track' => ['nullable', 'string'],
            'legs.*.to.track' => ['nullable', 'string'],
            'legs.*.from.scheduledTrack' => ['nullable', 'string'],
            'legs.*.to.scheduledTrack' => ['nullable', 'string'],
            'legs.*.from.departureTimestampReason' => ['nullable', 'string'],
            'legs.*.to.arrivalTimestampReason' => ['nullable', 'string'],
            'legs.*.mode' => ['required', 'string'],
            'legs.*.displayName' => ['nullable', 'string'],
            'legs.*.startTime' => ['required', 'string', 'date'],
            'legs.*.endTime' => ['required', 'string', 'date', 'after_or_equal:legs.*.startTime'],
            'legs.*.scheduledStartTime' => ['nullable', 'string', 'date'],
            'legs.*.scheduledEndTime' => ['nullable', 'string', 'date'],
            'legs.*.distance' => ['nullable', 'numeric', 'min:0'],
            'legs.*.cancelled' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new UnexpectedValueException('Transitous returned an invalid itinerary.');
        }

        $legs = array_values(array_map(fn (array $leg): array => $this->normalizeLeg($leg, $timezone), $journey['legs']));

        return [
            'departure' => CarbonImmutable::parse($journey['startTime'])->setTimezone($timezone),
            'arrival' => CarbonImmutable::parse($journey['endTime'])->setTimezone($timezone),
            'duration' => (int) ceil($journey['duration'] / 60),
            'transfers' => (int) $journey['transfers'],
            'cancelled' => in_array(true, array_column($legs, 'cancelled'), true),
            'legs' => $legs,
        ];
    }

    /**
     * @param  array<string, mixed>  $leg
     * @return array{origin: string, destination: string, walking: bool, transfer: bool, line: string, icon: string, departure: CarbonImmutable, arrival: CarbonImmutable, duration: int, distance: ?int, planned_departure: ?CarbonImmutable, planned_arrival: ?CarbonImmutable, realtime_departure: bool, realtime_arrival: bool, departure_platform: ?string, arrival_platform: ?string, cancelled: bool, stops: null}
     */
    private function normalizeLeg(array $leg, string $timezone): array
    {
        $walking = $leg['mode'] === 'WALK';
        $transfer = $walking && isset($leg['from']['id'], $leg['to']['id'])
            && $leg['from']['id'] === $leg['to']['id'];
        $departure = CarbonImmutable::parse($leg['startTime'])->setTimezone($timezone);
        $arrival = CarbonImmutable::parse($leg['endTime'])->setTimezone($timezone);
        $cancelled = (bool) ($leg['cancelled'] ?? false);

        return [
            'origin' => $leg['from']['name'],
            'destination' => $leg['to']['name'],
            'walking' => $walking,
            'transfer' => $transfer,
            'line' => $walking ? 'Lopen' : (($leg['displayName'] ?? '') ?: (config('services.transitous.modes')[$leg['mode']] ?? 'OV')),
            'icon' => match ($leg['mode']) {
                'WALK' => 'route',
                'BUS', 'COACH' => 'bus',
                'TRAM' => 'tram',
                'SUBWAY' => 'metro',
                default => 'train',
            },
            'departure' => $departure,
            'arrival' => $arrival,
            'duration' => (int) ceil(($arrival->getTimestamp() - $departure->getTimestamp()) / 60),
            'distance' => isset($leg['distance']) ? (int) round($leg['distance']) : null,
            'planned_departure' => isset($leg['scheduledStartTime']) ? CarbonImmutable::parse($leg['scheduledStartTime'])->setTimezone($timezone) : null,
            'planned_arrival' => isset($leg['scheduledEndTime']) ? CarbonImmutable::parse($leg['scheduledEndTime'])->setTimezone($timezone) : null,
            'realtime_departure' => ! $walking && ! $cancelled && in_array($leg['from']['departureTimestampReason'] ?? null, ['OBSERVED', 'PROPAGATED', 'PREDICTED'], true),
            'realtime_arrival' => ! $walking && ! $cancelled && in_array($leg['to']['arrivalTimestampReason'] ?? null, ['OBSERVED', 'PROPAGATED', 'PREDICTED'], true),
            'departure_platform' => $leg['from']['track'] ?? $leg['from']['scheduledTrack'] ?? null,
            'arrival_platform' => $leg['to']['track'] ?? $leg['to']['scheduledTrack'] ?? null,
            'cancelled' => $cancelled,
            'stops' => null,
        ];
    }
}
