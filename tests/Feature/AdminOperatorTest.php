<?php

namespace Tests\Feature;

use App\Models\Operator;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminOperatorTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName(), 'Tests mogen alleen de afzonderlijke testing-database wijzigen.');
    }

    public function test_overview_lists_operators_alphabetically_with_pagination(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        Operator::factory()->count(25)->create(['name' => 'Z-vervoerder']);
        $operator = Operator::factory()->create(['name' => 'A-vervoerder']);

        $response = $this->get(route('admin.operators.index'));

        $response->assertOk()->assertViewIs('admin.operators.index')
            ->assertSeeText('A-vervoerder')->assertSee(route('admin.operators.edit', $operator))
            ->assertSee(route('admin.operators.create'));
        $this->assertSame(26, $response->viewData('operators')->total());
        $this->assertCount(25, $response->viewData('operators')->items());
        $this->assertSame($operator->id, $response->viewData('operators')->first()->id);
    }

    public function test_empty_overview_explains_that_no_operators_exist(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->get(route('admin.operators.index'));

        $response->assertOk()->assertSeeText('Er zijn nog geen vervoerders toegevoegd.');
    }

    public function test_admin_start_page_links_to_operators(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->get(route('admin.index'));

        $response->assertOk()->assertSee(route('admin.operators.index'))->assertSeeText('Vervoerders beheren');
    }

    public function test_create_form_is_available_to_administrators(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->get(route('admin.operators.create'));

        $response->assertOk()->assertViewIs('admin.operators.form')
            ->assertSee(route('admin.operators.store'))->assertSeeText('Vervoerder toevoegen')
            ->assertDontSee('name="_method"', false);
    }

    public function test_valid_name_creates_an_operator_and_ignores_unexpected_input(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->post(route('admin.operators.store'), ['name' => 'HTM', 'id' => 999999]);

        $operator = Operator::query()->sole();
        $response->assertRedirect(route('admin.operators.edit', $operator))
            ->assertSessionHas('status', 'De vervoerder is toegevoegd.');
        $this->assertDatabaseHas('operators', ['name' => 'HTM']);
        $this->assertNotSame(999999, $operator->id);
    }

    public function test_valid_name_updates_only_the_selected_operator(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $operator = Operator::factory()->create(['name' => 'Oude naam']);
        $otherOperator = Operator::factory()->create(['name' => 'Andere vervoerder']);

        $response = $this->patch(route('admin.operators.update', $operator), [
            'name' => 'Nieuwe naam', 'id' => $otherOperator->id,
        ]);

        $response->assertRedirect(route('admin.operators.edit', $operator))
            ->assertSessionHas('status', 'De vervoerder is opgeslagen.');
        $this->assertDatabaseHas('operators', ['id' => $operator->id, 'name' => 'Nieuwe naam']);
        $this->assertDatabaseHas('operators', ['id' => $otherOperator->id, 'name' => 'Andere vervoerder']);
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_does_not_create_an_operator(mixed $name, string $message): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->from(route('admin.operators.create'))
            ->post(route('admin.operators.store'), ['name' => $name]);

        $response->assertRedirect(route('admin.operators.create'))->assertSessionHasErrors(['name' => $message]);
        $this->assertDatabaseCount('operators', 0);
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_does_not_update_an_operator(mixed $name, string $message): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $operator = Operator::factory()->create(['name' => 'HTM']);

        $response = $this->from(route('admin.operators.edit', $operator))
            ->patch(route('admin.operators.update', $operator), ['name' => $name]);

        $response->assertRedirect(route('admin.operators.edit', $operator))->assertSessionHasErrors(['name' => $message]);
        $this->assertDatabaseHas('operators', ['id' => $operator->id, 'name' => 'HTM']);
    }

    /** @return array<string, array{mixed, string}> */
    public static function invalidNames(): array
    {
        return [
            'missing' => [null, 'Vul een naam voor de vervoerder in.'],
            'whitespace' => ['   ', 'Vul een naam voor de vervoerder in.'],
            'array' => [['HTM'], 'De naam van de vervoerder moet tekst zijn.'],
            'too long' => [str_repeat('a', 256), 'Gebruik maximaal 255 tekens voor de naam van de vervoerder.'],
        ];
    }

    public function test_edit_form_shows_the_escaped_name_and_delete_action(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $operator = Operator::factory()->create(['name' => '<script>alert("operator")</script>']);

        $response = $this->get(route('admin.operators.edit', $operator));

        $response->assertOk()->assertViewIs('admin.operators.form')
            ->assertSee($operator->name)->assertDontSee($operator->name, false)
            ->assertSee(route('admin.operators.update', $operator))
            ->assertSee('value="PATCH"', false)->assertSee('value="DELETE"', false);
    }

    public function test_overview_escapes_operator_names(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $operator = Operator::factory()->create(['name' => '<script>alert("operator")</script>']);

        $response = $this->get(route('admin.operators.index'));

        $response->assertOk()->assertSee($operator->name)->assertDontSee($operator->name, false);
    }

    public function test_an_operator_without_trips_can_be_deleted(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $operator = Operator::factory()->create();

        $response = $this->delete(route('admin.operators.destroy', $operator));

        $response->assertRedirect(route('admin.operators.index'))
            ->assertSessionHas('status', 'De vervoerder is verwijderd.');
        $this->assertModelMissing($operator);
    }

    public function test_an_operator_with_trips_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['marker' => 'administrator']);
        $this->actingAs($user);
        $operator = Operator::factory()->create();
        $origin = Stop::factory()->create();
        $destination = Stop::factory()->create();
        $trip = $user->trips()->create([
            'operator_id' => $operator->id,
            'origin_stop_id' => $origin->id, 'destination_stop_id' => $destination->id,
            'origin_name' => $origin->name, 'destination_name' => $destination->name,
            'transport_mode' => 'tram', 'line_name' => '1',
            'scheduled_departure_at' => '2026-12-08 10:00:00', 'scheduled_arrival_at' => '2026-12-08 10:30:00',
            'departure_timezone' => 'Europe/Amsterdam', 'arrival_timezone' => 'Europe/Amsterdam',
        ]);

        $response = $this->delete(route('admin.operators.destroy', $operator));

        $response->assertRedirect(route('admin.operators.edit', $operator))->assertSessionHasErrors([
            'operator' => 'Deze vervoerder heeft nog gekoppelde ritten en kan niet worden verwijderd.',
        ]);
        $this->assertModelExists($operator);
        $this->assertDatabaseHas('trips', ['id' => $trip->id, 'operator_id' => $operator->id]);

        $this->get(route('admin.operators.edit', $operator))->assertOk()
            ->assertSeeText('Deze vervoerder heeft nog gekoppelde ritten en kan niet worden verwijderd.')
            ->assertDontSee('value="DELETE"', false);
        $this->get(route('admin.operators.index'))->assertOk()
            ->assertViewHas('operators', fn ($operators): bool => $operators->first()->trips_count === 1);
    }

    #[DataProvider('protectedActions')]
    public function test_guests_cannot_manage_operators(string $action, string $method): void
    {
        $operator = Operator::factory()->create(['name' => 'HTM']);

        $response = $this->{$method}(route('admin.operators.'.$action, ['operator' => $operator]), ['name' => 'Onbevoegd']);

        $response->assertForbidden();
        $this->assertDatabaseCount('operators', 1);
        $this->assertDatabaseHas('operators', ['id' => $operator->id, 'name' => 'HTM']);
    }

    #[DataProvider('protectedActions')]
    public function test_non_administrators_cannot_manage_operators(string $action, string $method): void
    {
        $this->actingAs(User::factory()->create());
        $operator = Operator::factory()->create(['name' => 'HTM']);

        $response = $this->{$method}(route('admin.operators.'.$action, ['operator' => $operator]), ['name' => 'Onbevoegd']);

        $response->assertForbidden();
        $this->assertDatabaseCount('operators', 1);
        $this->assertDatabaseHas('operators', ['id' => $operator->id, 'name' => 'HTM']);
    }

    /** @return array<string, array{string, string}> */
    public static function protectedActions(): array
    {
        return [
            'index' => ['index', 'get'], 'create' => ['create', 'get'], 'store' => ['store', 'post'],
            'edit' => ['edit', 'get'], 'update' => ['update', 'patch'], 'destroy' => ['destroy', 'delete'],
        ];
    }

    public function test_missing_operator_cannot_be_edited(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));

        $response = $this->get(route('admin.operators.edit', ['operator' => 999999]));

        $response->assertNotFound();
    }
}
