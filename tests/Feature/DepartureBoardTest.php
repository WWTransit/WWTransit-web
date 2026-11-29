<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DepartureBoardTest extends TestCase
{
    #[DataProvider('selectedDateTimes')]
    public function test_selected_date_time_is_converted_to_utc_and_shown_in_the_picker(string $dateTime, string $timezone, string $expectedUtc, string $expectedInput): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:34:56Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);
        $url = route('departures.index', ['stopId' => 'test-stop', 'tz' => $timezone, 'mode' => 'REGIONAL_RAIL', 'dateTime' => $dateTime]);

        $response = $this->get($url, ['X-Departure-Board' => '1']);

        $response->assertOk()->assertSee('type="datetime-local"', false)->assertSee('value="'.e($expectedInput).'"', false)
            ->assertSee('data-board-url="'.e($url).'"', false)
            ->assertSee('href="'.e($url).'"', false)
            ->assertSee('href="'.e(route('departures.index', ['stopId' => 'test-stop', 'tz' => $timezone, 'mode' => 'REGIONAL_RAIL'])).'"', false);
        Http::assertSent(fn (Request $request): bool => $request['time'] === $expectedUtc && (int) $request['window'] === 3600);
    }

    public static function selectedDateTimes(): array
    {
        return [
            'Dutch winter time' => ['28-11-2026 14:00', 'Europe/Amsterdam', '2026-11-28T13:00:00+00:00', '2026-11-28T14:00'],
            'Dutch summer time' => ['28-06-2027 14:00', 'Europe/Amsterdam', '2027-06-28T12:00:00+00:00', '2027-06-28T14:00'],
            'different timezone' => ['28-11-2026 14:00', 'Europe/London', '2026-11-28T14:00:00+00:00', '2026-11-28T14:00'],
            'local date differs from UTC' => ['01-01-2027 00:15', 'Europe/Amsterdam', '2026-12-31T23:15:00+00:00', '2027-01-01T00:15'],
            'picker winter time' => ['2026-11-28T14:00', 'Europe/Amsterdam', '2026-11-28T13:00:00+00:00', '2026-11-28T14:00'],
            'picker summer time' => ['2027-06-28T14:00', 'Europe/Amsterdam', '2027-06-28T12:00:00+00:00', '2027-06-28T14:00'],
        ];
    }

    public function test_selected_future_hour_filters_departures_and_is_preserved_in_trip_links(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        $events = [];

        foreach (['before' => '12:59', 'start' => '13:00', 'end' => '14:00', 'after' => '14:01'] as $id => $time) {
            $event = $this->departure($id, $time);
            $event['place']['scheduledDeparture'] = '2026-11-12T'.$time.':00Z';
            $events[] = $event;
        }

        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $events])]);

        $response = $this->get(route('departures.index', ['stopId' => 'test-stop', 'tz' => 'Europe/Amsterdam', 'dateTime' => '12-11-2026 14:00']));

        $response->assertOk()->assertSeeText('12-11-2026 14:00 – 12-11-2026 15:00')
            ->assertSeeText('Opgevraagd om 13:00:00')
            ->assertSee('href="'.e(route('trips.show', ['tripId' => 'start', 'stopId' => 'test-stop', 'tz' => 'Europe/Amsterdam', 'dateTime' => '12-11-2026 14:00'])).'"', false);
        $this->assertSame(['start', 'end'], $response->viewData('departures')->pluck('trip_id')->all());
        Http::assertSentCount(1);
    }

    public function test_empty_date_time_uses_the_current_time_and_clears_the_date_filter(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:34:56Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);

        $response = $this->get(route('departures.index', ['dateTime' => '']));

        $response->assertOk()->assertSee('value="2026-11-11T13:34"', false);
        $this->assertNull($response->viewData('selectedDateTime'));
        $this->assertStringNotContainsString('dateTime', $response->viewData('boardUrl'));
        Http::assertSent(fn (Request $request): bool => $request['time'] === '2026-11-11T12:34:56+00:00');
    }

    #[DataProvider('invalidDateTimes')]
    public function test_invalid_date_time_is_rejected_before_an_api_request(mixed $dateTime): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('departures.index', ['dateTime' => $dateTime]));

        $response->assertUnprocessable()->assertJsonValidationErrors('dateTime')->assertSeeText('datum- en tijdkiezer');
        Http::assertNothingSent();
    }

    public static function invalidDateTimes(): array
    {
        return [
            'impossible picker date' => ['2027-02-31T14:00'],
            'impossible date' => ['31-02-2027 14:00'],
            'invalid hour' => ['28-11-2026 25:00'],
            'no time' => ['28-11-2026'],
            'array instead of text' => [['28-11-2026 14:00']],
            'invalid picker hour' => ['2026-11-28T25:00'],
        ];
    }

    public function test_nonexistent_time_during_the_summer_time_transition_is_rejected(): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('departures.index', ['dateTime' => '2027-03-28T02:30', 'tz' => 'Europe/Amsterdam']));

        $response->assertUnprocessable()->assertJsonValidationErrors('dateTime')
            ->assertSeeText('Dit tijdstip bestaat niet in de gekozen tijdzone.');
        Http::assertNothingSent();
    }

    public function test_invalid_date_time_is_shown_with_the_original_input_in_the_filter_form(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);

        $response = $this->followingRedirects()->from(route('departures.index'))->get(route('departures.index', ['dateTime' => '31-02-2027 14:00']));

        $response->assertOk()->assertSee('value="31-02-2027 14:00"', false)
            ->assertSeeText('Kies een geldige datum en tijd met de datum- en tijdkiezer')
            ->assertSee('aria-invalid="true"', false);
        Http::assertSentCount(1);
    }

    #[DataProvider('transportModes')]
    public function test_board_requests_the_selected_transport_mode_from_transitous(string $mode): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('selected-trip', '12:05', ['mode' => $mode ?: 'BUS']),
        ]])]);
        $url = route('departures.index', ['stopId' => 'test-stop', 'tz' => 'Europe/Amsterdam', 'mode' => $mode]);

        $response = $this->get($url);

        $boardUrl = route('departures.index', ['stopId' => 'test-stop', 'tz' => 'Europe/Amsterdam', 'mode' => $mode === '' ? null : $mode]);
        $response->assertOk()->assertSee('data-board-url="'.e($boardUrl).'"', false)
            ->assertSee('value="'.$mode.'" selected', false)
            ->assertSee('name="stopId" value="test-stop"', false)
            ->assertSee('name="tz" value="Europe/Amsterdam"', false);
        $this->assertSame(['selected-trip'], $response->viewData('departures')->pluck('trip_id')->all());
        Http::assertSent(fn (Request $request): bool => $request['mode'] === ($mode === '' ? 'TRANSIT' : $mode));
    }

    /** @return array<string, array{string}> */
    public static function transportModes(): array
    {
        return [
            'high speed train' => ['HIGHSPEED_RAIL'],
            'intercity train' => ['LONG_DISTANCE'],
            'night train' => ['NIGHT_RAIL'],
            'regional train' => ['REGIONAL_RAIL'],
            'suburban train' => ['SUBURBAN'],
            'metro' => ['SUBWAY'],
            'tram' => ['TRAM'],
            'bus' => ['BUS'],
            'coach' => ['COACH'],
            'ferry' => ['FERRY'],
            'airplane' => ['AIRPLANE'],
            'funicular' => ['FUNICULAR'],
            'aerial lift' => ['AERIAL_LIFT'],
            'on demand' => ['ODM'],
            'ride sharing' => ['RIDE_SHARING'],
            'other' => ['OTHER'],
            'all modes' => [''],
        ];
    }

    public function test_fragment_preserves_the_filter_in_the_refresh_url(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);
        $url = route('departures.index', ['stopId' => 'test-stop', 'tz' => 'Europe/London', 'mode' => 'BUS']);

        $response = $this->get($url, ['X-Departure-Board' => '1']);

        $response->assertOk()->assertSee('data-board-url="'.e($url).'"', false)
            ->assertSee('href="'.e($url).'"', false)
            ->assertSee('value="BUS" selected', false);
        Http::assertSentCount(1);
    }

    public function test_board_explains_when_the_selected_transport_mode_has_no_departures(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);

        $response = $this->get(route('departures.index', ['mode' => 'REGIONAL_RAIL']));

        $response->assertOk()->assertSeeText('Geen vertrekken voor het gekozen vervoersmiddel (Regionale trein / Sprinter)')
            ->assertDontSeeText('Zuidplein');
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidTransportModes')]
    public function test_invalid_transport_mode_is_rejected_before_an_api_request(mixed $mode): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('departures.index', ['mode' => $mode]));

        $response->assertUnprocessable()->assertJsonValidationErrors('mode');
        Http::assertNothingSent();
    }

    /** @return array<string, array{mixed}> */
    public static function invalidTransportModes(): array
    {
        return [
            'unknown mode' => ['plane'],
            'array instead of text' => [['BUS', 'TRAM']],
            'street mode' => ['WALK'],
            'deprecated metro name' => ['METRO'],
        ];
    }

    public function test_board_shows_all_transport_modes_with_live_scheduled_and_cancelled_departures(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('train', '12:15', [
                'mode' => 'REGIONAL_RAIL', 'displayName' => 'Sprinter', 'headsign' => 'Den Haag Centraal', 'realTime' => true,
                'place' => ['departure' => '2026-11-11T12:17:00Z', 'track' => '5', 'scheduledTrack' => '3'],
            ]),
            $this->departure('bus', '12:10', ['headsign' => 'Zuidplein']),
            $this->departure('metro', '12:05', ['mode' => 'SUBWAY', 'displayName' => 'E', 'headsign' => 'Slinge', 'realTime' => true]),
            $this->departure('tram', '12:25', ['mode' => 'TRAM', 'displayName' => '5', 'headsign' => 'Carnisselande', 'tripCancelled' => true]),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()
            ->assertSeeTextInOrder(['Slinge', 'Zuidplein', 'Den Haag Centraal', 'Carnisselande'])
            ->assertSeeText('13:17')
            ->assertSeeText('Gepland 13:15')
            ->assertSeeText('Was 3')
            ->assertSeeText('Trein')
            ->assertSeeText('Bus')
            ->assertSeeText('Tram')
            ->assertSeeText('Metro')
            ->assertSeeText('Op tijd')
            ->assertSeeText('Gepland')
            ->assertSeeText('+2 min')
            ->assertSeeText('Uitgevallen');
        $this->assertSame(4, $response->viewData('departures')->count());

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.transitous.org/api/v6/stoptimes?')
            && $request['stopId'] === 'nl-OpenOV_NL:S:31008000'
            && (int) $request['radius'] === 200
            && (int) $request['window'] === 3600
            && (int) $request['n'] === 0
            && $request['time'] === '2026-11-11T12:00:00+00:00'
            && $request->hasHeader('User-Agent', 'WWTransit/0.1 (+https://wwtransit.app)'));
        Http::assertSentCount(1);
    }

    public function test_board_filters_the_full_hour_by_expected_time_and_includes_both_boundaries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('outside', '13:01'),
            $this->departure('hour-end', '13:00'),
            $this->departure('delayed-outside', '12:59', ['realTime' => true, 'place' => ['departure' => '2026-11-11T13:05:00Z']]),
            $this->departure('past', '11:59'),
            $this->departure('delayed-inside', '11:58', ['realTime' => true, 'place' => ['departure' => '2026-11-11T12:03:00Z']]),
            $this->departure('early-inside', '13:02', ['realTime' => true, 'place' => ['departure' => '2026-11-11T12:59:00Z']]),
            $this->departure('hour-start', '12:00'),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(['hour-start', 'delayed-inside', 'early-inside', 'hour-end'], $response->viewData('departures')->pluck('trip_id')->all());
        Http::assertSentCount(1);
    }

    public function test_identical_trip_events_are_deduplicated_without_removing_a_later_passage(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('same-trip', '12:05'),
            $this->departure('same-trip', '12:05'),
            $this->departure('same-trip', '12:25'),
            $this->departure('other-trip', '12:05'),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(['same-trip', 'other-trip', 'same-trip'], $response->viewData('departures')->pluck('trip_id')->all());
        Http::assertSentCount(1);
    }

    public function test_without_realtime_the_board_uses_the_schedule_and_never_claims_on_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('scheduled', '12:10', ['place' => ['departure' => '2026-11-11T12:15:00Z']]),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSeeText('13:10')->assertSeeText('Onbekend')->assertDontSeeText('13:15');
        $this->assertSame('Gepland', $response->viewData('departures')->first()['status']);
        Http::assertSentCount(1);
    }

    public function test_departure_text_from_the_provider_is_html_escaped(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('untrusted', '12:10', ['headsign' => '<script>alert("test")</script>']),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSee('<script>alert("test")</script>')->assertDontSee('<script>alert("test")</script>', false);
        Http::assertSentCount(1);
    }

    public function test_an_empty_hour_is_distinct_from_a_provider_failure(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => []])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSeeText('Geen vertrekken in dit uur')->assertDontSeeText('Even geen verbinding');
        Http::assertSentCount(1);
    }

    public function test_provider_http_errors_show_an_unavailable_message_without_exposing_the_response(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response('upstream-internal-detail', 500)]);

        $response = $this->get(route('departures.index'));

        $response->assertServiceUnavailable()
            ->assertSeeText('De vertrektijden zijn tijdelijk niet beschikbaar.')
            ->assertDontSee('upstream-internal-detail')
            ->assertDontSeeText('Geen vertrekken in dit uur');
        Http::assertSentCount(1);
    }

    public function test_connection_failures_show_the_same_unavailable_page(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::failedConnection()]);

        $response = $this->get(route('departures.index'));

        $response->assertServiceUnavailable()->assertSeeText('Even geen verbinding')->assertSeeText('Opnieuw proberen');
        Http::assertSentCount(1);
    }

    public function test_a_success_response_with_an_unexpected_shape_is_not_shown_as_an_empty_hour(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['unexpected' => []])]);

        $response = $this->get(route('departures.index'));

        $response->assertServiceUnavailable()->assertSeeText('Even geen verbinding')->assertDontSeeText('Geen vertrekken in dit uur');
        Http::assertSentCount(1);
    }

    public function test_the_hour_window_and_local_times_continue_across_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T22:45:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => [
            $this->departure('night-bus', '23:15'),
        ]])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSeeText('11-11-2026 23:45 – 12-11-2026 00:45')->assertSeeText('00:15');
        Http::assertSentCount(1);
    }

    public function test_selected_stop_is_requested_and_preserved_in_refresh_links_and_page_title(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response([
            'place' => ['name' => 'Utrecht Centraal'],
            'stopTimes' => [],
        ])]);
        $url = route('departures.index', ['stopId' => 'nl_example:utrecht']);

        $response = $this->get($url);

        $response->assertOk()
            ->assertSee('<title>Vertrektijden Utrecht Centraal — WWTransit</title>', false)
            ->assertSeeText('geen vertrekken door bij Utrecht Centraal')
            ->assertSee('href="'.$url.'"', false)
            ->assertDontSeeText('Rotterdam Centraal');
        Http::assertSent(fn (Request $request): bool => $request['stopId'] === 'nl_example:utrecht'
            && (int) $request['radius'] === 200 && (int) $request['window'] === 3600);
        Http::assertSentCount(1);
    }

    public function test_timezone_is_preserved_in_the_board_url_for_refresh_and_history(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response([
            'place' => ['name' => 'London Waterloo'], 'stopTimes' => [],
        ])]);
        $url = route('departures.index', ['stopId' => 'gb_waterloo', 'tz' => 'Europe/London']);

        $response = $this->get($url, ['X-Departure-Board' => '1']);

        $response->assertOk()->assertSee('data-board-url="'.e($url).'"', false)
            ->assertSee('href="'.e($url).'"', false);
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidTimezones')]
    public function test_invalid_timezone_is_rejected_before_an_api_request(mixed $timezone): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('departures.index', ['stopId' => 'gb_waterloo', 'tz' => $timezone]));

        $response->assertUnprocessable()->assertJsonValidationErrors('tz');
        Http::assertNothingSent();
    }

    /** @return array<string, array{mixed}> */
    public static function invalidTimezones(): array
    {
        return [
            'unknown timezone' => ['Unknown/Timezone'],
            'array instead of text' => [['Europe/London']],
        ];
    }

    public function test_invalid_stop_id_is_rejected_before_an_api_request(): void
    {
        Http::preventStrayRequests();

        $response = $this->getJson(route('departures.index', ['stopId' => ['invalid']]));

        $response->assertUnprocessable()->assertJsonValidationErrors('stopId');
        Http::assertNothingSent();
    }

    public function test_retry_after_a_provider_failure_keeps_the_selected_stop(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response('', 500)]);
        $url = route('departures.index', ['stopId' => 'nl_example:utrecht']);

        $response = $this->get($url);

        $response->assertServiceUnavailable()->assertSee('href="'.$url.'"', false)->assertDontSeeText('Rotterdam Centraal');
        Http::assertSentCount(1);
    }

    public function test_station_names_from_the_provider_are_html_escaped(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response([
            'place' => ['name' => '<script>alert("station")</script>'],
            'stopTimes' => [],
        ])]);

        $response = $this->get(route('departures.index', ['stopId' => 'test-stop']));

        $response->assertOk()->assertSee('<script>alert("station")</script>')->assertDontSee('<script>alert("station")</script>', false);
        Http::assertSentCount(1);
    }

    public function test_fragment_requests_return_only_the_board_and_keep_the_selected_stop(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response([
            'place' => ['name' => 'Utrecht Centraal'], 'stopTimes' => [],
        ])]);
        $url = route('departures.index', ['stopId' => 'nl_example:utrecht']);

        $response = $this->get($url, ['X-Departure-Board' => '1']);

        $response->assertOk()->assertHeader('Vary', 'X-Departure-Board')
            ->assertSee('id="departure-board"', false)
            ->assertSee('data-board-url="'.$url.'"', false)
            ->assertSeeText('Utrecht Centraal')
            ->assertDontSee('<html', false)
            ->assertDontSee('data-stop-search', false)
            ->assertDontSee('Hoofdnavigatie');
        Http::assertSentCount(1);
    }

    public function test_a_provider_failure_also_returns_a_renderable_error_fragment(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response('', 500)]);

        $response = $this->get(route('departures.index'), ['X-Departure-Board' => '1']);

        $response->assertServiceUnavailable()
            ->assertSee('id="departure-board"', false)
            ->assertSee('data-board-error="true"', false)
            ->assertSeeText('Even geen verbinding')
            ->assertDontSee('<html', false);
        Http::assertSentCount(1);
    }

    public function test_ec_and_ecc_from_different_sources_become_one_train_with_the_available_platform(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $this->internationalTrainPair()])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSeeText('ECC 9248')->assertSeeText('Brussel-Zuid');
        $departures = $response->viewData('departures');
        $this->assertSame(1, $departures->count());
        $this->assertSame('nl-train', $departures->first()['trip_id']);
        $this->assertSame('7', $departures->first()['track']);
        Http::assertSentCount(1);
    }

    public function test_reversing_source_order_still_keeps_the_more_complete_train(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => array_reverse($this->internationalTrainPair())])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(['nl-train'], $response->viewData('departures')->pluck('trip_id')->all());
        Http::assertSentCount(1);
    }

    public function test_a_live_train_supersedes_its_scheduled_duplicate_before_the_hour_filter(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        $pair = $this->internationalTrainPair();
        $pair[1]['realTime'] = true;
        $pair[1]['place']['departure'] = '2026-11-11T13:05:00Z';
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $pair])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk()->assertSeeText('Geen vertrekken in dit uur');
        $this->assertSame(0, $response->viewData('departures')->count());
        Http::assertSentCount(1);
    }

    /** @param array<string, mixed> $secondOverrides */
    #[DataProvider('distinctInternationalTrains')]
    public function test_different_or_conflicting_trains_are_not_merged(array $secondOverrides): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        $pair = $this->internationalTrainPair();
        $pair[1] = array_replace_recursive($pair[1], $secondOverrides);
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $pair])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('departures')->count());
        Http::assertSentCount(1);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function distinctInternationalTrains(): array
    {
        return [
            'different train number' => [['tripShortName' => '9250']],
            'different planned time' => [['place' => ['scheduledDeparture' => '2026-11-11T12:15:00Z']]],
            'different destination' => [['tripTo' => ['lat' => 52.09, 'lon' => 5.11]]],
            'different departure station' => [['place' => ['lat' => 52.09, 'lon' => 5.11]]],
            'unknown destination location' => [['tripTo' => ['lat' => null, 'lon' => null]]],
            'unknown train number' => [['tripShortName' => '']],
            'same source' => [['source' => 'be_sncb.gtfs.zip/stop_times.txt:other']],
            'cancellation conflict' => [['cancelled' => true]],
        ];
    }

    public function test_conflicting_platforms_or_live_predictions_are_not_silently_combined(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        $pair = $this->internationalTrainPair();
        $pair[0]['place']['track'] = '5';
        $pair[0]['realTime'] = true;
        $pair[1]['realTime'] = true;
        $pair[1]['place']['departure'] = '2026-11-11T12:12:00Z';
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $pair])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('departures')->count());
        Http::assertSentCount(1);
    }

    public function test_conflicting_scheduled_platforms_keep_both_source_records(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-11T12:00:00Z'));
        Http::preventStrayRequests();
        $pair = $this->internationalTrainPair();
        $pair[0]['place']['track'] = '5';
        Http::fake(['api.transitous.org/api/v6/stoptimes*' => Http::response(['stopTimes' => $pair])]);

        $response = $this->get(route('departures.index'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('departures')->count());
        Http::assertSentCount(1);
    }

    /** @return list<array<string, mixed>> */
    private function internationalTrainPair(): array
    {
        return [
            $this->departure('be-train', '12:10', [
                'mode' => 'REGIONAL_RAIL', 'displayName' => 'EC 9248', 'tripShortName' => '9248',
                'headsign' => 'Bruxelles-Midi', 'source' => 'be_sncb.gtfs.zip/stop_times.txt:1',
                'place' => ['lat' => 51.924847, 'lon' => 4.469313],
                'tripTo' => ['lat' => 50.835710, 'lon' => 4.33653],
            ]),
            $this->departure('nl-train', '12:10', [
                'mode' => 'LONG_DISTANCE', 'displayName' => 'ECC 9248', 'tripShortName' => '9248',
                'headsign' => 'Brussel-Zuid', 'source' => 'nl_OpenOV.gtfs.zip/stop_times.txt:1',
                'place' => ['lat' => 51.924885, 'lon' => 4.468596, 'track' => '7'],
                'tripTo' => ['lat' => 50.835217, 'lon' => 4.335480],
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function departure(string $tripId, string $time, array $overrides = []): array
    {
        return array_replace_recursive([
            'tripId' => $tripId,
            'mode' => 'BUS',
            'displayName' => '44',
            'headsign' => 'Zuidplein',
            'realTime' => false,
            'cancelled' => false,
            'place' => [
                'name' => 'Rotterdam, Rotterdam Centraal',
                'scheduledDeparture' => '2026-11-11T'.$time.':00Z',
                'departure' => '2026-11-11T'.$time.':00Z',
            ],
        ], $overrides);
    }
}
