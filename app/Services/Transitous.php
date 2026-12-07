<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class Transitous
{
    /** @return array<string, mixed> */
    public function plan(string $from, string $to, CarbonImmutable $departure): array
    {
        $payload = Http::acceptJson()
            ->withUserAgent(config('services.transitous.user_agent'))
            ->connectTimeout(15)
            ->timeout(25)
            ->get(rtrim(config('services.transitous.base_url'), '/').'/plan', [
                'fromPlace' => $from,
                'toPlace' => $to,
                'time' => $departure->utc()->toIso8601String(),
                'language' => 'nl',
            ])
            ->throw()
            ->json();

        if (! is_array($payload)
            || ! is_array($payload['itineraries'] ?? null)
            || ! array_is_list($payload['itineraries'])) {
            throw new UnexpectedValueException('Transitous returned an invalid itinerary list.');
        }

        return $payload;
    }
}
