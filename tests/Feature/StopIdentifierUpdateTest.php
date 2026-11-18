<?php

namespace Tests\Feature;

use App\Models\Stop;
use App\Models\StopIdentifier;
use App\Services\StopSelectionToken;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StopIdentifierUpdateTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    public function test_new_identifiers_store_the_timezone_during_selection(): void
    {
        $selection = $this->selection();

        $response = $this->postJson(route('stops.select'), ['selection' => $selection]);

        $response->assertOk();
        $this->assertDatabaseHas('stop_identifiers', [
            'stop_id' => $response->json('data.id'), 'external_id' => 'nl_known', 'timezone' => 'Europe/Amsterdam',
        ]);
    }

    public function test_existing_identifier_is_updated_only_by_the_separate_request_and_keeps_its_stop(): void
    {
        $stop = Stop::factory()->create(['name' => 'Eigen haltenaam']);
        $originalStop = $stop->fresh()->getAttributes();
        $identifier = StopIdentifier::factory()->for($stop)->create([
            'external_id' => 'nl_known', 'name' => 'Oude bronnaam',
            'latitude' => 51.0, 'longitude' => 4.0, 'timezone' => null,
        ]);
        $selection = $this->selection();

        $this->postJson(route('stops.select'), ['selection' => $selection])->assertOk();

        $this->assertDatabaseHas('stop_identifiers', [
            'id' => $identifier->id, 'name' => 'Oude bronnaam', 'latitude' => 51.0, 'longitude' => 4.0, 'timezone' => null,
        ]);

        $this->patchJson(route('stops.identifiers.update'), [
            'selection' => $selection, 'name' => 'Genegeerde invoer', 'stop_id' => 999,
        ])->assertNoContent();

        $this->assertDatabaseHas('stop_identifiers', [
            'id' => $identifier->id, 'stop_id' => $stop->id, 'source' => 'transitous', 'external_id' => 'nl_known',
            'name' => 'Nieuwe bronnaam', 'latitude' => 51.9248, 'longitude' => 4.468769, 'timezone' => 'Europe/Amsterdam',
        ]);
        $this->assertSame($originalStop, $stop->fresh()->getAttributes());
        $this->assertDatabaseCount('stops', 1);
        $this->assertDatabaseCount('stop_identifiers', 1);
    }

    #[DataProvider('timezoneUpdates')]
    public function test_timezone_is_updated_when_present_and_preserved_when_missing(array $fields, string $expected): void
    {
        $identifier = StopIdentifier::factory()->create(['external_id' => 'nl_known', 'timezone' => 'Europe/London']);
        $selection = $this->selection($fields);

        $response = $this->patchJson(route('stops.identifiers.update'), ['selection' => $selection]);

        $response->assertNoContent();
        $this->assertDatabaseHas('stop_identifiers', ['id' => $identifier->id, 'timezone' => $expected]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function timezoneUpdates(): array
    {
        return [
            'new timezone' => [['tz' => 'Europe/Amsterdam'], 'Europe/Amsterdam'],
            'missing timezone' => [[], 'Europe/London'],
            'null timezone' => [['tz' => null], 'Europe/London'],
        ];
    }

    public function test_a_valid_search_token_cannot_create_an_identifier_through_the_update_endpoint(): void
    {
        $selection = $this->selection();

        $response = $this->patchJson(route('stops.identifiers.update'), ['selection' => $selection]);

        $response->assertNotFound();
        $this->assertDatabaseCount('stops', 0);
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    public function test_only_the_identifier_from_the_transitous_source_is_updated(): void
    {
        $other = StopIdentifier::factory()->create(['external_id' => 'nl_known', 'source' => 'other', 'name' => 'Andere bron']);
        $identifier = StopIdentifier::factory()->create(['external_id' => 'nl_known']);

        $response = $this->patchJson(route('stops.identifiers.update'), ['selection' => $this->selection()]);

        $response->assertNoContent();
        $this->assertDatabaseHas('stop_identifiers', ['id' => $other->id, 'name' => 'Andere bron']);
        $this->assertDatabaseHas('stop_identifiers', ['id' => $identifier->id, 'name' => 'Nieuwe bronnaam']);
    }

    public function test_forged_tokens_cannot_change_existing_identifiers(): void
    {
        $identifier = StopIdentifier::factory()->create(['external_id' => 'nl_known', 'name' => 'Bestaande bronnaam']);

        $response = $this->patchJson(route('stops.identifiers.update'), ['selection' => 'forged']);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseHas('stop_identifiers', ['id' => $identifier->id, 'name' => 'Bestaande bronnaam']);
    }

    public function test_expired_tokens_cannot_change_existing_identifiers(): void
    {
        $identifier = StopIdentifier::factory()->create(['external_id' => 'nl_known', 'name' => 'Bestaande bronnaam']);
        $this->freezeTime();
        $selection = $this->selection();
        $this->travel(16)->minutes();

        $response = $this->patchJson(route('stops.identifiers.update'), ['selection' => $selection]);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseHas('stop_identifiers', ['id' => $identifier->id, 'name' => 'Bestaande bronnaam']);
    }

    public function test_an_update_requires_a_selection_token(): void
    {
        $response = $this->patchJson(route('stops.identifiers.update'), []);

        $response->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('stop_identifiers', 0);
    }

    /** @param array<string, mixed> $fields */
    private function selection(array $fields = ['tz' => 'Europe/Amsterdam']): string
    {
        return app(StopSelectionToken::class)->create(array_merge([
            'id' => 'nl_known', 'name' => 'Nieuwe bronnaam',
            'country' => 'NL', 'lat' => 51.9248, 'lon' => 4.468769,
        ], $fields));
    }
}
