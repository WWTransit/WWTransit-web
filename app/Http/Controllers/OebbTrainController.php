<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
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

class OebbTrainController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'number' => ['nullable', 'string', 'regex:/^\d{1,8}$/'],
            'dateTime' => ['nullable', 'string', 'date_format:Y-m-d\TH:i'],
            'trip' => ['nullable', 'string', 'regex:/^[a-zA-Z0-9]{16}$/'],
        ], [
            'number.regex' => 'Vul een ritnummer van maximaal 8 cijfers in.',
            'dateTime.date_format' => 'Vul een geldige datum en tijd in.',
        ]);
        $trips = [];
        $trip = null;
        $stops = [];
        $error = null;
        $status = 200;
        $expired = false;
        $timezone = 'Europe/Vienna';
        $search = array_filter(array_intersect_key($validated, array_flip(['number', 'dateTime'])));

        try {
            $selection = isset($validated['trip']) ? Cache::get('oebb:trip:'.$validated['trip']) : null;

            if (isset($validated['trip']) && $selection === null) {
                $expired = true;
                $error = 'Deze ritlink is verlopen of niet meer beschikbaar. Zoek de trein opnieuw.';
                $status = 410;
            } elseif ($selection !== null) {
                $trip = $this->runClient(['trip', $selection['id'], $selection['line']])['trip'] ?? null;

                if (! is_array($trip) || ! is_array($trip['stopovers'] ?? null)) {
                    throw new UnexpectedValueException('ÖBB returned invalid trip details.');
                }

                foreach ($trip['stopovers'] as $stop) {
                    if (! is_array($stop) || ! is_string($stop['stop']['name'] ?? null)) {
                        throw new UnexpectedValueException('ÖBB returned an invalid stop.');
                    }

                    $cancelled = ($trip['cancelled'] ?? false) || ($stop['cancelled'] ?? false);
                    $stops[] = [
                        'name' => $stop['stop']['name'],
                        'cancelled' => $cancelled,
                        'arrival' => $this->normalizeTime($stop, 'arrival', $cancelled),
                        'departure' => $this->normalizeTime($stop, 'departure', $cancelled),
                        'platform' => $stop['departurePlatform'] ?? $stop['arrivalPlatform'] ?? null,
                        'planned_platform' => $stop['plannedDeparturePlatform'] ?? $stop['plannedArrivalPlatform'] ?? null,
                    ];
                }
            } elseif (isset($search['number'])) {
                $arguments = ['search', $search['number']];

                if (isset($search['dateTime'])) {
                    $arguments[] = CarbonImmutable::parse($search['dateTime'], $timezone)->toIso8601String();
                }

                $trips = $this->runClient($arguments)['trips'] ?? null;

                if (! is_array($trips) || ! array_is_list($trips)) {
                    throw new UnexpectedValueException('ÖBB returned invalid search results.');
                }

                foreach ($trips as &$result) {
                    if (! is_array($result) || ! is_string($result['id'] ?? null) || ! is_string($result['line']['name'] ?? null)) {
                        throw new UnexpectedValueException('ÖBB returned an invalid search result.');
                    }

                    $result['departure_at'] = isset($result['plannedDeparture'])
                        ? CarbonImmutable::parse($result['plannedDeparture'])->setTimezone($timezone)
                        : null;
                    $result['reference'] = Str::random(16);
                    Cache::put('oebb:trip:'.$result['reference'], [
                        'id' => $result['id'],
                        'line' => $result['line']['name'],
                    ], now()->addHours(24));
                }
                unset($result);
            }
        } catch (RuntimeException|JsonException|InvalidArgumentException $exception) {
            Log::warning('ÖBB train information unavailable.', ['exception' => $exception::class]);
            $error = 'De ÖBB-informatie is tijdelijk niet beschikbaar. Probeer het opnieuw.';
            $status = 503;
        }

        return response()->view('oebb-trains', [
            'search' => $search,
            'trips' => $trips,
            'trip' => $trip,
            'stops' => $stops,
            'error' => $error,
            'expired' => $expired,
            'timezone' => $timezone,
            'updatedAt' => CarbonImmutable::now($timezone),
            'refreshUrl' => route('oebb-trains.index', $validated),
        ], $status)->header('Cache-Control', 'no-store');
    }

    /**
     * @param  list<string>  $arguments
     * @return array<string, mixed>
     */
    private function runClient(array $arguments): array
    {
        $result = Process::path(base_path())->timeout(30)->run([
            config('services.oebb.node_binary'),
            resource_path('js/oebb-hafas.js'),
            ...$arguments,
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
     * @param  array<string, mixed>  $stop
     * @return array{scheduled: CarbonImmutable, expected: CarbonImmutable, status: string, status_class: string}|null
     */
    private function normalizeTime(array $stop, string $event, bool $cancelled): ?array
    {
        $planned = $stop['planned'.ucfirst($event)] ?? null;

        if ($planned === null) {
            return null;
        }

        if (! is_string($planned) || trim($planned) === '') {
            throw new UnexpectedValueException('ÖBB returned an invalid planned time.');
        }

        $scheduled = CarbonImmutable::parse($planned)->setTimezone('Europe/Vienna');
        $realtime = ! $cancelled && is_string($stop[$event] ?? null)
            && trim($stop[$event]) !== '' && is_numeric($stop[$event.'Delay'] ?? null);
        $expected = $realtime ? CarbonImmutable::parse($stop[$event])->setTimezone('Europe/Vienna') : $scheduled;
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
}
