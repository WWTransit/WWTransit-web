<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OebbTrainSearchTest extends TestCase
{
    public function test_search_form_does_not_start_node_until_a_number_is_entered(): void
    {
        Process::fake();

        $this->get(route('oebb-trains.index'))->assertOk()->assertSeeText('Ritnummer');

        Process::assertNothingRan();
    }

    public function test_search_passes_local_time_to_node_and_links_to_the_selected_train(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['trips' => [$this->trip()]])]);
        $search = ['number' => '26060', 'dateTime' => '2026-11-29T17:00'];

        $response = $this->get(route('oebb-trains.index', $search));
        $reference = $response->viewData('trips')[0]['reference'];

        $response->assertOk()->assertSeeText('S 60')->assertSeeText('Wien Hbf')
            ->assertSee('href="'.e(route('oebb-trains.index', [...$search, 'trip' => $reference])).'"', false)
            ->assertDontSee('tripId=', false)->assertDontSee('line=', false);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{16}$/', $reference);
        $this->assertSame(['id' => 'test|trip', 'line' => 'S 60'], Cache::get('oebb:trip:'.$reference));

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'search', '26060', '2026-11-29T17:00:00+01:00']);
    }

    public function test_empty_search_results_explain_that_another_time_can_be_tried(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => '{"trips":[]}']);

        $this->get(route('oebb-trains.index', ['number' => '99999999']))->assertOk()
            ->assertSeeText('Geen treinen gevonden');

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'search', '99999999']);
    }

    public function test_selected_train_shows_delays_platform_changes_cancellations_and_escapes_names(): void
    {
        $trip = $this->trip();
        $trip['stopovers'] = [
            ['stop' => ['name' => '<script>alert(1)</script>'],
                'plannedDeparture' => '2026-11-29T17:00:00+01:00', 'departure' => '2026-11-29T17:03:00+01:00',
                'departureDelay' => 180, 'departurePlatform' => '4', 'plannedDeparturePlatform' => '2'],
            ['stop' => ['name' => 'Vervallen halte'], 'cancelled' => true,
                'plannedArrival' => '2026-11-29T17:10:00+01:00'],
            ['stop' => ['name' => 'Wien Hbf'], 'plannedArrival' => '2026-11-29T17:20:00+01:00',
                'arrival' => '2026-11-29T17:20:00+01:00', 'arrivalDelay' => null],
        ];
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['trip' => $trip])]);
        Cache::put('oebb:trip:abcdefghijklmnop', ['id' => 'test|trip', 'line' => 'S 60'], 86400);

        $query = ['number' => '26060', 'trip' => 'abcdefghijklmnop'];
        $response = $this->get(route('oebb-trains.index', $query));

        $response->assertOk()->assertSeeText('17:03')->assertSeeText('+3 min')->assertSeeText('Was 2')
            ->assertSeeText('Deze halte vervalt')->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false)->assertSeeText('Elke 60 seconden verversen')
            ->assertSee('href="'.e(route('oebb-trains.index', $query)).'"', false);
        $this->assertSame('scheduled', $response->viewData('stops')[2]['arrival']['status_class']);
        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'trip', 'test|trip', 'S 60']);
    }

    public function test_shell_characters_are_passed_as_individual_process_arguments(): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => json_encode(['trip' => $this->trip()])]);
        $tripId = 'test; $(touch unexpected)';
        $line = 'S "60"';
        Cache::put('oebb:trip:abcdefghijklmnop', ['id' => $tripId, 'line' => $line], 86400);

        $this->get(route('oebb-trains.index', ['trip' => 'abcdefghijklmnop']))->assertOk();

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'trip', $tripId, $line]);
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_input_is_rejected_before_starting_node(array $query, string $field): void
    {
        Process::fake();

        $this->getJson(route('oebb-trains.index', $query))->assertUnprocessable()->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }

    public static function invalidQueries(): array
    {
        return [
            'non-numeric number' => [['number' => '60;ls'], 'number'],
            'long number' => [['number' => '123456789'], 'number'],
            'array number' => [['number' => ['60']], 'number'],
            'invalid date' => [['number' => '60', 'dateTime' => 'invalid'], 'dateTime'],
            'short reference' => [['trip' => 'test'], 'trip'],
            'array reference' => [['trip' => ['abcdefghijklmnop']], 'trip'],
            'invalid reference characters' => [['trip' => 'abcdefghijklmn;o'], 'trip'],
        ];
    }

    #[DataProvider('unavailableResults')]
    public function test_failed_or_invalid_node_output_shows_a_retry_link(string $output, int $exitCode): void
    {
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::result(output: $output, exitCode: $exitCode)]);
        $url = route('oebb-trains.index', ['number' => '26060']);

        $this->get($url)->assertServiceUnavailable()->assertSeeText('De ÖBB-informatie is tijdelijk niet beschikbaar.')
            ->assertSee('href="'.e($url).'"', false);

        Process::assertRan(['node', resource_path('js/oebb-hafas.js'), 'search', '26060']);
    }

    public static function unavailableResults(): array
    {
        return [
            'process failure' => ['', 1],
            'invalid json' => ['not json', 0],
            'missing results' => ['{}', 0],
            'invalid result' => ['{"trips":[null]}', 0],
        ];
    }

    public function test_short_link_fetches_fresh_details_and_expires_after_24_hours(): void
    {
        $this->freezeTime();
        Process::preventStrayProcesses();
        Process::fake(['*oebb-hafas.js*' => Process::sequence()
            ->push(json_encode(['trips' => [$this->trip()]]))
            ->push(json_encode(['trip' => $this->trip()])),
        ]);
        $search = ['number' => '26060', 'dateTime' => '2026-11-29T17:00'];
        $response = $this->get(route('oebb-trains.index', $search));
        $reference = $response->viewData('trips')[0]['reference'];
        $url = route('oebb-trains.index', [...$search, 'trip' => $reference]);

        $this->travel(23)->hours();
        $this->get($url)->assertOk()->assertSeeText('S 60 naar Wien Hbf');
        $this->travel(2)->hours();
        $this->get($url)->assertGone()->assertSeeText('Deze ritlink is verlopen')
            ->assertSee('href="'.e(route('oebb-trains.index', $search)).'"', false);

        Process::assertRanTimes(['node', resource_path('js/oebb-hafas.js'), 'trip', 'test|trip', 'S 60'], 1);
    }

    public function test_missing_reference_shows_a_search_link_without_starting_node(): void
    {
        Process::fake();

        $this->get(route('oebb-trains.index', ['trip' => 'abcdefghijklmnop']))->assertGone()
            ->assertSeeText('Zoek de trein opnieuw.')->assertSeeText('Opnieuw zoeken');

        Process::assertNothingRan();
    }

    /**
     * @return array<string, mixed>
     */
    private function trip(): array
    {
        return [
            'id' => 'test|trip',
            'line' => ['name' => 'S 60'],
            'origin' => ['name' => 'Bruck/Leitha'],
            'destination' => ['name' => 'Wien Hbf'],
            'stopovers' => [],
        ];
    }
}
