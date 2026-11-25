<?php

namespace Tests\Feature;

use App\Models\Stop;
use App\Models\StopIdentifier;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminStopTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    #[DataProvider('searchTerms')]
    public function test_stops_can_be_found_by_display_name_source_name_or_external_code(string $term): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['name' => 'Eigen stationsnaam']);
        StopIdentifier::factory()->for($stop)->create(['name' => 'Rijswijk, Rijswijk station', 'external_id' => 'nl_unique_rijswijk']);
        Stop::factory()->create(['name' => 'Andere halte']);

        $response = $this->get(route('admin.stops.index', ['q' => $term]));

        $response->assertOk()->assertViewIs('admin.stops.index')->assertSeeText('Eigen stationsnaam')
            ->assertDontSeeText('Andere halte')->assertSee(route('admin.stops.edit', $stop));
        $this->assertSame(1, $response->viewData('stops')->first()->identifiers_count);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function searchTerms(): array
    {
        return ['own name' => ['Eigen stationsnaam'], 'source name' => ['Rijswijk station'], 'external code' => ['nl_unique_rijswijk']];
    }

    public function test_overview_is_paginated_and_preserves_the_search(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        Stop::factory()->count(26)->create(['name' => 'Rijswijk']);

        $response = $this->get(route('admin.stops.index', ['q' => 'Rijswijk']));

        $response->assertOk();
        $this->assertCount(25, $response->viewData('stops')->items());
        $this->assertSame(26, $response->viewData('stops')->total());
        $this->assertStringContainsString('q=Rijswijk', $response->viewData('stops')->nextPageUrl());
    }

    public function test_edit_page_escapes_names_and_identifiers_without_calling_transitous(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['name' => '<script>own()</script>']);
        $identifier = StopIdentifier::factory()->for($stop)->create([
            'name' => '<script>source()</script>', 'external_id' => '<script>identifier()</script>',
        ]);

        $response = $this->get(route('admin.stops.edit', $stop));

        $response->assertOk()->assertViewIs('admin.stops.edit')->assertSee($stop->name)->assertDontSee($stop->name, false)
            ->assertSee($identifier->name)->assertDontSee($identifier->name, false)
            ->assertSee($identifier->external_id)->assertDontSee($identifier->external_id, false);
        Http::assertNothingSent();
    }

    public function test_renaming_changes_only_the_display_name_and_ignores_other_input(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        $original = $stop->fresh()->getAttributes();
        $identifier = StopIdentifier::factory()->for($stop)->create();
        $originalIdentifier = $identifier->fresh()->getAttributes();

        $response = $this->patch(route('admin.stops.update', $stop), [
            'name' => 'Rijswijk Station', 'normalized_name' => 'forged', 'latitude' => 0, 'longitude' => 0,
        ]);

        $response->assertRedirect(route('admin.stops.edit', $stop))->assertSessionHas('status', 'De haltenaam is opgeslagen.');
        $this->assertSame('Rijswijk Station', $stop->fresh()->name);
        $this->assertSame(
            array_diff_key($original, ['name' => true, 'updated_at' => true]),
            array_diff_key($stop->fresh()->getAttributes(), ['name' => true, 'updated_at' => true]),
        );
        $this->assertSame($originalIdentifier, $identifier->fresh()->getAttributes());
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_leave_the_stop_unchanged(mixed $name, string $message): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        $original = $stop->fresh()->getAttributes();

        $response = $this->from(route('admin.stops.edit', $stop))->patch(route('admin.stops.update', $stop), ['name' => $name]);

        $response->assertRedirect(route('admin.stops.edit', $stop))->assertSessionHasErrors(['name' => $message]);
        $this->assertSame($original, $stop->fresh()->getAttributes());
    }

    /** @return array<string, array{mixed, string}> */
    public static function invalidNames(): array
    {
        return [
            'missing' => [null, 'Vul een naam voor de halte in.'],
            'whitespace' => ['   ', 'Vul een naam voor de halte in.'],
            'array' => [['Rijswijk'], 'De haltenaam moet tekst zijn.'],
            'too long' => [str_repeat('a', 256), 'Gebruik maximaal 255 tekens voor de haltenaam.'],
        ];
    }

    #[DataProvider('protectedActions')]
    public function test_guests_cannot_read_search_update_or_delete_stops(string $action, string $method): void
    {
        Http::preventStrayRequests();
        $stop = Stop::factory()->create();

        $response = $this->{$method}(route('admin.stops.'.$action, ['stop' => $stop, 'nearby' => 1]), ['name' => 'Onbevoegd']);

        $response->assertForbidden();
        $this->assertSame('Rotterdam Centraal', $stop->fresh()->name);
        Http::assertNothingSent();
    }

    #[DataProvider('protectedActions')]
    public function test_non_administrators_cannot_read_search_update_or_delete_stops(string $action, string $method): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $stop = Stop::factory()->create();

        $response = $this->{$method}(route('admin.stops.'.$action, ['stop' => $stop, 'nearby' => 1]), ['name' => 'Onbevoegd']);

        $response->assertForbidden();
        $this->assertSame('Rotterdam Centraal', $stop->fresh()->name);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string, string}> */
    public static function protectedActions(): array
    {
        return ['overview' => ['index', 'get'], 'edit and nearby search' => ['edit', 'get'], 'rename' => ['update', 'patch'], 'delete' => ['destroy', 'delete']];
    }

    public function test_delete_forms_are_shown_only_for_stops_without_source_identifiers(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $empty = Stop::factory()->create();
        $linked = StopIdentifier::factory()->create()->stop;

        $response = $this->get(route('admin.stops.index'));

        $response->assertOk()->assertSee('action="'.route('admin.stops.destroy', $empty).'"', false)
            ->assertDontSee('action="'.route('admin.stops.destroy', $linked).'"', false);
    }

    public function test_administrators_can_delete_an_empty_stop_and_see_the_result_in_the_overview(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $empty = Stop::factory()->create(['name' => 'Lege halte']);
        $other = Stop::factory()->create(['name' => 'Andere halte']);

        $response = $this->followingRedirects()->delete(route('admin.stops.destroy', $empty));

        $response->assertOk()->assertSeeText('De halte is verwijderd.')->assertDontSeeText('Lege halte')->assertSeeText('Andere halte');
        $this->assertModelMissing($empty);
        $this->assertModelExists($other);
        $this->assertDatabaseCount('stops', 1);
    }

    #[DataProvider('registeredSources')]
    public function test_stops_with_source_identifiers_cannot_be_deleted(string $source): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $identifier = StopIdentifier::factory()->create(['source' => $source]);
        $stop = $identifier->stop;
        $before = $identifier->fresh()->getAttributes();

        $response = $this->delete(route('admin.stops.destroy', $stop));

        $response->assertRedirect(route('admin.stops.index'))->assertSessionHasErrors([
            'stop' => 'Deze halte heeft nog bronverwijzingen en kan niet worden verwijderd.',
        ]);
        $this->assertModelExists($stop);
        $this->assertSame($before, $identifier->fresh()->getAttributes());
    }

    /** @return array<string, array{string}> */
    public static function registeredSources(): array
    {
        return ['transitous' => ['transitous'], 'another source' => ['other']];
    }

    public function test_a_link_added_after_opening_the_overview_prevents_deletion_and_shows_a_message(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        $this->get(route('admin.stops.index'))->assertOk()->assertSee('action="'.route('admin.stops.destroy', $stop).'"', false);
        $identifier = StopIdentifier::factory()->for($stop)->create();

        $response = $this->followingRedirects()->delete(route('admin.stops.destroy', $stop));

        $response->assertOk()->assertSeeText('Deze halte heeft nog bronverwijzingen en kan niet worden verwijderd.');
        $this->assertModelExists($stop);
        $this->assertModelExists($identifier);
    }

    public function test_a_get_request_cannot_delete_a_stop(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();

        $response = $this->get(route('admin.stops.destroy', $stop));

        $response->assertMethodNotAllowed();
        $this->assertModelExists($stop);
    }

    public function test_deleting_a_missing_stop_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->delete(route('admin.stops.destroy', ['stop' => 999999]));

        $response->assertNotFound();
    }

    public function test_nearby_search_filters_exact_distance_deduplicates_and_sorts_without_saving(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['latitude' => 0, 'longitude' => 0]);
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            ['stopId' => 'inside', 'name' => 'Net binnen 1 km', 'lat' => 0.00898, 'lon' => 0, 'modes' => ['BUS']],
            ['stopId' => 'outside', 'name' => 'Net buiten 1 km', 'lat' => 0.009, 'lon' => 0, 'modes' => ['BUS']],
            ['stopId' => 'corner', 'name' => 'Hoek buiten de cirkel', 'lat' => 0.008, 'lon' => 0.008],
            ['stopId' => 'near', 'name' => '<script>candidate()</script>', 'lat' => 0.001, 'lon' => 0, 'modes' => ['REGIONAL_RAIL', 'BUS']],
            ['stopId' => 'near', 'name' => 'Duplicaat', 'lat' => 0.001, 'lon' => 0],
            ['stopId' => 'invalid', 'name' => 'Ongeldige locatie', 'lat' => 91, 'lon' => 0],
            ['stopId' => 'incomplete', 'name' => 'Ontbrekende locatie'],
            'invalid entry',
        ])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk()->assertSeeInOrder(['&lt;script&gt;candidate()&lt;/script&gt;', 'Net binnen 1 km'], false)
            ->assertDontSee('<script>candidate()</script>', false)->assertDontSeeText('Net buiten 1 km')
            ->assertDontSeeText('Hoek buiten de cirkel')->assertDontSeeText('Duplicaat');
        $this->assertSame(['near', 'inside'], $response->viewData('candidates')->pluck('id')->all());
        $this->assertSame(['train', 'bus'], $response->viewData('candidates')->first()['modes']);
        $this->assertEqualsWithDelta(111.195, $response->viewData('candidates')->first()['distance_meters'], 0.01);
        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.transitous.org/api/v6/map/stops?')
            && $request['grouped'] === 'false' && $request['language'] === 'nl'
            && str_starts_with($request['min'], '-0.00899') && str_starts_with($request['max'], '0.00899')
            && $request->hasHeader('User-Agent', 'WWTransit/0.1 (+https://wwtransit.app)'));
        Http::assertSentCount(1);
    }

    public function test_nearby_filters_and_existing_links_help_identify_candidates(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['name' => 'Rijswijk Station']);
        $other = Stop::factory()->create(['name' => 'Andere eigen halte']);
        StopIdentifier::factory()->for($stop)->create(['external_id' => 'own']);
        StopIdentifier::factory()->for($other)->create(['external_id' => 'other']);
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            $this->nearbyPlace('own', 'Rijswijk eigen halte', ['BUS']),
            $this->nearbyPlace('other', 'Rijswijk gekoppeld', ['BUS', 'TRAM']),
            $this->nearbyPlace('new', 'Rijswijk nieuwe halte', ['BUS']),
            $this->nearbyPlace('wrong-mode', 'Rijswijk alleen trein', ['REGIONAL_RAIL']),
            $this->nearbyPlace('wrong-name', 'Delft', ['BUS']),
        ])]);

        $response = $this->get(route('admin.stops.edit', [
            'stop' => $stop, 'nearby' => 1, 'nearby_name' => 'rIjSwIjK', 'mode' => 'bus',
        ]));

        $response->assertOk()->assertSeeText('Rijswijk gekoppeld')->assertSeeText('Rijswijk nieuwe halte')
            ->assertSeeText('Andere eigen halte — #'.$other->id)->assertSeeText('Nog niet gekoppeld')
            ->assertSeeText('Hoort bij bestaande halte:')->assertSeeText('Rijswijk Station — #'.$stop->id)->assertSeeText('(deze halte)')
            ->assertDontSeeText('Rijswijk alleen trein')->assertDontSeeText('Delft');
        $this->assertSame(['own', 'other', 'new'], $response->viewData('candidates')->pluck('id')->all());
        $this->assertDatabaseHas('stop_identifiers', ['external_id' => 'other', 'stop_id' => $other->id]);
        $this->assertDatabaseCount('stop_identifiers', 2);
        Http::assertSentCount(1);
    }

    public function test_shared_parents_and_duplicate_ids_form_one_row_with_all_modes_and_member_codes(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            [...$this->nearbyPlace('bus-far', 'Rijswijk Buszijde', ['BUS']), 'parentId' => 'bus-parent', 'lat' => 51.9250],
            [...$this->nearbyPlace('tram-near', 'Rijswijk Station', ['TRAM']), 'parentId' => 'bus-parent', 'lat' => 51.9249],
            [...$this->nearbyPlace('bus-parent', 'Rijswijk Stationsplein', []), 'lat' => 51.9251],
            [...$this->nearbyPlace('tram-near', 'Dubbele bronvermelding', ['BUS']), 'lat' => 51.9249],
            [...$this->nearbyPlace('rail-2', 'Rijswijk', ['REGIONAL_RAIL']), 'parentId' => 'rail-parent', 'lat' => 51.9256],
            [...$this->nearbyPlace('rail-1', 'Rijswijk', ['REGIONAL_RAIL']), 'parentId' => 'rail-parent', 'lat' => 51.9255],
            [...$this->nearbyPlace('standalone', 'Rijswijk Station', ['BUS']), 'lat' => 51.9252],
            [...$this->nearbyPlace('outside', 'Buiten de straal', ['SUBWAY']), 'parentId' => 'bus-parent', 'lat' => 51.94],
        ])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk()->assertSeeText('3 haltes binnen 1 km')->assertSeeText('3 onderliggende haltecodes')
            ->assertDontSeeText('Buiten de straal')->assertDontSeeText('Dubbele bronvermelding');
        $groups = $response->viewData('candidates');
        $this->assertSame(['bus-parent', 'standalone', 'rail-parent'], $groups->pluck('id')->all());
        $this->assertSame(['tram', 'bus'], $groups[0]['modes']);
        $this->assertSame(['tram-near', 'bus-far', 'bus-parent'], $groups[0]['member_ids']);
        $this->assertSame('Rijswijk Station', $groups[0]['name']);
        $this->assertEqualsWithDelta(11.1195, $groups[0]['distance_meters'], 0.01);
        $this->assertSame(['rail-1', 'rail-2'], $groups[2]['member_ids']);
        $this->assertSame(['train'], $groups[2]['modes']);
        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertSentCount(1);
    }

    public function test_group_filters_match_an_underlying_name_and_keep_all_transport_modes(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            [...$this->nearbyPlace('tram', 'Rijswijk Stationsplein', ['TRAM']), 'parentId' => 'shared'],
            [...$this->nearbyPlace('bus', 'Rijswijk Buszijde', ['BUS']), 'parentId' => 'shared', 'lat' => 51.9250],
            $this->nearbyPlace('rail', 'Rijswijk Buszijde', ['REGIONAL_RAIL']),
        ])]);

        $response = $this->get(route('admin.stops.edit', [
            'stop' => $stop, 'nearby' => 1, 'nearby_name' => 'bUsZiJdE', 'mode' => 'bus',
        ]));

        $response->assertOk()->assertSeeText('Rijswijk Stationsplein')->assertSeeText('1 halte binnen 1 km');
        $this->assertSame(['shared'], $response->viewData('candidates')->pluck('id')->all());
        $this->assertSame(['tram', 'bus'], $response->viewData('candidates')->first()['modes']);
        $this->assertSame(['tram', 'bus'], $response->viewData('candidates')->first()['member_ids']);
        Http::assertSentCount(1);
    }

    public function test_group_status_preserves_parent_and_child_links_to_different_stops(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['name' => 'Eigen halte']);
        $parentStop = Stop::factory()->create(['name' => 'Parenthalte']);
        $otherStop = Stop::factory()->create(['name' => 'Andere halte']);
        StopIdentifier::factory()->for($parentStop)->create(['external_id' => 'parent']);
        StopIdentifier::factory()->for($stop)->create(['external_id' => 'own']);
        StopIdentifier::factory()->for($otherStop)->create(['external_id' => 'other']);
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            [...$this->nearbyPlace('own', 'Rijswijk', ['BUS']), 'parentId' => 'parent'],
            [...$this->nearbyPlace('other', 'Rijswijk', ['TRAM']), 'parentId' => 'parent'],
            [...$this->nearbyPlace('<script>unlinked()</script>', 'Rijswijk', ['BUS']), 'parentId' => 'parent'],
        ])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk()->assertSeeText('Deze groep verwijst naar meerdere WWTransit-haltes:')
            ->assertSeeText('Parenthalte — #'.$parentStop->id)->assertSeeText('Andere halte — #'.$otherStop->id)
            ->assertSeeText('Eigen halte — #'.$stop->id)->assertSeeText('Niet afzonderlijk geregistreerd')
            ->assertDontSeeText('onderliggende vermelding nog niet gekoppeld')->assertDontSeeText('Deels gekoppeld')
            ->assertSee('<script>unlinked()</script>')->assertDontSee('<script>unlinked()</script>', false);
        $group = $response->viewData('candidates')->first();
        $this->assertCount(1, $response->viewData('candidates'));
        $this->assertSame(
            collect([$stop->id, $parentStop->id, $otherStop->id])->sort()->values()->all(),
            $group['linked_stops']->pluck('id')->sort()->values()->all(),
        );
        $this->assertDatabaseHas('stop_identifiers', ['external_id' => 'other', 'stop_id' => $otherStop->id]);
        $this->assertDatabaseCount('stop_identifiers', 3);
        Http::assertSentCount(1);
    }

    #[DataProvider('parentRegistrations')]
    public function test_a_registered_parent_is_shown_without_suggesting_missing_platform_links(bool $registeredAtCurrentStop): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create(['name' => 'Rijswijk']);
        $registeredStop = $registeredAtCurrentStop ? $stop : Stop::factory()->create(['name' => 'Rijswijk']);
        StopIdentifier::factory()->for($registeredStop)->create(['external_id' => 'nl-OpenOV_stoparea:17958']);
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response(array_map(
            fn (int $number): array => [
                ...$this->nearbyPlace('rail-'.$number, 'Rijswijk', ['REGIONAL_RAIL']),
                'parentId' => 'nl-OpenOV_stoparea:17958',
            ],
            range(1, 4),
        ))]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk()->assertSeeText('Hoort bij bestaande halte:')
            ->assertSeeText('Rijswijk — #'.$registeredStop->id)->assertSee(route('admin.stops.edit', $registeredStop))
            ->assertSeeText('Bekijk halte')->assertSeeText('4 onderliggende haltecodes')
            ->assertSeeText('Niet afzonderlijk geregistreerd')
            ->assertDontSeeText('4 onderliggende vermeldingen nog niet gekoppeld')->assertDontSeeText('Deels gekoppeld')
            ->assertDontSeeText('Deze groep verwijst naar meerdere WWTransit-haltes:');
        $this->assertCount(1, $response->viewData('candidates'));
        $this->assertDatabaseHas('stop_identifiers', ['external_id' => 'nl-OpenOV_stoparea:17958', 'stop_id' => $registeredStop->id]);
        $this->assertDatabaseCount('stop_identifiers', 1);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{bool}> */
    public static function parentRegistrations(): array
    {
        return ['current stop' => [true], 'different stop with the same name' => [false]];
    }

    #[DataProvider('invalidParents')]
    public function test_missing_or_invalid_parent_ids_do_not_combine_different_stops_with_the_same_name(mixed $parentId): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            [...$this->nearbyPlace('first', 'Rijswijk', ['BUS']), 'parentId' => $parentId],
            [...$this->nearbyPlace('second', 'Rijswijk', ['BUS']), 'parentId' => $parentId],
        ])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk();
        $this->assertSame(['first', 'second'], $response->viewData('candidates')->pluck('id')->all());
        Http::assertSentCount(1);
    }

    /** @return array<string, array{mixed}> */
    public static function invalidParents(): array
    {
        return ['null' => [null], 'empty' => [''], 'whitespace' => [' '], 'array' => [['parent']], 'too long' => [str_repeat('a', 513)]];
    }

    #[DataProvider('providerFailures')]
    public function test_api_failures_keep_the_name_form_available_without_exposing_details(mixed $payload, int $status): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response($payload, $status)]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertServiceUnavailable()->assertSeeText('Haltes in de omgeving zijn tijdelijk niet beschikbaar. Probeer het opnieuw.')
            ->assertSeeText('Naam opslaan')->assertDontSeeText('private-upstream-detail');
        Http::assertSentCount(1);
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    /** @return array<string, array{mixed, int}> */
    public static function providerFailures(): array
    {
        return [
            'rate limited' => ['private-upstream-detail', 429],
            'server error' => ['private-upstream-detail', 500],
            'invalid json' => ['invalid-json', 200],
            'object instead of list' => [['error' => 'private-upstream-detail'], 200],
        ];
    }

    public function test_connection_failures_are_handled(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::failedConnection()]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertServiceUnavailable()->assertSeeText('Haltes in de omgeving zijn tijdelijk niet beschikbaar.');
    }

    public function test_empty_results_show_a_successful_search_without_matches(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]));

        $response->assertOk()->assertSeeText('Geen haltes binnen 1 km gevonden die aan de filters voldoen.');
        Http::assertSentCount(1);
    }

    public function test_other_transport_modes_can_be_filtered(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response([
            $this->nearbyPlace('ferry', 'Veerhalte', ['FERRY']), $this->nearbyPlace('bus', 'Bushalte', ['BUS']),
        ])]);

        $response = $this->get(route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1, 'mode' => 'other']));

        $response->assertOk()->assertSeeText('Veerhalte')->assertDontSeeText('Bushalte');
        Http::assertSentCount(1);
    }

    public function test_invalid_filters_do_not_call_transitous(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $stop = Stop::factory()->create();

        $response = $this->getJson(route('admin.stops.edit', [
            'stop' => $stop, 'nearby' => 'invalid', 'mode' => 'invalid', 'nearby_name' => str_repeat('a', 101),
        ]));

        $response->assertUnprocessable()->assertJsonValidationErrors(['nearby', 'mode', 'nearby_name']);
        Http::assertNothingSent();
    }

    public function test_missing_stops_return_not_found_without_an_api_call(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->get(route('admin.stops.edit', ['stop' => 999999, 'nearby' => 1]));

        $response->assertNotFound();
        Http::assertNothingSent();
    }

    /**
     * @param  list<string>  $modes
     * @return array{stopId: string, name: string, lat: float, lon: float, modes: list<string>}
     */
    private function nearbyPlace(string $id, string $name, array $modes): array
    {
        return ['stopId' => $id, 'name' => $name, 'lat' => 51.9248, 'lon' => 4.468769, 'modes' => $modes];
    }
}
