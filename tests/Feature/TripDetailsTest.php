<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TripDetailsTest extends TestCase
{
    public function test_trip_supplies_route_geometry_and_stops_to_the_map_and_selectors(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['from'] += ['lat' => 51.8, 'lon' => 4.6];
        $leg['intermediateStops'][0] += ['lat' => 51.9, 'lon' => 4.5];
        $leg['to'] += ['lat' => 52.0, 'lon' => 4.3];
        $leg['legGeometry'] = ['points' => 'example-polyline', 'precision' => 6, 'length' => 3];
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('Van halte')->assertSeeText('Naar halte')->assertSeeText('Toon traject')
            ->assertSee('data-trip-map=', false)->assertSee('data-route-controls disabled', false);
        $this->assertSame([
            'geometry' => ['points' => 'example-polyline', 'precision' => 6, 'length' => 3],
            'stops' => [
                ['name' => 'Beginhalte', 'coordinates' => [51.8, 4.6]],
                ['name' => 'Tussenhalte', 'coordinates' => [51.9, 4.5]],
                ['name' => 'Eindhalte', 'coordinates' => [52.0, 4.3]],
            ],
        ], $response->viewData('legs')[0]['map']);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $options = $xpath->query('//select[@data-route-destination]/option');
        $this->assertSame(['0', '1', '2'], array_map(fn (\DOMElement $option): string => $option->getAttribute('value'), iterator_to_array($options)));
        $this->assertTrue($options->item(2)->hasAttribute('selected'));
        Http::assertSent(fn (Request $request): bool => $request['detailedLegs'] === 'true');
    }

    public function test_trip_details_remain_available_when_geometry_and_stop_coordinates_are_missing(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$this->leg()]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('Beginhalte')->assertSeeText('Tussenhalte')->assertSeeText('Eindhalte');
        $map = $response->viewData('legs')[0]['map'];
        $this->assertNull($map['geometry']);
        $this->assertSame([null, null, null], array_column($map['stops'], 'coordinates'));
        Http::assertSentCount(1);
    }

    public function test_selected_board_date_time_is_preserved_in_the_return_and_refresh_links(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$this->leg()]])]);
        $query = ['tripId' => 'test-trip', 'stopId' => 'selected-stop', 'tz' => 'Europe/Amsterdam', 'mode' => 'REGIONAL_RAIL', 'dateTime' => '2026-11-28T14:00'];

        $response = $this->get(route('trips.show', $query));

        $response->assertOk()->assertSee('href="'.e(route('trips.show', $query)).'"', false)
            ->assertSee('href="'.e(route('departures.index', ['stopId' => 'selected-stop', 'tz' => 'Europe/Amsterdam', 'mode' => 'REGIONAL_RAIL', 'dateTime' => '2026-11-28T14:00'])).'"', false);
        Http::assertSent(fn (Request $request): bool => $request['tripId'] === 'test-trip' && ! isset($request['dateTime']));
    }

    public function test_board_links_to_trip_details_and_preserves_the_selected_stop_timezone_and_mode(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [[
            'tripId' => 'dated:trip/with+special?characters',
            'mode' => 'BUS', 'headsign' => 'Eindhalte',
            'place' => ['name' => 'Beginhalte', 'scheduledDeparture' => '2026-11-27T12:05:00Z'],
        ]]])]);

        $response = $this->get(route('departures.index', ['stopId' => 'selected-stop', 'tz' => 'Europe/London', 'mode' => 'BUS']));

        $response->assertOk()->assertSee('href="'.e(route('trips.show', [
            'tripId' => 'dated:trip/with+special?characters', 'stopId' => 'selected-stop', 'tz' => 'Europe/London', 'mode' => 'BUS',
        ])).'"', false);
        Http::assertSentCount(1);
    }

    public function test_trip_shows_all_stops_with_separate_arrival_departure_and_changed_platform(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['intermediateStops'][0] = array_replace($leg['intermediateStops'][0], [
            'arrival' => '2026-11-27T12:12:00Z', 'arrivalTimestampReason' => 'PREDICTED',
            'departure' => '2026-11-27T12:13:00Z', 'departureTimestampReason' => 'PROPAGATED',
            'track' => '5', 'scheduledTrack' => '3',
        ]);
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', [
            'tripId' => 'trip/with+special?characters', 'stopId' => 'selected-stop', 'tz' => 'Europe/Amsterdam', 'mode' => 'BUS',
        ]));

        $response->assertOk()->assertSeeTextInOrder(['Beginhalte', 'Tussenhalte', 'Eindhalte'])
            ->assertSeeText('13:12')->assertSeeText('13:13')
            ->assertSeeText('Gepland 13:10')->assertSeeText('+2 min')->assertSeeText('Was 3')
            ->assertSee('href="'.e(route('departures.index', ['stopId' => 'selected-stop', 'tz' => 'Europe/Amsterdam', 'mode' => 'BUS'])).'"', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.transitous.org/api/v6/trip?')
            && $request['tripId'] === 'trip/with+special?characters'
            && $request['language'] === 'nl'
            && $request['detailedLegs'] === 'true'
            && $request->hasHeader('User-Agent', config('services.transitous.user_agent')));
    }

    #[DataProvider('timeInformation')]
    public function test_each_stop_event_uses_its_own_realtime_information(?string $reason, string $actual, string $expectedTime, string $expectedStatus): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['realTime'] = true;
        $leg['intermediateStops'][0]['arrival'] = $actual;
        $leg['intermediateStops'][0]['arrivalTimestampReason'] = $reason;
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText($expectedStatus);
        $arrival = $response->viewData('legs')[0]['stops'][1]['arrival'];
        $this->assertSame($expectedTime, $arrival['expected']->format('H:i:s'));
        $this->assertSame($expectedStatus, $arrival['status']);
        $this->assertSame('Gepland', $response->viewData('legs')[0]['stops'][1]['departure']['status']);
        Http::assertSentCount(1);
    }

    public static function timeInformation(): array
    {
        return [
            'predicted on time' => ['PREDICTED', '2026-11-27T12:10:00Z', '13:10:00', 'Op tijd'],
            'observed early' => ['OBSERVED', '2026-11-27T12:08:30Z', '13:08:30', '−2 min'],
            'propagated seconds late' => ['PROPAGATED', '2026-11-27T12:10:30Z', '13:10:30', '+30 sec'],
            'no realtime' => ['NO_RT_DATA', '2026-11-27T12:15:00Z', '13:10:00', 'Gepland'],
            'inconsistent realtime' => ['INCONSISTENT_RT', '2026-11-27T12:15:00Z', '13:10:00', 'Gepland'],
            'missing reason' => [null, '2026-11-27T12:15:00Z', '13:10:00', 'Gepland'],
        ];
    }

    #[DataProvider('stopTimeLayouts')]
    public function test_stop_times_are_combined_only_when_equal_without_a_deviation(string $departureTime, ?string $arrivalExpected, ?string $departureExpected, array $labels): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['intermediateStops'][0]['scheduledDeparture'] = $departureTime;

        if ($arrivalExpected !== null) {
            $leg['intermediateStops'][0]['arrival'] = $arrivalExpected;
            $leg['intermediateStops'][0]['arrivalTimestampReason'] = 'PREDICTED';
        }

        if ($departureExpected !== null) {
            $leg['intermediateStops'][0]['departure'] = $departureExpected;
            $leg['intermediateStops'][0]['departureTimestampReason'] = 'PREDICTED';
        }

        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $rows = $xpath->query('//tbody/tr[2]/td[1]//div[@aria-label]');
        $this->assertSame($labels, array_map(fn (\DOMElement $row): string => $row->getAttribute('aria-label'), iterator_to_array($rows)));
        Http::assertSentCount(1);
    }

    public static function stopTimeLayouts(): array
    {
        return [
            'equal scheduled times' => ['2026-11-27T12:10:00Z', null, null, ['Aank./vert.']],
            'equal on time' => ['2026-11-27T12:10:00Z', '2026-11-27T12:10:00Z', '2026-11-27T12:10:00Z', ['Aank./vert.']],
            'different scheduled times' => ['2026-11-27T12:11:00Z', null, null, ['Aank.', 'Vert.']],
            'equal times with delay' => ['2026-11-27T12:10:00Z', '2026-11-27T12:12:00Z', '2026-11-27T12:12:00Z', ['Aank.', 'Vert.']],
            'equal times running early' => ['2026-11-27T12:10:00Z', '2026-11-27T12:09:00Z', '2026-11-27T12:09:00Z', ['Aank.', 'Vert.']],
            'different realtime times' => ['2026-11-27T12:10:00Z', '2026-11-27T12:12:00Z', '2026-11-27T12:13:00Z', ['Aank.', 'Vert.']],
            'only arrival has realtime' => ['2026-11-27T12:10:00Z', '2026-11-27T12:10:00Z', null, ['Aank.', 'Vert.']],
            'same clock time on different dates' => ['2026-11-28T12:10:00Z', null, null, ['Aank.', 'Vert.']],
        ];
    }

    public function test_times_show_planned_and_realtime_side_by_side_with_arrival_above_departure(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['intermediateStops'][0] = array_replace($leg['intermediateStops'][0], [
            'arrival' => '2026-11-27T12:12:00Z', 'arrivalTimestampReason' => 'PREDICTED',
            'departure' => '2026-11-27T12:14:00Z', 'departureTimestampReason' => 'PREDICTED',
        ]);
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $times = $xpath->query('//tbody/tr[2]/td[1]//time');
        $this->assertSame([
            '2026-11-27T13:10:00+01:00', '2026-11-27T13:12:00+01:00',
            '2026-11-27T13:11:00+01:00', '2026-11-27T13:14:00+01:00',
        ], array_map(fn (\DOMElement $time): string => $time->getAttribute('datetime'), iterator_to_array($times)));
        Http::assertSentCount(1);
    }

    public function test_cancelled_stop_keeps_the_planned_time_and_other_stops_remain_available(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['intermediateStops'][0] = array_replace($leg['intermediateStops'][0], [
            'cancelled' => true, 'arrival' => '2026-11-27T12:15:00Z', 'arrivalTimestampReason' => 'PREDICTED',
        ]);
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('Deze halte vervalt')->assertDontSeeText('Deze rit is uitgevallen.');
        $this->assertSame('Uitgevallen', $response->viewData('legs')[0]['stops'][1]['arrival']['status']);
        $this->assertSame('13:10', $response->viewData('legs')[0]['stops'][1]['arrival']['expected']->format('H:i'));
        $this->assertSame(false, $response->viewData('legs')[0]['stops'][0]['cancelled']);
        $response->assertSee('class="trip-time-planned trip-time-cancelled"', false)
            ->assertDontSee('class="trip-time-expected', false);
        Http::assertSentCount(1);
    }

    public function test_cancelled_trip_marks_all_stops_as_cancelled(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [array_replace($this->leg(), ['cancelled' => true])]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('Deze rit is uitgevallen.');
        $this->assertSame([true, true, true], array_column($response->viewData('legs')[0]['stops'], 'cancelled'));
        Http::assertSentCount(1);
    }

    public function test_midnight_trip_keeps_the_departure_date_in_the_heading_and_api_text_is_escaped(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['from']['name'] = '<script>alert("stop")</script>';
        $leg['from']['scheduledDeparture'] = '2026-11-27T22:55:00Z';
        $leg['to']['scheduledArrival'] = '2026-11-27T23:20:00Z';
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('23:55')->assertSeeText('00:20')
            ->assertSeeText('42 naar Eindhalte (27-11-2026)')
            ->assertSee('datetime="2026-11-28T00:20:00+01:00"', false)
            ->assertDontSeeText('27-11 23:55')->assertDontSeeText('28-11 00:20')
            ->assertSee($leg['from']['name'])->assertDontSee($leg['from']['name'], false)
            ->assertSeeText('Onbekend');
        Http::assertSentCount(1);
    }

    public function test_expired_trip_shows_a_not_found_page_with_a_link_to_the_board(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response([], 404)]);

        $response = $this->get(route('trips.show', ['tripId' => 'expired-trip']));

        $response->assertNotFound()->assertSeeText('Deze rit is niet meer beschikbaar.')
            ->assertSeeText('Terug naar de vertrekstaat');
        Http::assertSentCount(1);
    }

    #[DataProvider('tripNames')]
    public function test_heading_adds_the_trip_number_without_duplicates(string $displayName, ?string $tripNumber, string $expectedHeading): void
    {
        Http::preventStrayRequests();
        $leg = array_replace($this->leg(), ['displayName' => $displayName, 'tripShortName' => $tripNumber]);
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $this->assertSame($expectedHeading, $document->getElementsByTagName('h2')->item(0)->textContent);
        Http::assertSentCount(1);
    }

    public static function tripNames(): array
    {
        return [
            'intercity with number' => ['Intercity', '2245', 'Intercity 2245 naar Eindhalte (27-11-2026)'],
            'sprinter with number' => ['Sprinter', ' 4032 ', 'Sprinter 4032 naar Eindhalte (27-11-2026)'],
            'number already included' => ['Intercity 2245', '2245', 'Intercity 2245 naar Eindhalte (27-11-2026)'],
            'number attached to train type' => ['ICE126', '126', 'ICE126 naar Eindhalte (27-11-2026)'],
            'different longer number' => ['Intercity 12245', '2245', 'Intercity 12245 2245 naar Eindhalte (27-11-2026)'],
            'no trip number' => ['Sprinter', null, 'Sprinter naar Eindhalte (27-11-2026)'],
            'empty trip number' => ['Intercity', '', 'Intercity naar Eindhalte (27-11-2026)'],
        ];
    }

    public function test_trip_date_uses_the_local_scheduled_departure_even_when_realtime_moves_to_the_next_day(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        $leg['from'] = [
            'name' => 'Beginhalte', 'scheduledDeparture' => '2026-11-27T23:55:00Z',
            'departure' => '2026-11-28T23:56:00Z', 'departureTimestampReason' => 'PREDICTED',
        ];
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('42 naar Eindhalte (28-11-2026)')->assertDontSeeText('(29-11-2026)');
        Http::assertSentCount(1);
    }

    public function test_trip_date_can_use_the_scheduled_leg_start_when_the_first_stop_has_no_departure_time(): void
    {
        Http::preventStrayRequests();
        $leg = $this->leg();
        unset($leg['from']['scheduledDeparture']);
        $leg['scheduledStartTime'] = '2026-11-27T23:55:00Z';
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$leg]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeText('42 naar Eindhalte (28-11-2026)');
        Http::assertSentCount(1);
    }

    public function test_multiple_trip_legs_are_shown_even_without_intermediate_stops(): void
    {
        Http::preventStrayRequests();
        $continuation = $this->leg();
        $continuation['displayName'] = '43';
        $continuation['headsign'] = 'Verdere eindhalte';
        $continuation['from']['name'] = 'Eindhalte';
        $continuation['to']['name'] = 'Verdere eindhalte';
        unset($continuation['intermediateStops']);
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response(['legs' => [$this->leg(), $continuation]])]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertOk()->assertSeeTextInOrder(['42 naar Eindhalte', 'Beginhalte', 'Tussenhalte', '43 naar Verdere eindhalte']);
        $this->assertSame(['Eindhalte', 'Verdere eindhalte'], array_column($response->viewData('legs')[1]['stops'], 'name'));
        $this->assertNull($response->viewData('legs')[0]['stops'][0]['arrival']);
        $this->assertNull($response->viewData('legs')[0]['stops'][2]['departure']);
        Http::assertSentCount(1);
    }

    #[DataProvider('unavailableTrips')]
    public function test_unavailable_or_malformed_api_response_shows_a_retry_link(mixed $payload, int $status): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::response($payload, $status)]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertServiceUnavailable()->assertSeeText('De ritdetails zijn tijdelijk niet beschikbaar.')
            ->assertSee('href="'.e(route('trips.show', ['tripId' => 'test-trip'])).'"', false);
        Http::assertSentCount(1);
    }

    public static function unavailableTrips(): array
    {
        return [
            'server error' => [[], 500],
            'invalid json' => ['not json', 200],
            'missing legs' => [[], 200],
            'empty legs' => [['legs' => []], 200],
            'invalid leg' => [['legs' => [null]], 200],
            'invalid stop' => [['legs' => [['from' => [], 'to' => []]]], 200],
            'invalid date' => [['legs' => [['from' => ['name' => 'Begin', 'scheduledDeparture' => 'invalid'], 'to' => ['name' => 'Eind']]]], 200],
        ];
    }

    public function test_connection_failure_shows_an_unavailable_page(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/trip*' => Http::failedConnection()]);

        $response = $this->get(route('trips.show', ['tripId' => 'test-trip']));

        $response->assertServiceUnavailable()->assertSeeText('De ritdetails zijn tijdelijk niet beschikbaar.');
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_input_is_rejected_before_contacting_transitous(array $query, string $field): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('trips.show', $query));

        $response->assertUnprocessable()->assertJsonValidationErrors($field);
        Http::assertNothingSent();
    }

    public static function invalidQueries(): array
    {
        return [
            'missing trip' => [[], 'tripId'],
            'array trip' => [['tripId' => ['test']], 'tripId'],
            'long trip' => [['tripId' => str_repeat('a', 2049)], 'tripId'],
            'invalid timezone' => [['tripId' => 'test', 'tz' => 'invalid'], 'tz'],
            'invalid mode' => [['tripId' => 'test', 'mode' => 'plane'], 'mode'],
            'array stop' => [['tripId' => 'test', 'stopId' => ['test']], 'stopId'],
        ];
    }

    private function leg(): array
    {
        return [
            'displayName' => '42', 'headsign' => 'Eindhalte', 'realTime' => false,
            'from' => ['name' => 'Beginhalte', 'scheduledDeparture' => '2026-11-27T12:00:00Z'],
            'intermediateStops' => [[
                'name' => 'Tussenhalte',
                'scheduledArrival' => '2026-11-27T12:10:00Z',
                'scheduledDeparture' => '2026-11-27T12:11:00Z',
            ]],
            'to' => ['name' => 'Eindhalte', 'scheduledArrival' => '2026-11-27T12:20:00Z'],
        ];
    }
}
