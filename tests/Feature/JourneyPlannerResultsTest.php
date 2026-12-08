<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JourneyPlannerResultsTest extends TestCase
{
    public function test_planner_form_submits_to_the_shared_results_route(): void
    {
        Http::preventStrayRequests();
        $this->get(route('transitous-planner.index'))->assertOk()
            ->assertSee('action="'.e(route('planner.results')).'"', false)
            ->assertSee('name="provider" value="transitous"', false)
            ->assertSee('name="tz" value="Europe/Amsterdam"', false)
            ->assertDontSee('type="submit" disabled', false);
        Http::assertNothingSent();
    }

    public function test_each_journey_choice_links_to_its_own_readable_details_without_javascript(): void
    {
        Http::preventStrayRequests();
        $first = $this->journey();
        $second = $this->journey();
        $second['legs'][0]['displayName'] = '43';
        $second['legs'][0]['to']['name'] = 'Andere bestemming';
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => [$first, $second]])]);

        $response = $this->get(route('planner.results', $this->search()))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $choices = $xpath->query('//*[@data-journey-choice]');
        $this->assertCount(2, $choices);

        foreach (['42', '43'] as $index => $line) {
            $target = substr($choices->item($index)->getAttribute('href'), 1);
            $detail = $document->getElementById($target);
            $this->assertNotNull($detail);
            $this->assertFalse($detail->hasAttribute('hidden'));
            $this->assertStringContainsString($line, $detail->textContent);
        }

        $this->assertStringContainsString('Andere bestemming', $detail->textContent);
        Http::assertSentCount(1);
    }

    public function test_results_keep_the_search_fields_filled_for_another_search(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => []])]);
        $search = [...$this->search(), 'fromName' => 'Station <A> & "B"', 'tz' => 'Europe/London'];

        $response = $this->get(route('planner.results', $search))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $form = $xpath->query('//form[@data-transitous-planner]')->item(0);
        $this->assertNotNull($form);
        $this->assertSame(route('planner.results'), $form->getAttribute('action'));
        $this->assertSame('GET', $form->getAttribute('method'));

        foreach ($search as $field => $value) {
            $input = $xpath->query('.//input[@name="'.$field.'"]', $form)->item(0);
            $this->assertNotNull($input);
            $this->assertSame($value, $input->getAttribute('value'));
        }

        $token = $xpath->query('//meta[@name="csrf-token"]')->item(0);
        $this->assertNotNull($token);
        $this->assertNotSame('', $token->getAttribute('content'));
        Http::assertSentCount(1);
    }

    #[DataProvider('departureTimes')]
    public function test_search_uses_the_selected_timezone_and_calls_transitous(string $dateTime, string $timezone, string $utc): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => []])]);

        $this->get(route('planner.results', [...$this->search(), 'dateTime' => $dateTime, 'tz' => $timezone]))
            ->assertOk()->assertSeeText('Geen reizen gevonden.');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.transitous.org/api/v6/plan?')
            && $request['fromPlace'] === 'nl:start'
            && $request['toPlace'] === 'nl:end'
            && $request['time'] === $utc
            && $request['language'] === 'nl'
            && $request->hasHeader('User-Agent', config('services.transitous.user_agent')));
        Http::assertSentCount(1);
    }

    public static function departureTimes(): array
    {
        return [
            'winter' => ['2026-12-07T13:00', 'Europe/Amsterdam', '2026-12-07T12:00:00+00:00'],
            'summer' => ['2026-07-01T13:00', 'Europe/Amsterdam', '2026-07-01T11:00:00+00:00'],
            'another timezone' => ['2026-12-07T13:00', 'Europe/London', '2026-12-07T13:00:00+00:00'],
        ];
    }

    public function test_results_show_walking_transfers_cancellations_and_dates_across_midnight(): void
    {
        Http::preventStrayRequests();
        $journey = $this->journey();
        $journey['endTime'] = '2026-12-08T00:00:00Z';
        $journey['duration'] = 45000;
        $journey['transfers'] = 1;
        $journey['legs'][] = [
            'from' => ['name' => 'Eindhalte'], 'to' => ['name' => 'Andere halte'],
            'mode' => 'WALK', 'distance' => 420, 'startTime' => '2026-12-07T12:20:00Z', 'endTime' => '2026-12-07T12:25:00Z',
        ];
        $journey['legs'][] = [
            'from' => ['name' => 'Andere halte'], 'to' => ['name' => '<script>Eindstation</script>'],
            'mode' => 'BUS', 'displayName' => '43', 'cancelled' => true,
            'startTime' => '2026-12-07T12:30:00Z', 'endTime' => '2026-12-08T00:00:00Z',
        ];
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => [$journey]])]);

        $this->get(route('planner.results', $this->search()))->assertOk()
            ->assertSeeText('13:30')->assertSeeText('01:00')->assertSeeText('12 uur 30 min')
            ->assertSeeText('07-12-2026')->assertSeeText('08-12-2026')->assertSeeText('1 overstap')
            ->assertSeeText('Lopen')->assertSeeText('Uitgevallen')->assertSeeText('Europe/Amsterdam')
            ->assertSeeText('5 min lopen')->assertSeeText('420 meter')
            ->assertSee('class="journey-timeline"', false)
            ->assertSee('journey-leg-cancelled', false)
            ->assertSee('<script>Eindstation</script>')->assertDontSee('<script>Eindstation</script>', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(1);
    }

    #[DataProvider('departureInformation')]
    public function test_timeline_only_marks_departure_as_delayed_when_that_event_has_realtime(?string $reason, bool $cancelled, bool $delayed): void
    {
        Http::preventStrayRequests();
        $journey = $this->journey();
        $journey['legs'][0]['scheduledStartTime'] = '2026-12-07T11:25:00Z';
        $journey['legs'][0]['scheduledEndTime'] = '2026-12-07T11:45:00Z';
        $journey['legs'][0]['realTime'] = true;
        $journey['legs'][0]['cancelled'] = $cancelled;
        $journey['legs'][0]['from']['departureTimestampReason'] = $reason;
        $journey['legs'][0]['from']['track'] = '4';
        $journey['legs'][0]['to']['scheduledTrack'] = '8';
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => [$journey]])]);

        $response = $this->get(route('planner.results', $this->search()))->assertOk()
            ->assertSeeText('gepland 12:25')->assertSeeText('Perron 4')->assertSeeText('Perron 8');

        if ($delayed) {
            $response->assertSee('class="journey-time journey-time-delayed"', false);
        } else {
            $response->assertDontSee('class="journey-time journey-time-delayed"', false);
        }

        Http::assertSentCount(1);
    }

    public static function departureInformation(): array
    {
        return [
            'observed' => ['OBSERVED', false, true],
            'propagated' => ['PROPAGATED', false, true],
            'predicted' => ['PREDICTED', false, true],
            'missing' => [null, false, false],
            'no realtime' => ['NO_RT_DATA', false, false],
            'inconsistent' => ['INCONSISTENT_RT', false, false],
            'cancelled' => ['PREDICTED', true, false],
        ];
    }

    public function test_a_walking_leg_with_the_same_stop_id_is_shown_as_a_transfer(): void
    {
        Http::preventStrayRequests();
        $journey = $this->journey();
        $journey['legs'][0]['mode'] = 'WALK';
        $journey['legs'][0]['from']['id'] = 'same-stop';
        $journey['legs'][0]['to']['id'] = 'same-stop';
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => [$journey]])]);

        $this->get(route('planner.results', $this->search()))->assertOk()
            ->assertSeeText('Overstappen in Beginhalte')->assertSeeText('20 min overstaptijd')
            ->assertDontSeeText('min lopen');
        Http::assertSentCount(1);
    }

    public function test_missing_display_name_falls_back_to_the_transport_mode(): void
    {
        Http::preventStrayRequests();
        $journey = $this->journey();
        unset($journey['legs'][0]['displayName']);
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response(['itineraries' => [$journey]])]);

        $this->get(route('planner.results', $this->search()))->assertOk()
            ->assertSeeText('Bus')->assertSeeText('Rechtstreeks')->assertSeeText('0 uur 20 min');
        Http::assertSentCount(1);
    }

    #[DataProvider('invalidSearches')]
    public function test_invalid_search_is_rejected_before_contacting_transitous(array $overrides, string $field): void
    {
        Http::preventStrayRequests();
        $this->getJson(route('planner.results', [...$this->search(), ...$overrides]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        Http::assertNothingSent();
    }

    public static function invalidSearches(): array
    {
        return [
            'unsupported provider' => [['provider' => 'oebb'], 'provider'],
            'missing provider' => [['provider' => ''], 'provider'],
            'array provider' => [['provider' => ['transitous']], 'provider'],
            'missing origin' => [['from' => ''], 'from'],
            'missing destination' => [['to' => ''], 'to'],
            'same stop' => [['to' => 'nl:start'], 'to'],
            'array stop' => [['from' => ['nl:start']], 'from'],
            'oversized stop' => [['from' => str_repeat('a', 513)], 'from'],
            'missing name' => [['fromName' => ''], 'fromName'],
            'invalid timezone' => [['tz' => 'invalid'], 'tz'],
            'invalid date' => [['dateTime' => '2026-02-30T13:00'], 'dateTime'],
            'missing date' => [['dateTime' => ''], 'dateTime'],
            'nonexistent summer time' => [['dateTime' => '2026-03-29T02:30'], 'dateTime'],
        ];
    }

    public function test_browser_validation_returns_to_the_form_with_the_entered_values(): void
    {
        Http::preventStrayRequests();
        $this->followingRedirects()->from(route('transitous-planner.index'))
            ->get(route('planner.results', [...$this->search(), 'to' => 'nl:start']))
            ->assertOk()
            ->assertSeeText('Kies een andere bestemming dan je vertrekhalte.')
            ->assertSee('value="Beginhalte"', false)->assertSee('value="2026-12-07T13:00"', false);
        Http::assertNothingSent();
    }

    #[DataProvider('unavailableResponses')]
    public function test_unavailable_or_malformed_results_show_a_retry_link(mixed $payload, int $status): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::response($payload, $status)]);
        $this->get(route('planner.results', $this->search()))->assertServiceUnavailable()
            ->assertSeeText('De reisplanner is tijdelijk niet beschikbaar.')
            ->assertSee('href="'.e(route('planner.results', $this->search())).'"', false);
        Http::assertSentCount(1);
    }

    public static function unavailableResponses(): array
    {
        return [
            'server error' => [[], 500],
            'invalid json' => ['not json', 200],
            'missing itineraries' => [[], 200],
            'invalid itinerary' => [['itineraries' => [null]], 200],
            'invalid date' => [['itineraries' => [[
                'startTime' => 'not a date', 'endTime' => '2026-12-07T12:20:00Z',
                'duration' => 1200, 'transfers' => 0, 'legs' => [],
            ]]], 200],
        ];
    }

    public function test_connection_failure_shows_an_unavailable_page(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/plan*' => Http::failedConnection()]);
        $this->get(route('planner.results', $this->search()))->assertServiceUnavailable()
            ->assertSeeText('De reisplanner is tijdelijk niet beschikbaar.');
        Http::assertSentCount(1);
    }

    private function search(): array
    {
        return [
            'provider' => 'transitous', 'from' => 'nl:start', 'to' => 'nl:end',
            'fromName' => 'Beginhalte', 'toName' => 'Eindhalte',
            'dateTime' => '2026-12-07T13:00', 'tz' => 'Europe/Amsterdam',
        ];
    }

    private function journey(): array
    {
        return [
            'startTime' => '2026-12-07T11:30:00Z', 'endTime' => '2026-12-07T11:50:00Z',
            'duration' => 1200, 'transfers' => 0,
            'legs' => [[
                'from' => ['name' => 'Beginhalte'], 'to' => ['name' => 'Eindhalte'],
                'mode' => 'BUS', 'displayName' => '42',
                'startTime' => '2026-12-07T11:30:00Z', 'endTime' => '2026-12-07T11:50:00Z',
            ]],
        ];
    }
}
