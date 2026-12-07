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

    public function results(Request $request): Response
    {
        $search = $request->validate([
            'provider' => ['required', 'string', Rule::in(['transitous'])],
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

    /** @return array{departure: CarbonImmutable, arrival: CarbonImmutable, duration: int, transfers: int, legs: list<array{origin: string, destination: string, line: string, departure: CarbonImmutable, arrival: CarbonImmutable, cancelled: bool}>} */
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
            'legs.*.mode' => ['required', 'string'],
            'legs.*.displayName' => ['nullable', 'string'],
            'legs.*.startTime' => ['required', 'string', 'date'],
            'legs.*.endTime' => ['required', 'string', 'date', 'after_or_equal:legs.*.startTime'],
            'legs.*.cancelled' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            throw new UnexpectedValueException('Transitous returned an invalid itinerary.');
        }

        return [
            'departure' => CarbonImmutable::parse($journey['startTime'])->setTimezone($timezone),
            'arrival' => CarbonImmutable::parse($journey['endTime'])->setTimezone($timezone),
            'duration' => (int) ceil($journey['duration'] / 60),
            'transfers' => (int) $journey['transfers'],
            'legs' => array_values(array_map(fn (array $leg): array => [
                'origin' => $leg['from']['name'],
                'destination' => $leg['to']['name'],
                'line' => $leg['mode'] === 'WALK' ? 'Lopen' : (($leg['displayName'] ?? '') ?: (config('services.transitous.modes')[$leg['mode']] ?? 'OV')),
                'departure' => CarbonImmutable::parse($leg['startTime'])->setTimezone($timezone),
                'arrival' => CarbonImmutable::parse($leg['endTime'])->setTimezone($timezone),
                'cancelled' => (bool) ($leg['cancelled'] ?? false),
            ], $journey['legs'])),
        ];
    }
}
