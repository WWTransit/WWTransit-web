<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OebbJourneyPlannerTest extends TestCase
{
    public function test_planner_shows_station_fields_without_starting_node(): void
    {
        Process::fake();

        $this->get(route('oebb-planner.index'))->assertOk()->assertSeeText('Plan mijn reis')
            ->assertSee('name="fromName"', false)->assertSee('name="toName"', false);

        Process::assertNothingRan();
    }

    public function test_station_suggestions_only_return_unique_stops_and_station_names(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['locations' => [
            ['type' => 'stop', 'id' => '8103000', 'name' => 'Wien Hbf'],
            ['type' => 'station', 'id' => '8103000', 'name' => 'Duplicate'],
            ['type' => 'location', 'id' => 'poi', 'name' => 'Hotel'],
            ['type' => 'stop', 'id' => '8100002', 'name' => 'Salzburg Hbf'],
            null,
        ]])]);

        $this->getJson(route('oebb-planner.locations', ['text' => 'Wien']))->assertOk()->assertExactJson(['data' => [
            ['id' => '8103000', 'name' => 'Wien Hbf'],
            ['id' => '8100002', 'name' => 'Salzburg Hbf'],
        ]]);

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'locations', 'Wien']);
    }

    public function test_planner_shows_transfers_walking_cancellations_and_available_realtime_across_midnight(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journeys' => [['legs' => [
            $this->leg(),
            ['origin' => ['name' => 'Linz Hbf'], 'destination' => ['name' => 'Linz overstapperron'],
                'walking' => true, 'departure' => '2026-11-29T23:50:00+01:00', 'arrival' => '2026-11-29T23:55:00+01:00'],
            array_replace($this->leg(), [
                'origin' => ['name' => 'Linz overstapperron'], 'destination' => ['name' => '<script>Salzburg</script>'],
                'line' => ['name' => 'RJ 62'], 'cancelled' => true,
                'plannedDeparture' => '2026-11-29T23:59:00+01:00', 'departure' => null,
                'plannedArrival' => '2026-11-30T00:30:00+01:00', 'arrival' => null,
            ]),
        ]]]])]);

        $response = $this->get(route('oebb-planner.index', $this->search()));

        $response->assertOk()->assertSeeText('1 overstap')->assertSeeText('Lopen')
            ->assertSeeText('29-11-2026')->assertSeeText('30-11-2026')->assertSeeText('1 uur 27 min')
            ->assertSeeText('23:03')->assertSeeText('gepland 23:00')->assertSeeText('Actueel')
            ->assertSeeText('Gepland')->assertSeeText('Perron 4')->assertSeeText('Uitgevallen')
            ->assertSee('<script>Salzburg</script>')->assertDontSee('<script>Salzburg</script>', false);
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journeys', '8103000', '8100002', '2026-11-29T23:00:00+01:00']);
    }

    public function test_direct_journey_without_realtime_is_shown_as_planned(): void
    {
        $leg = $this->leg();
        $leg['departureDelay'] = null;
        $leg['departure'] = $leg['plannedDeparture'];
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journeys' => [['legs' => [$leg]]]])]);

        $this->get(route('oebb-planner.index', $this->search()))->assertOk()
            ->assertSeeText('Rechtstreeks')->assertSeeText('Gepland')->assertDontSeeText('Actueel');

        Process::assertRanTimes(['node', resource_path('js/oebb-hafas.js'), 'journeys', '8103000', '8100002', '2026-11-29T23:00:00+01:00'], 1);
    }

    public function test_no_journeys_shows_a_helpful_message(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => '{"journeys":[]}']);

        $this->get(route('oebb-planner.index', $this->search()))->assertOk()->assertSeeText('Geen reizen gevonden.');

        Process::assertRanTimes(['node', resource_path('js/oebb-hafas.js'), 'journeys', '8103000', '8100002', '2026-11-29T23:00:00+01:00'], 1);
    }

    #[DataProvider('invalidSearches')]
    public function test_invalid_search_is_rejected_before_starting_node(array $query, string $field): void
    {
        Process::fake();

        $this->getJson(route('oebb-planner.index', $query))->assertUnprocessable()->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }

    public static function invalidSearches(): array
    {
        return [
            'typed name without selected station' => [['fromName' => 'Wien'], 'from'],
            'missing destination' => [['from' => '8103000', 'fromName' => 'Wien'], 'to'],
            'same stations' => [['from' => '8103000', 'to' => '8103000', 'fromName' => 'Wien', 'toName' => 'Wien'], 'to'],
            'array station' => [['from' => ['8103000']], 'from'],
            'invalid date' => [['dateTime' => 'yesterday'], 'dateTime'],
        ];
    }

    public function test_short_station_query_is_rejected_before_starting_node(): void
    {
        Process::fake();

        $this->getJson(route('oebb-planner.locations', ['text' => 'Wi']))->assertUnprocessable()->assertJsonValidationErrors('text');

        Process::assertNothingRan();
    }

    #[DataProvider('failedJourneyResponses')]
    public function test_invalid_or_failed_journey_response_shows_an_unavailable_message(string $output, int $exitCode): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::result(output: $output, exitCode: $exitCode)]);

        $this->get(route('oebb-planner.index', $this->search()))->assertServiceUnavailable()
            ->assertSeeText('De reisplanner is tijdelijk niet beschikbaar.');

        Process::assertRanTimes(['node', resource_path('js/oebb-hafas.js'), 'journeys', '8103000', '8100002', '2026-11-29T23:00:00+01:00'], 1);
    }

    public static function failedJourneyResponses(): array
    {
        return [
            'process failure' => ['', 1],
            'invalid json' => ['invalid', 0],
            'missing journeys' => ['{}', 0],
            'empty legs' => ['{"journeys":[{"legs":[]}]}', 0],
            'missing leg times' => ['{"journeys":[{"legs":[{"origin":{"name":"Wien"},"destination":{"name":"Salzburg"}}]}]}', 0],
        ];
    }

    public function test_station_search_failure_returns_a_service_unavailable_message(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::result(exitCode: 1)]);

        $this->getJson(route('oebb-planner.locations', ['text' => 'Wien']))->assertServiceUnavailable()
            ->assertJsonPath('message', 'Stations zoeken is tijdelijk niet beschikbaar.');

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'locations', 'Wien']);
    }

    /**
     * @return array{from: string, to: string, fromName: string, toName: string, dateTime: string}
     */
    private function search(): array
    {
        return ['from' => '8103000', 'to' => '8100002', 'fromName' => 'Wien Hbf', 'toName' => 'Salzburg Hbf', 'dateTime' => '2026-11-29T23:00'];
    }

    /**
     * @return array<string, mixed>
     */
    private function leg(): array
    {
        return [
            'origin' => ['name' => 'Wien Hbf'], 'destination' => ['name' => 'Linz Hbf'],
            'line' => ['name' => 'RJ 60'],
            'plannedDeparture' => '2026-11-29T23:00:00+01:00', 'departure' => '2026-11-29T23:03:00+01:00',
            'departureDelay' => 180, 'departurePlatform' => '4',
            'plannedArrival' => '2026-11-29T23:50:00+01:00', 'arrival' => '2026-11-29T23:50:00+01:00',
            'arrivalDelay' => null,
        ];
    }
}
