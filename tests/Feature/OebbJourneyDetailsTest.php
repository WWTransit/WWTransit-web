<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OebbJourneyDetailsTest extends TestCase
{
    public function test_planner_links_to_full_journey_and_distinguishes_transfers_from_walking(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::sequence()
            ->push(json_encode(['journeys' => [$this->journey()]]))
            ->push(json_encode(['journey' => $this->journey()])),
        ]);
        $search = ['from' => 'a', 'to' => 'd', 'fromName' => 'Station A', 'toName' => 'Station D', 'dateTime' => '2026-11-29T10:00'];

        $results = $this->get(route('oebb-planner.index', $search));
        $reference = $results->viewData('journeys')[0]['reference'];
        $url = route('oebb-planner.show', ['journey' => $reference]);

        $results->assertOk()->assertSee('href="'.e($url).'"', false)
            ->assertSeeText('IC 1')->assertSeeText('IC 2')->assertSeeText('Lopen')->assertSeeText('Overstappen in Station B')
            ->assertSeeText('15 min overstaptijd')->assertDontSee('test-refresh-token', false)
            ->assertDontSeeText('Tussenstations tonen');
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{16}$/', $reference);

        $details = $this->get($url);

        $details->assertOk()->assertSeeText('De volledige reis op de kaart')->assertSeeText('1 overstap')
            ->assertSeeText('Overstappen in Station B')->assertSeeText('15 min overstaptijd')
            ->assertSeeText('5 min lopen')->assertSeeText('400 meter')
            ->assertSeeText('Gestippelde lijnen')->assertSee('href="'.e(route('oebb-planner.index', $search)).'"', false);
        $map = $details->viewData('map');
        $this->assertCount(3, $map['segments']);
        $this->assertSame(false, $map['segments'][0]['approximate']);
        $this->assertSame(true, $map['segments'][1]['approximate']);
        $this->assertSame(true, $map['segments'][2]['walking']);
        $this->assertSame([52.0, 4.0], $map['segments'][0]['coordinates'][0]);
        $this->assertCount(4, $map['stations']);
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    public function test_refresh_fetches_the_same_journey_again_without_replanning(): void
    {
        $this->cacheSelection();
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journey' => $this->journey()])]);
        $url = route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']);

        $this->get($url)->assertOk()->assertSee('href="'.e($url).'"', false);
        $this->get($url)->assertOk();

        Process::assertRanTimes(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token'], 2);
    }

    public function test_generated_short_link_expires_after_24_hours(): void
    {
        $this->freezeTime();
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journeys' => [$this->journey()]])]);
        $search = ['from' => 'a', 'fromName' => 'Station A', 'to' => 'd', 'toName' => 'Station D'];
        $response = $this->get(route('oebb-planner.index', $search));
        $reference = $response->viewData('journeys')[0]['reference'];

        $this->travel(25)->hours();
        $this->get(route('oebb-planner.show', ['journey' => $reference]))->assertGone()
            ->assertSeeText('Deze reislink is verlopen')->assertSeeText('Opnieuw plannen');

        Process::assertDidntRun(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    public function test_missing_reference_does_not_contact_oebb(): void
    {
        Process::fake();

        $this->get(route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']))->assertGone()->assertSeeText('Plan je reis opnieuw.');

        Process::assertNothingRan();
    }

    public function test_missing_coordinates_show_details_without_a_map_and_names_are_escaped(): void
    {
        $this->cacheSelection();
        $journey = $this->journey();
        $journey['legs'] = [$journey['legs'][0]];
        unset($journey['legs'][0]['origin']['location'], $journey['legs'][0]['destination']['location'], $journey['legs'][0]['polyline']);
        $journey['legs'][0]['origin']['name'] = '<script>alert(1)</script>';
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journey' => $journey])]);

        $this->get(route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']))->assertOk()
            ->assertSeeText('geen kaartcoördinaten beschikbaar')->assertDontSee('data-journey-map=', false)
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    #[DataProvider('unavailableJourneys')]
    public function test_unavailable_journey_shows_a_retry_link(string $output, int $exitCode): void
    {
        $this->cacheSelection();
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::result(output: $output, exitCode: $exitCode)]);
        $url = route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']);

        $this->get($url)->assertServiceUnavailable()->assertSeeText('De reisdetails zijn tijdelijk niet beschikbaar.')
            ->assertSee('href="'.e($url).'"', false);

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    public static function unavailableJourneys(): array
    {
        return ['failed process' => ['', 1], 'invalid json' => ['invalid', 0], 'missing journey' => ['{}', 0]];
    }

    public function test_intermediate_stations_show_arrival_departure_realtime_platforms_and_cancellations_within_the_selected_leg(): void
    {
        $this->cacheSelection();
        $journey = $this->journey();
        $leg = $journey['legs'][0];
        $journey['legs'][0]['stopovers'] = [
            ['stop' => ['id' => 'before', 'name' => 'Buiten het reisdeel voor vertrek'], 'plannedDeparture' => '2026-11-29T09:50:00+01:00'],
            ['stop' => $leg['origin'], 'plannedDeparture' => $leg['departure']],
            ['stop' => ['id' => 'middle', 'name' => '<script>Tussenstation</script>'],
                'plannedArrival' => '2026-11-29T10:20:00+01:00', 'arrival' => '2026-11-29T10:22:00+01:00', 'arrivalDelay' => 120,
                'plannedDeparture' => '2026-11-29T10:21:00+01:00', 'departure' => '2026-11-29T10:24:00+01:00', 'departureDelay' => 180,
                'arrivalPlatform' => '5', 'plannedArrivalPlatform' => '3', 'departurePlatform' => '6', 'plannedDeparturePlatform' => '4'],
            ['stop' => ['id' => 'early', 'name' => 'Eerder vertrek'],
                'plannedDeparture' => '2026-11-29T10:30:00+01:00', 'departure' => '2026-11-29T10:29:00+01:00', 'departureDelay' => -60],
            ['stop' => ['id' => 'scheduled', 'name' => 'Alleen gepland'],
                'plannedDeparture' => '2026-11-29T10:35:00+01:00', 'departure' => '2026-11-29T10:35:00+01:00', 'departureDelay' => null],
            ['stop' => ['id' => 'cancelled', 'name' => 'Vervallen tussenstation'], 'cancelled' => true,
                'plannedArrival' => '2026-11-29T10:40:00+01:00', 'arrival' => '2026-11-29T10:45:00+01:00', 'arrivalDelay' => 300],
            ['stop' => ['id' => 'unknown', 'name' => 'Zonder tijden']],
            ['stop' => $leg['destination'], 'plannedArrival' => $leg['arrival']],
            ['stop' => ['id' => 'after', 'name' => 'Buiten het reisdeel na aankomst'], 'plannedDeparture' => '2026-11-29T11:10:00+01:00'],
        ];
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journey' => $journey])]);

        $response = $this->get(route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']));

        $response->assertOk()->assertSeeText('Tussenstations tonen')->assertSeeText('10:20')->assertSeeText('10:22')
            ->assertSeeText('10:21')->assertSeeText('10:24')->assertSeeText('+2 min')->assertSeeText('+3 min')
            ->assertSeeText('Aank.: 5')->assertSeeText('Vert.: 6')->assertSeeText('Was 3')->assertSeeText('Was 4')
            ->assertSeeText('Deze halte vervalt')->assertSeeText('Geen tijden beschikbaar')
            ->assertSee('<script>Tussenstation</script>')->assertDontSee('<script>Tussenstation</script>', false)
            ->assertDontSeeText('Buiten het reisdeel voor vertrek')->assertDontSeeText('Buiten het reisdeel na aankomst');
        $stops = $response->viewData('journey')['legs'][0]['stops'];
        $this->assertCount(5, $stops);
        $this->assertSame('early', $stops[1]['departure']['status_class']);
        $this->assertSame('scheduled', $stops[2]['departure']['status_class']);
        $this->assertSame('cancelled', $stops[3]['arrival']['status_class']);
        $this->assertSame('10:40', $stops[3]['arrival']['expected']->format('H:i'));
        $this->assertSame(2, substr_count($response->getContent(), 'Tussenstations tonen'));
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    public function test_empty_and_unavailable_stop_lists_have_distinct_messages(): void
    {
        $this->cacheSelection();
        $journey = $this->journey();
        $journey['legs'][0]['stopovers'] = [];
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journey' => $journey])]);

        $response = $this->get(route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']));

        $response->assertOk()->assertSeeText('Dit reisdeel heeft geen tussenstations')
            ->assertSeeText('Voor dit reisdeel zijn geen tussenhaltes aangeleverd.');
        $this->assertSame([], $response->viewData('journey')['legs'][0]['stops']);
        $this->assertNull($response->viewData('journey')['legs'][2]['stops']);
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    public function test_cancelled_train_marks_its_intermediate_stations_as_cancelled(): void
    {
        $this->cacheSelection();
        $journey = $this->journey();
        $journey['legs'][0]['cancelled'] = true;
        $journey['legs'][0]['stopovers'] = [[
            'stop' => ['id' => 'middle', 'name' => 'Tussenstation'],
            'plannedDeparture' => '2026-11-29T10:30:00+01:00',
            'departure' => '2026-11-29T10:30:00+01:00', 'departureDelay' => 0,
        ]];
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['journey' => $journey])]);

        $response = $this->get(route('oebb-planner.show', ['journey' => 'abcdefghijklmnop']));

        $response->assertOk()->assertSeeText('Deze halte vervalt');
        $this->assertSame('cancelled', $response->viewData('journey')['legs'][0]['stops'][0]['departure']['status_class']);
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'journey', 'test-refresh-token']);
    }

    private function cacheSelection(): void
    {
        Cache::put('oebb:journey:abcdefghijklmnop', ['refresh_token' => 'test-refresh-token', 'search' => []], 86400);
    }

    /**
     * @return array<string, mixed>
     */
    private function journey(): array
    {
        $a = ['id' => 'a', 'name' => 'Station A', 'location' => ['latitude' => 52.0, 'longitude' => 4.0]];
        $b = ['id' => 'b', 'name' => 'Station B', 'location' => ['latitude' => 52.1, 'longitude' => 4.1]];
        $c = ['id' => 'c', 'name' => 'Station C', 'location' => ['latitude' => 52.2, 'longitude' => 4.2]];
        $d = ['id' => 'd', 'name' => 'Station D', 'location' => ['latitude' => 52.21, 'longitude' => 4.21]];

        return ['refreshToken' => 'test-refresh-token', 'legs' => [
            ['origin' => $a, 'destination' => $b, 'line' => ['name' => 'IC 1'],
                'departure' => '2026-11-29T10:00:00+01:00', 'arrival' => '2026-11-29T11:00:00+01:00',
                'polyline' => ['features' => [
                    ['geometry' => ['type' => 'Point', 'coordinates' => [4.0, 52.0]]],
                    ['geometry' => ['type' => 'Point', 'coordinates' => [4.05, 52.05]]],
                    ['geometry' => ['type' => 'Point', 'coordinates' => [4.1, 52.1]]],
                ]]],
            ['origin' => $b, 'destination' => $b, 'walking' => true,
                'departure' => '2026-11-29T11:00:00+01:00', 'arrival' => '2026-11-29T11:00:00+01:00'],
            ['origin' => $b, 'destination' => $c, 'line' => ['name' => 'IC 2'],
                'departure' => '2026-11-29T11:15:00+01:00', 'arrival' => '2026-11-29T12:00:00+01:00'],
            ['origin' => $c, 'destination' => $d, 'walking' => true, 'distance' => 400,
                'departure' => '2026-11-29T12:00:00+01:00', 'arrival' => '2026-11-29T12:05:00+01:00'],
        ]];
    }
}
