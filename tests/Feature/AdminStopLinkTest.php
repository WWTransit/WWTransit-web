<?php

namespace Tests\Feature;

use App\Models\Stop;
use App\Models\StopIdentifier;
use App\Models\User;
use App\Services\StopSelectionToken;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminStopLinkTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    public function test_preview_shows_the_move_and_separate_child_registrations_without_writing(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create(['name' => '<script>target()</script>']);
        $original = Stop::factory()->create(['name' => 'Oude halte']);
        $parent = StopIdentifier::factory()->for($original)->create(['external_id' => 'parent']);
        $child = StopIdentifier::factory()->create(['external_id' => 'platform']);
        $originalParent = $parent->fresh()->getAttributes();
        $originalChild = $child->fresh()->getAttributes();
        $candidate = $this->search($target, [$this->place()]);

        $response = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']]);

        $response->assertOk()->assertViewIs('admin.stops.link')->assertSeeText('Je verplaatst deze broncode')
            ->assertSeeText('Oude halte — #'.$original->id)->assertSee($target->name)->assertDontSee($target->name, false)
            ->assertSeeText('Bestaande onderliggende registraties')->assertSeeText($child->stop->name.' — #'.$child->stop_id)
            ->assertSeeText('De onderliggende haltecodes worden niet afzonderlijk toegevoegd of verplaatst.')
            ->assertSee(route('admin.stops.links.store', $target))->assertSee('name="confirmed"', false);
        $this->assertSame($originalParent, $parent->fresh()->getAttributes());
        $this->assertSame($originalChild, $child->fresh()->getAttributes());
        $this->assertDatabaseCount('stop_identifiers', 2);
        Http::assertSentCount(1);
    }

    #[DataProvider('sourceCodes')]
    public function test_confirmation_registers_only_the_chosen_source_code(bool $grouped, string $expectedCode): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create(['name' => 'Eigen haltenaam']);
        $before = $target->fresh()->getAttributes();
        $place = $this->place();
        if (! $grouped) {
            unset($place['parentId']);
        }
        $candidate = $this->search($target, [$place]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();
        $this->assertDatabaseCount('stop_identifiers', 0);

        $response = $this->post(route('admin.stops.links.store', $target), [
            'selection' => $preview->viewData('selection'), 'confirmed' => '1',
            'external_id' => 'forged', 'stop_id' => 999999, 'source' => 'forged', 'name' => 'Forged name',
        ]);

        $response->assertRedirect(route('admin.stops.edit', $target))->assertSessionHas('status', 'De broncode is aan deze halte gekoppeld.');
        $this->assertDatabaseHas('stop_identifiers', [
            'stop_id' => $target->id, 'source' => 'transitous', 'external_id' => $expectedCode,
            'name' => 'Rijswijk Station', 'latitude' => 51.9248, 'longitude' => 4.468769, 'timezone' => 'Europe/Amsterdam',
        ]);
        $this->assertDatabaseCount('stop_identifiers', 1);
        $this->assertSame($before, $target->fresh()->getAttributes());
        Http::assertSentCount(1);
    }

    /** @return array<string, array{bool, string}> */
    public static function sourceCodes(): array
    {
        return ['parent group' => [true, 'parent'], 'standalone stop' => [false, 'platform']];
    }

    public function test_moving_an_existing_code_keeps_both_stops_metadata_and_child_registrations(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create(['name' => 'Nieuwe eigen halte']);
        $original = Stop::factory()->create(['name' => 'Oude eigen halte']);
        $parent = StopIdentifier::factory()->for($original)->create([
            'external_id' => 'parent', 'name' => 'Bestaande bronnaam', 'latitude' => 50.1, 'longitude' => 3.2, 'timezone' => 'Europe/London',
        ]);
        $child = StopIdentifier::factory()->for($original)->create(['external_id' => 'platform']);
        $otherSource = StopIdentifier::factory()->for($original)->create(['external_id' => 'parent', 'source' => 'other']);
        $originalParent = $parent->fresh()->getAttributes();
        $originalChild = $child->fresh()->getAttributes();
        $originalOtherSource = $otherSource->fresh()->getAttributes();
        $originalStop = $original->fresh()->getAttributes();
        $originalTarget = $target->fresh()->getAttributes();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();

        $response = $this->post(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertRedirect(route('admin.stops.edit', $target));
        $this->assertSame($target->id, $parent->fresh()->stop_id);
        $this->assertSame(
            array_diff_key($originalParent, ['stop_id' => true, 'updated_at' => true]),
            array_diff_key($parent->fresh()->getAttributes(), ['stop_id' => true, 'updated_at' => true]),
        );
        $this->assertSame($originalChild, $child->fresh()->getAttributes());
        $this->assertSame($originalOtherSource, $otherSource->fresh()->getAttributes());
        $this->assertSame($originalStop, $original->fresh()->getAttributes());
        $this->assertSame($originalTarget, $target->fresh()->getAttributes());
        $this->assertDatabaseCount('stops', 2);
        $this->assertDatabaseCount('stop_identifiers', 3);
        Http::assertSentCount(1);
    }

    public function test_an_existing_code_from_another_source_does_not_prevent_a_new_transitous_registration(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $other = StopIdentifier::factory()->create(['external_id' => 'parent', 'source' => 'other']);
        $before = $other->fresh()->getAttributes();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();

        $response = $this->post(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertRedirect(route('admin.stops.edit', $target));
        $this->assertDatabaseHas('stop_identifiers', ['source' => 'transitous', 'external_id' => 'parent', 'stop_id' => $target->id]);
        $this->assertSame($before, $other->fresh()->getAttributes());
        $this->assertDatabaseCount('stop_identifiers', 2);
    }

    #[DataProvider('linkActions')]
    public function test_guests_cannot_prepare_or_save_links(string $action): void
    {
        Http::preventStrayRequests();
        $target = Stop::factory()->create();

        $response = $this->post(route('admin.stops.links.'.$action, $target), ['selection' => 'forged', 'confirmed' => '1']);

        $response->assertForbidden();
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('linkActions')]
    public function test_non_administrators_cannot_prepare_or_save_links(string $action): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $target = Stop::factory()->create();

        $response = $this->post(route('admin.stops.links.'.$action, $target), ['selection' => 'forged', 'confirmed' => '1']);

        $response->assertForbidden();
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('linkActions')]
    public function test_forged_choices_cannot_prepare_or_save_links(string $action): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();

        $response = $this->postJson(route('admin.stops.links.'.$action, $target), ['selection' => 'forged', 'confirmed' => '1']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection')
            ->assertJsonPath('errors.selection.0', 'Deze koppelkeuze is ongeldig of verlopen. Zoek de halte opnieuw.');
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function linkActions(): array
    {
        return ['preview' => ['create'], 'save' => ['store']];
    }

    public function test_a_search_choice_cannot_skip_the_confirmation_page(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);

        $response = $this->postJson(route('admin.stops.links.store', $target), ['selection' => $candidate['selection'], 'confirmed' => '1']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_a_public_stop_selection_token_cannot_be_used_for_admin_linking(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $publicToken = app(StopSelectionToken::class)->create(['id' => 'forged', 'name' => 'Halte', 'lat' => 51.9, 'lon' => 4.4]);

        $response = $this->postJson(route('admin.stops.links.create', $target), ['selection' => $publicToken]);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
        Http::assertNothingSent();
    }

    public function test_a_choice_cannot_be_reused_for_a_different_target_or_user(): void
    {
        $admin = User::factory()->create(['marker' => 'administrator']);
        $this->actingAs($admin);
        $target = Stop::factory()->create();
        $otherTarget = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);

        $response = $this->postJson(route('admin.stops.links.create', $otherTarget), ['selection' => $candidate['selection']]);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_another_administrator_cannot_use_the_choice_of_a_different_user(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->postJson(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']]);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_confirmation_requires_the_explicit_checkbox(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();

        $response = $this->postJson(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection')]);

        $response->assertUnprocessable()->assertJsonValidationErrors('confirmed')
            ->assertJsonPath('errors.confirmed.0', 'Bevestig dat je deze broncode aan de gekozen halte wilt koppelen.');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_expired_search_choices_cannot_be_previewed(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $this->travel(16)->minutes();

        $response = $this->postJson(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']]);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_expired_confirmation_returns_to_the_edit_page_with_an_error(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();
        $this->travel(16)->minutes();

        $response = $this->post(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertRedirect(route('admin.stops.edit', $target))->assertSessionHasErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_a_parent_moved_after_preview_is_not_silently_overwritten(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $identifier = StopIdentifier::factory()->create(['external_id' => 'parent']);
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();
        $other = Stop::factory()->create();
        $identifier->update(['stop_id' => $other->id]);

        $response = $this->postJson(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection')
            ->assertJsonPath('errors.selection.0', 'De registraties zijn intussen gewijzigd. Zoek de halte opnieuw en controleer de koppeling.');
        $this->assertSame($other->id, $identifier->fresh()->stop_id);
        $this->assertDatabaseCount('stop_identifiers', 1);
    }

    public function test_a_child_registration_added_after_preview_requires_a_new_confirmation(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();
        $child = StopIdentifier::factory()->create(['external_id' => 'platform']);

        $response = $this->postJson(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseMissing('stop_identifiers', ['external_id' => 'parent']);
        $this->assertModelExists($child);
        $this->assertDatabaseCount('stop_identifiers', 1);
    }

    public function test_reusing_a_completed_confirmation_cannot_create_a_duplicate(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $candidate = $this->search($target, [$this->place()]);
        $preview = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']])->assertOk();
        $this->post(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1'])->assertRedirect();

        $response = $this->postJson(route('admin.stops.links.store', $target), ['selection' => $preview->viewData('selection'), 'confirmed' => '1']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseHas('stop_identifiers', ['source' => 'transitous', 'external_id' => 'parent', 'stop_id' => $target->id]);
        $this->assertDatabaseCount('stop_identifiers', 1);
    }

    public function test_an_already_linked_source_is_shown_without_a_confirmation_form_and_is_not_modified(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $target = Stop::factory()->create();
        $identifier = StopIdentifier::factory()->for($target)->create(['external_id' => 'parent']);
        $before = $identifier->fresh()->getAttributes();
        $candidate = $this->search($target, [$this->place()]);

        $response = $this->post(route('admin.stops.links.create', $target), ['selection' => $candidate['selection']]);

        $response->assertOk()->assertSeeText('Deze broncode is al aan deze halte gekoppeld.')
            ->assertDontSee('action="'.route('admin.stops.links.store', $target).'"', false);
        $this->post(route('admin.stops.links.store', $target), ['selection' => $response->viewData('selection'), 'confirmed' => '1'])->assertRedirect();
        $this->assertSame($before, $identifier->fresh()->getAttributes());
        $this->assertDatabaseCount('stop_identifiers', 1);
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @return array<string, mixed>
     */
    private function search(Stop $target, array $places): array
    {
        Http::preventStrayRequests();
        Http::fake(['api.transitous.org/api/v6/map/stops*' => Http::response($places)]);

        return $this->get(route('admin.stops.edit', ['stop' => $target, 'nearby' => 1]))
            ->assertOk()->viewData('candidates')->first();
    }

    /** @return array{stopId: string, parentId: string, name: string, lat: float, lon: float, tz: string, modes: list<string>} */
    private function place(): array
    {
        return [
            'stopId' => 'platform', 'parentId' => 'parent', 'name' => 'Rijswijk Station',
            'lat' => 51.9248, 'lon' => 4.468769, 'tz' => 'Europe/Amsterdam', 'modes' => ['BUS'],
        ];
    }
}
