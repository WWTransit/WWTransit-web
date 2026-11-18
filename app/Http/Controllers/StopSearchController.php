<?php

namespace App\Http\Controllers;

use App\Services\StopSelectionToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class StopSearchController extends Controller
{
    public function __invoke(Request $request, StopSelectionToken $tokens): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'min:3', 'max:100'],
        ], [
            'text.required' => 'Vul een halte of station in.',
            'text.string' => 'De zoekopdracht moet tekst zijn.',
            'text.min' => 'Typ minimaal 3 tekens om te zoeken.',
            'text.max' => 'Gebruik maximaal 100 tekens voor je zoekopdracht.',
        ]);

        try {
            $payload = Http::acceptJson()
                ->withUserAgent(config('services.transitous.user_agent'))
                ->connectTimeout(3)
                ->timeout(5)
                ->get(config('services.transitous.geocode_url'), [
                    'text' => $validated['text'],
                    'type' => 'STOP',
                    'language' => 'nl',
                    'numResults' => 10,
                ])
                ->throw()
                ->json();

            if (! is_array($payload) || ! array_is_list($payload)) {
                throw new UnexpectedValueException('Transitous returned an invalid geocode list.');
            }

            $stops = collect($payload)
                ->filter(fn (mixed $stop): bool => is_array($stop)
                    && ($stop['type'] ?? null) === 'STOP'
                    && is_string($stop['id'] ?? null) && $stop['id'] !== ''
                    && is_string($stop['name'] ?? null) && $stop['name'] !== '')
                ->unique('id')
                ->map(fn (array $stop): array => [
                    'id' => $stop['id'],
                    'name' => $stop['name'],
                    'country' => is_string($stop['country'] ?? null) ? $stop['country'] : null,
                    'tz' => $stop['tz'] ?? null,
                    'url' => route('departures.index', ['stopId' => $stop['id'], 'tz' => $stop['tz'] ?? null]),
                    'selection' => $tokens->create($stop),
                ])
                ->filter(fn (array $stop): bool => $stop['selection'] !== null)
                ->take(10)
                ->values();

            return response()->json(['data' => $stops])->header('Cache-Control', 'no-store');
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            Log::warning('Transitous stop search unavailable.', ['exception' => $exception::class]);

            return response()->json([
                'message' => 'Zoeken is tijdelijk niet beschikbaar. Probeer het opnieuw.',
            ], 503)->header('Cache-Control', 'no-store');
        }
    }
}
