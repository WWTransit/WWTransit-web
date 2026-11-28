<?php

namespace App\Http\Controllers;

use App\Services\DepartureDeduplicator;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class DepartureController extends Controller
{
    public function index(Request $request, DepartureDeduplicator $deduplicator): Response
    {
        $transportModes = config('services.transitous.modes');
        $validated = $request->validate([
            'stopId' => ['sometimes', 'required', 'string', 'max:512'],
            'tz' => ['nullable', 'string', 'timezone'],
            'mode' => ['nullable', 'string', Rule::in(array_keys($transportModes))],
            'dateTime' => ['nullable', 'string', 'date_format:Y-m-d\TH:i,d-m-Y H:i'],
        ], [
            'dateTime.string' => 'Kies een datum en tijd met de datum- en tijdkiezer.',
            'dateTime.date_format' => 'Kies een geldige datum en tijd met de datum- en tijdkiezer.',
        ]);
        $selectedMode = $validated['mode'] ?? null;
        $selectedDateTime = $validated['dateTime'] ?? null;
        $timezone = $validated['tz'] ?? 'Europe/Amsterdam';
        $stopId = $validated['stopId'] ?? config('services.transitous.stop_id');
        $stopName = $stopId === config('services.transitous.stop_id') ? 'Rotterdam Centraal' : 'Geselecteerde halte';
        $boardUrl = route('departures.index', ['stopId' => $stopId, 'tz' => $validated['tz'] ?? null, 'mode' => $selectedMode, 'dateTime' => $selectedDateTime]);
        $nowUrl = route('departures.index', ['stopId' => $stopId, 'tz' => $validated['tz'] ?? null, 'mode' => $selectedMode]);
        $updatedAt = CarbonImmutable::now($timezone)->startOfSecond();
        $dateTimeFormat = str_contains($selectedDateTime ?? '', 'T') ? 'Y-m-d\TH:i' : 'd-m-Y H:i';
        $from = $selectedDateTime === null
            ? $updatedAt
            : CarbonImmutable::createFromFormat('!'.$dateTimeFormat, $selectedDateTime, $timezone);

        if ($selectedDateTime !== null && $from->format($dateTimeFormat) !== $selectedDateTime) {
            throw ValidationException::withMessages([
                'dateTime' => 'Dit tijdstip bestaat niet in de gekozen tijdzone. Kies een ander tijdstip.',
            ]);
        }

        $until = $from->addHour();
        $departures = collect();
        $error = null;

        try {
            $payload = Http::acceptJson()
                ->withUserAgent(config('services.transitous.user_agent'))
                ->connectTimeout(15)
                ->timeout(25)
                ->get(rtrim(config('services.transitous.base_url'), '/').'/stoptimes', [
                    'stopId' => $stopId,
                    'radius' => config('services.transitous.radius'),
                    'time' => $from->utc()->toIso8601String(),
                    'window' => 3600,
                    'n' => 0,
                    'arriveBy' => false,
                    'mode' => $selectedMode ?? 'TRANSIT',
                    'language' => 'nl',
                    'withAlerts' => false,
                ])
                ->throw()
                ->json();

            if (! is_array($payload) || ! is_array($payload['stopTimes'] ?? null)) {
                throw new UnexpectedValueException('Transitous returned no valid stopTimes list.');
            }

            if (is_string($payload['place']['name'] ?? null) && $payload['place']['name'] !== '') {
                $stopName = $payload['place']['name'];
            }

            $departures = collect($deduplicator->deduplicate($payload['stopTimes']))
                ->map(fn (mixed $event): array => $this->normalizeDeparture($event, $timezone))
                ->filter(fn (array $departure): bool => $departure['departure']->betweenIncluded($from, $until))
                ->sortBy(fn (array $departure): int => $departure['departure']->getTimestamp())
                ->values();
        } catch (ConnectionException|RequestException|UnexpectedValueException|InvalidFormatException $exception) {
            Log::warning('Transitous departure board unavailable.', ['exception' => $exception::class]);
            $error = 'De vertrektijden zijn tijdelijk niet beschikbaar. Probeer het over een moment opnieuw.';
        }

        $view = view('departures.index', [
            'departures' => $departures,
            'from' => $from,
            'until' => $until,
            'timezone' => $timezone,
            'error' => $error,
            'stopName' => $stopName,
            'boardUrl' => $boardUrl,
            'radius' => config('services.transitous.radius'),
            'stopId' => $stopId,
            'transportModes' => $transportModes,
            'selectedMode' => $selectedMode,
            'selectedDateTime' => $selectedDateTime,
            'dateTimeInputValue' => $selectedDateTime === null ? null : $from->format('Y-m-d\TH:i'),
            'nowUrl' => $nowUrl,
            'updatedAt' => $updatedAt,
        ]);

        return response(
            $request->header('X-Departure-Board') === '1' ? $view->fragment('departure-board') : $view,
            $error === null ? 200 : 503,
        )->header('Cache-Control', 'no-store')->header('Vary', 'X-Departure-Board');
    }

    /**
     * @return array{
     *     trip_id: string, mode_label: string, mode_icon: string, line: string,
     *     destination: string, stop_name: string, track: ?string, scheduled_track: ?string,
     *     departure: CarbonImmutable, scheduled_departure: CarbonImmutable,
     *     realtime: bool, cancelled: bool, status: string, status_class: string
     * }
     */
    private function normalizeDeparture(mixed $event, string $timezone): array
    {
        if (! is_array($event)
            || ! is_array($event['place'] ?? null)
            || ! is_string($event['place']['scheduledDeparture'] ?? null)
            || ! is_string($event['tripId'] ?? null)) {
            throw new UnexpectedValueException('Transitous returned an invalid departure.');
        }

        $place = $event['place'];
        $scheduledDeparture = CarbonImmutable::parse($place['scheduledDeparture'])->setTimezone($timezone);
        $realtime = ($event['realTime'] ?? false) === true && is_string($place['departure'] ?? null);
        $cancelled = ($event['cancelled'] ?? false) === true
            || ($event['tripCancelled'] ?? false) === true
            || ($place['cancelled'] ?? false) === true;
        $departure = $realtime && ! $cancelled
            ? CarbonImmutable::parse($place['departure'])->setTimezone($timezone)
            : $scheduledDeparture;
        $delay = $departure->getTimestamp() - $scheduledDeparture->getTimestamp();

        [$modeLabel, $modeIcon] = match ($event['mode'] ?? '') {
            'HIGHSPEED_RAIL', 'LONG_DISTANCE', 'NIGHT_RAIL', 'REGIONAL_FAST_RAIL', 'REGIONAL_RAIL', 'SUBURBAN' => ['Trein', 'train'],
            'SUBWAY' => ['Metro', 'metro'],
            'TRAM' => ['Tram', 'tram'],
            'BUS', 'COACH' => ['Bus', 'bus'],
            'FERRY' => ['Veerboot', 'route'],
            'AIRPLANE' => ['Vliegtuig', 'route'],
            'FUNICULAR' => ['Kabelspoorweg', 'route'],
            'AERIAL_LIFT' => ['Kabelbaan', 'route'],
            'ODM' => ['Vervoer op afroep', 'bus'],
            'RIDE_SHARING' => ['Gedeelde rit', 'route'],
            default => ['OV', 'route'],
        };

        $statusClass = match (true) {
            $cancelled => 'cancelled',
            ! $realtime => 'scheduled',
            $delay > 0 => 'delayed',
            $delay < 0 => 'early',
            default => 'live',
        };
        $difference = abs($delay) < 60 ? abs($delay).' sec' : (int) ceil(abs($delay) / 60).' min';
        $status = match ($statusClass) {
            'cancelled' => 'Uitgevallen',
            'scheduled' => 'Gepland',
            'delayed' => '+'.$difference,
            'early' => '−'.$difference,
            default => 'Op tijd',
        };

        return [
            'trip_id' => $event['tripId'],
            'mode_label' => $modeLabel,
            'mode_icon' => $modeIcon,
            'line' => ($event['displayName'] ?? '') ?: (($event['routeShortName'] ?? '') ?: $modeLabel),
            'destination' => $event['headsign'] ?? 'Bestemming onbekend',
            'stop_name' => $place['name'] ?? 'Halte onbekend',
            'track' => $place['track'] ?? $place['scheduledTrack'] ?? null,
            'scheduled_track' => $place['scheduledTrack'] ?? null,
            'departure' => $departure,
            'scheduled_departure' => $scheduledDeparture,
            'realtime' => $realtime,
            'cancelled' => $cancelled,
            'status' => $status,
            'status_class' => $statusClass,
        ];
    }
}
