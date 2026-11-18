<?php

namespace Tests\Feature;

use App\Models\Stop;
use App\Models\StopIdentifier;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StopSelectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    public function test_search_writes_nothing_and_only_the_clicked_result_is_saved(): void
    {
        $suggestions = $this->search([
            $this->rawStop('nl_clicked', 'Rotterdam, Rotterdam Centraal'),
            $this->rawStop('nl_unclicked', 'Rotterdam, Blaak'),
        ]);

        $this->assertDatabaseCount('stops', 0);
        $this->assertDatabaseCount('stop_identifiers', 0);

        $response = $this->postJson(route('stops.select'), ['selection' => $suggestions[0]['selection']]);

        $response->assertOk()->assertJsonPath('data.name', 'Rotterdam Centraal');
        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 1);
        $this->assertDatabaseHas('stops', [
            'id' => $response->json('data.id'), 'name' => 'Rotterdam Centraal',
            'normalized_name' => 'rotterdam centraal', 'country_code' => 'NL',
        ]);
        $this->assertDatabaseHas('stop_identifiers', [
            'stop_id' => $response->json('data.id'), 'source' => 'transitous',
            'external_id' => 'nl_clicked', 'name' => 'Rotterdam, Rotterdam Centraal',
        ]);
        $this->assertDatabaseMissing('stop_identifiers', ['external_id' => 'nl_unclicked']);
        Http::assertSentCount(1);
    }

    public function test_repeated_clicks_reuse_the_existing_identifier_without_overwriting_the_stop(): void
    {
        $stop = Stop::factory()->create(['name' => 'Bewaarde stationsnaam']);
        StopIdentifier::factory()->for($stop)->create(['external_id' => 'nl_known']);
        $suggestion = $this->search([$this->rawStop('nl_known', 'Andere bronnaam')])[0];

        $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']])
            ->assertOk()->assertJsonPath('data.id', $stop->id)->assertJsonPath('data.name', 'Bewaarde stationsnaam');
        $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']])
            ->assertOk()->assertJsonPath('data.id', $stop->id);

        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 1);
        Http::assertSentCount(1);
    }

    public function test_new_source_identifier_links_to_one_nearby_matching_stop(): void
    {
        $stop = Stop::factory()->create();
        StopIdentifier::factory()->for($stop)->create(['external_id' => 'rail_existing']);
        $suggestion = $this->search([$this->rawStop('metro_new', 'Rotterdam, Rotterdam Centraal', 51.923954, 4.469997)])[0];

        $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']])
            ->assertOk()->assertJsonPath('data.id', $stop->id);

        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 2);
        $this->assertDatabaseHas('stop_identifiers', ['external_id' => 'metro_new', 'stop_id' => $stop->id]);
    }

    #[DataProvider('countrySuffixSelectionOrders')]
    public function test_country_suffix_and_repeated_city_link_to_the_same_stop_in_either_order(bool $reverse): void
    {
        $stops = [
            $this->rawStop('be-sncb_8400530', 'Rotterdam Centraal (NL)', 51.924847, 4.469313),
            $this->rawStop('nl-OpenOV_NL:S:31008000', 'Rotterdam, Rotterdam Centraal', 51.923954, 4.469997),
        ];
        $suggestions = $this->search($reverse ? array_reverse($stops) : $stops);

        $first = $this->postJson(route('stops.select'), ['selection' => $suggestions[0]['selection']]);
        $first->assertOk()->assertJsonPath('data.name', 'Rotterdam Centraal');
        $this->postJson(route('stops.select'), ['selection' => $suggestions[1]['selection']])
            ->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 2);
        $this->assertDatabaseHas('stops', [
            'id' => $first->json('data.id'), 'name' => 'Rotterdam Centraal',
            'normalized_name' => 'rotterdam centraal', 'country_code' => 'NL',
        ]);
        $this->assertDatabaseHas('stop_identifiers', [
            'stop_id' => $first->json('data.id'), 'external_id' => 'be-sncb_8400530', 'name' => 'Rotterdam Centraal (NL)',
        ]);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{bool}> */
    public static function countrySuffixSelectionOrders(): array
    {
        return ['SNCB first' => [false], 'OpenOV first' => [true]];
    }

    #[DataProvider('separateStops')]
    public function test_distinct_stops_are_not_automatically_linked(string $name, string $country, float $latitude, float $longitude): void
    {
        $existing = Stop::factory()->create();
        $raw = $this->rawStop('new_source', $name, $latitude, $longitude);
        $raw['country'] = $country;
        $suggestion = $this->search([$raw])[0];

        $response = $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']]);

        $response->assertOk();
        $this->assertNotSame($existing->id, $response->json('data.id'));
        $this->assertDatabaseCount('stops', 2);
    }

    /** @return array<string, array{string, string, float, float}> */
    public static function separateStops(): array
    {
        return [
            'Amsterdam' => ['Amsterdam Centraal', 'NL', 52.3791, 4.9],
            'same name far away' => ['Rotterdam Centraal', 'NL', 52.3791, 4.9],
            'same latitude far longitude' => ['Rotterdam Centraal', 'NL', 51.9248, 5.0],
            'just outside 250 meters' => ['Rotterdam Centraal', 'NL', 51.9271, 4.468769],
            'different country' => ['Rotterdam Centraal', 'BE', 51.9248, 4.468769],
            'Blijdorpzijde' => ['Rotterdam, Rotterdam Centraal Blijdorpzijde', 'NL', 51.92587, 4.467734],
        ];
    }

    public function test_a_matching_stop_just_inside_250_meters_is_linked(): void
    {
        $stop = Stop::factory()->create();
        $suggestion = $this->search([$this->rawStop('within_range', 'Rotterdam Centraal', 51.9270, 4.468769)])[0];

        $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']])
            ->assertOk()->assertJsonPath('data.id', $stop->id);
        $this->assertDatabaseCount('stops', 1);
    }

    public function test_ambiguous_candidates_result_in_a_separate_stop(): void
    {
        Stop::factory()->count(2)->create();
        $suggestion = $this->search([$this->rawStop('ambiguous')])[0];

        $response = $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']]);

        $response->assertOk();
        $this->assertDatabaseCount('stops', 3);
        $this->assertDatabaseHas('stop_identifiers', ['external_id' => 'ambiguous', 'stop_id' => $response->json('data.id')]);
    }

    public function test_expired_selection_is_rejected_without_writes(): void
    {
        $this->freezeTime();
        $suggestion = $this->search([$this->rawStop('expired')])[0];
        $this->travel(16)->minutes();

        $this->postJson(route('stops.select'), ['selection' => $suggestion['selection']])
            ->assertUnprocessable()->assertJsonValidationErrors('selection')
            ->assertJsonPath('errors.selection.0', 'Deze haltekeuze is ongeldig of verlopen. Zoek de halte opnieuw.');

        $this->assertDatabaseCount('stops', 0);
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_forged_selection_is_rejected_without_writes(): void
    {
        Http::preventStrayRequests();

        $this->postJson(route('stops.select'), ['selection' => 'forged', 'name' => 'Fake stop', 'lat' => 51.9, 'lon' => 4.4])
            ->assertUnprocessable()->assertJsonValidationErrors('selection');

        $this->assertDatabaseCount('stops', 0);
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertNothingSent();
    }

    public function test_search_does_not_offer_a_selection_with_missing_or_invalid_coordinates(): void
    {
        $invalid = $this->rawStop('out_of_bounds');
        $invalid['lat'] = 100;
        $missing = $this->rawStop('missing');
        unset($missing['lon']);

        $this->assertSame([], $this->search([$invalid, $missing]));
        $this->assertDatabaseCount('stops', 0);
        Http::assertSentCount(1);
    }

    public function test_refreshing_a_board_does_not_register_a_stop(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response([
            'place' => ['name' => 'Rotterdam Centraal'], 'stopTimes' => [],
        ])]);

        $this->get(route('departures.index', ['stopId' => 'unregistered']))->assertOk();

        $this->assertDatabaseCount('stops', 0);
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertSentCount(1);
    }

    /**
     * @param  array<int, array<string, mixed>>  $stops
     * @return array<int, array<string, mixed>>
     */
    private function search(array $stops): array
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v1/geocode*' => Http::response($stops)]);

        return $this->getJson(route('stops.search', ['text' => 'Rotterdam']))
            ->assertOk()->json('data');
    }

    /** @return array{type: string, id: string, name: string, country: string, lat: float, lon: float} */
    private function rawStop(string $id, string $name = 'Rotterdam Centraal', float $latitude = 51.9248, float $longitude = 4.468769): array
    {
        return ['type' => 'STOP', 'id' => $id, 'name' => $name, 'country' => 'NL', 'lat' => $latitude, 'lon' => $longitude];
    }
}
