<?php

namespace Tests\Feature;

use App\Services\StopSelectionToken;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StopSearchTest extends TestCase
{
    public function test_search_requests_only_stops_and_returns_unique_valid_stop_suggestions(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response([
            ['type' => 'ADDRESS', 'id' => 'address-1', 'name' => 'Rotterdam, Stationsplein'],
            ['type' => 'STOP', 'id' => 'nl_example', 'name' => 'Rotterdam Centraal', 'country' => 'NL', 'tz' => 'Europe/Amsterdam', 'score' => 100, 'lat' => 51.9248, 'lon' => 4.468769],
            ['type' => 'STOP', 'id' => 'nl_example', 'name' => 'Duplicate'],
            ['type' => 'PLACE', 'id' => 'city-1', 'name' => 'Rotterdam'],
            ['type' => 'STOP', 'id' => 'nl_bus', 'name' => 'Rotterdam, Centraal Station', 'lat' => 51.924, 'lon' => 4.468],
            ['type' => 'STOP', 'name' => 'Missing ID'],
            ['type' => 'STOP', 'id' => 'missing-name'],
            'unexpected entry',
        ])]);

        $response = $this->getJson(route('stops.search', ['text' => 'Rot']));

        $response->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([
            ['id' => 'nl_example', 'name' => 'Rotterdam Centraal', 'country' => 'NL', 'tz' => 'Europe/Amsterdam', 'url' => route('departures.index', ['stopId' => 'nl_example', 'tz' => 'Europe/Amsterdam'])],
            ['id' => 'nl_bus', 'name' => 'Rotterdam, Centraal Station', 'country' => null, 'tz' => null, 'url' => route('departures.index', ['stopId' => 'nl_bus'])],
        ], array_map(fn (array $stop): array => array_diff_key($stop, ['selection' => true]), $response->json('data')));
        $response->assertJsonStructure(['data' => [
            ['selection'], ['selection'],
        ]]);
        $selected = app(StopSelectionToken::class)->read($response->json('data.0.selection'));
        $this->assertSame('Europe/Amsterdam', $selected['tz']);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.transitous.org/api/v1/geocode?')
            && $request['text'] === 'Rot'
            && $request['type'] === 'STOP'
            && $request['language'] === 'nl'
            && (int) $request['numResults'] === 10
            && $request->hasHeader('User-Agent', 'WWTransit/0.1 (+https://wwtransit.app)'));
        Http::assertSentCount(1);
    }

    public function test_london_timezone_is_preserved_in_the_suggestion_url_and_selection_token(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response([
            ['type' => 'STOP', 'id' => 'gb_waterloo', 'name' => 'London Waterloo', 'tz' => 'Europe/London', 'lat' => 51.50284, 'lon' => -0.112801],
        ])]);

        $response = $this->getJson(route('stops.search', ['text' => 'Waterloo']));

        $response->assertOk()->assertJsonPath('data.0.tz', 'Europe/London')
            ->assertJsonPath('data.0.url', route('departures.index', ['stopId' => 'gb_waterloo', 'tz' => 'Europe/London']));
        $this->assertSame('Europe/London', app(StopSelectionToken::class)->read($response->json('data.0.selection'))['tz']);
        Http::assertSentCount(1);
    }

    public function test_suggestions_with_invalid_provider_timezones_are_not_offered(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response([
            ['type' => 'STOP', 'id' => 'invalid', 'name' => 'Halte', 'tz' => 'Unknown/Timezone', 'lat' => 51.9, 'lon' => 4.4],
        ])]);

        $response = $this->getJson(route('stops.search', ['text' => 'Halte']));

        $response->assertOk()->assertExactJson(['data' => []]);
        Http::assertSentCount(1);
    }

    /** @param array<string, mixed> $query */
    #[DataProvider('invalidSearches')]
    public function test_invalid_searches_never_reach_transitous(array $query): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('stops.search', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors('text');
        Http::assertNothingSent();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidSearches(): array
    {
        return [
            'missing query' => [[]],
            'empty query' => [['text' => '']],
            'two characters' => [['text' => 'Ro']],
            'two unicode characters' => [['text' => 'éä']],
            'only whitespace' => [['text' => '   ']],
            'overlong query' => [['text' => str_repeat('a', 101)]],
            'array instead of text' => [['text' => ['Rotterdam']]],
        ];
    }

    public function test_unicode_search_text_is_trimmed_and_three_characters_are_sufficient(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response([])]);

        $response = $this->getJson(route('stops.search', ['text' => '  Éde  ']));

        $response->assertOk()->assertExactJson(['data' => []]);
        Http::assertSent(fn (Request $request): bool => $request['text'] === 'Éde');
        Http::assertSentCount(1);
    }

    public function test_suggestions_are_limited_to_ten_even_if_the_provider_returns_more(): void
    {
        Http::preventStrayRequests();
        $stops = array_map(fn (int $number): array => [
            'type' => 'STOP', 'id' => 'stop-'.$number, 'name' => 'Halte '.$number, 'lat' => 51.9248, 'lon' => 4.468769,
        ], range(1, 12));
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response($stops)]);

        $response = $this->getJson(route('stops.search', ['text' => 'Halte']));

        $response->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.9.id', 'stop-10');
        Http::assertSentCount(1);
    }

    public function test_empty_results_are_a_successful_search(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response([])]);

        $response = $this->getJson(route('stops.search', ['text' => 'Onbekend']));

        $response->assertOk()->assertExactJson(['data' => []]);
        Http::assertSentCount(1);
    }

    public function test_provider_errors_do_not_expose_upstream_details_or_retry_automatically(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response('upstream-detail', 429)]);

        $response = $this->getJson(route('stops.search', ['text' => 'Rotterdam']));

        $response->assertServiceUnavailable()->assertExactJson([
            'message' => 'Zoeken is tijdelijk niet beschikbaar. Probeer het opnieuw.',
        ]);
        Http::assertSentCount(1);
    }

    public function test_connection_failures_are_reported_as_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::failedConnection()]);

        $response = $this->getJson(route('stops.search', ['text' => 'Rotterdam']));

        $response->assertServiceUnavailable()->assertJsonPath('message', 'Zoeken is tijdelijk niet beschikbaar. Probeer het opnieuw.');
        Http::assertSentCount(1);
    }

    public function test_an_unexpected_response_is_not_mistaken_for_no_matches(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response(['unexpected' => []])]);

        $response = $this->getJson(route('stops.search', ['text' => 'Rotterdam']));

        $response->assertServiceUnavailable()->assertJsonPath('message', 'Zoeken is tijdelijk niet beschikbaar. Probeer het opnieuw.');
        Http::assertSentCount(1);
    }
}
