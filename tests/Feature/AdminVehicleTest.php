<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminVehicleTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName());
    }

    public function test_administrator_can_manage_vehicles(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $this->get(route('admin.index'))->assertSee(route('admin.vehicles.index'));
        $this->get(route('admin.vehicles.create'))->assertOk()->assertSeeText('Voertuig toevoegen');

        $data = ['operator' => 'NS', 'transport_mode' => 'train', 'fleet_number' => '0042', 'model' => 'VIRM'];
        $this->post(route('admin.vehicles.store'), $data)->assertRedirectToRoute('admin.vehicles.index');

        $vehicle = Vehicle::sole();
        $this->get(route('admin.vehicles.index'))->assertOk()->assertSeeText(['0042', 'NS', 'Trein', 'VIRM']);
        $this->get(route('admin.vehicles.edit', $vehicle))->assertOk()->assertSee('0042');

        $this->put(route('admin.vehicles.update', $vehicle), $data + ['year_built' => 2004])
            ->assertRedirectToRoute('admin.vehicles.index');
        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id, 'year_built' => 2004]);
        $this->assertDatabaseCount('operators', 1);

        $this->delete(route('admin.vehicles.destroy', $vehicle))->assertRedirectToRoute('admin.vehicles.index');
        $this->assertModelMissing($vehicle);
    }

    public function test_bus_details_can_be_saved_and_optional_fields_cleared(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $bus = [
            'operator' => 'Arriva', 'transport_mode' => 'bus', 'fleet_number' => '7307',
            'brand' => 'BrabantLiner', 'model' => 'Mercedes-Benz Intouro', 'subtype' => 'Intouro II M',
            'vehicle_class' => 'Semi-touringcar', 'propulsion' => 'Diesel',
            'license_plate' => '00-BFK-3', 'status' => 'In dienst', 'subcontractor' => null,
        ];

        $this->post(route('admin.vehicles.store'), $bus)->assertRedirectToRoute('admin.vehicles.index');
        $vehicle = Vehicle::sole();
        $this->get(route('admin.vehicles.edit', $vehicle))->assertOk()
            ->assertSee(['BrabantLiner', 'Intouro II M', 'Semi-touringcar', 'Diesel', '00-BFK-3', 'In dienst']);

        $this->put(route('admin.vehicles.update', $vehicle), ['subtype' => ''] + $bus)
            ->assertRedirectToRoute('admin.vehicles.index');
        $this->assertNull($vehicle->fresh()->vehicle_subtype_id);

        $this->post(route('admin.vehicles.store'), [
            'operator' => 'Qbuzz', 'transport_mode' => 'bus', 'fleet_number' => '8741',
            'brand' => 'R-net', 'model' => 'Yutong U15 LE', 'vehicle_class' => 'Standaardbus',
            'propulsion' => 'Elektrisch (accu)', 'license_plate' => '65-BZR-9', 'status' => 'In dienst',
        ])->assertRedirectToRoute('admin.vehicles.index');

        $this->get(route('admin.vehicles.index'))->assertOk()
            ->assertSeeText(['Arriva', '7307', 'BrabantLiner', 'Qbuzz', '8741', 'R-net', 'Yutong U15 LE', '65-BZR-9']);
    }

    public static function modes(): array
    {
        return [
            'bus' => ['bus', 'buses', ['license_plate' => '00-BFK-3', 'number_of_doors' => 2, 'emission_class' => 'Euro VI']],
            'tram' => ['tram', 'trams', ['number_of_carriages' => 3, 'track_gauge_mm' => 1000]],
            'metro' => ['metro', 'metros', ['number_of_carriages' => 4, 'track_gauge_mm' => 1435]],
            'train' => ['train', 'trains', ['european_vehicle_number' => '001234567890', 'maximum_speed_kmh' => 160]],
            'boat' => ['boat', 'boats', ['imo_number' => '0123456']],
        ];
    }

    #[DataProvider('modes')]
    public function test_vehicle_details_follow_the_vehicle(string $mode, string $table, array $details): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $data = ['operator' => 'Test', 'transport_mode' => $mode, 'fleet_number' => '01', 'model' => 'A', 'subtype' => 'B'];
        $this->post(route('admin.vehicles.store'), $data + $details)->assertRedirectToRoute('admin.vehicles.index');
        $vehicle = Vehicle::sole();
        $this->assertDatabaseHas($table, ['vehicle_id' => $vehicle->id] + $details);
        $this->assertTrue($vehicle->{$mode}->vehicle->is($vehicle));
        $this->get(route('admin.vehicles.edit', $vehicle))->assertOk()->assertSee((string) reset($details));
        $this->get(route('admin.vehicles.index'))->assertOk()->assertSeeText(Vehicle::MODES[$mode]);

        $this->delete(route('admin.vehicles.destroy', $vehicle))->assertRedirectToRoute('admin.vehicles.index');
        $this->assertDatabaseMissing($table, ['vehicle_id' => $vehicle->id]);
    }

    public function test_changing_mode_replaces_only_that_vehicles_details(): void
    {
        $this->actingAs(User::factory()->create(['marker' => 'administrator']));
        $data = ['operator' => 'Test', 'transport_mode' => 'bus', 'model' => 'A', 'subtype' => 'B'];
        foreach (['01', '02'] as $number) {
            $this->post(route('admin.vehicles.store'), $data + ['fleet_number' => $number])->assertRedirectToRoute('admin.vehicles.index');
        }
        $this->assertDatabaseCount('vehicle_types', 1);
        $this->assertDatabaseCount('vehicle_subtypes', 1);
        $vehicle = Vehicle::where('fleet_number', '01')->firstOrFail();
        $this->put(route('admin.vehicles.update', $vehicle), [
            'transport_mode' => 'boat', 'fleet_number' => '01', 'imo_number' => '1234567',
        ] + $data)->assertRedirectToRoute('admin.vehicles.index');
        $this->assertDatabaseMissing('buses', ['vehicle_id' => $vehicle->id]);
        $this->assertDatabaseCount('buses', 1);
        $this->assertDatabaseHas('boats', ['vehicle_id' => $vehicle->id, 'imo_number' => '1234567']);
        $this->assertDatabaseCount('vehicle_types', 2);
        $this->assertDatabaseCount('vehicle_subtypes', 2);
    }

    public function test_regular_users_cannot_manage_vehicles(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.vehicles.index'))->assertForbidden();
        $this->post(route('admin.vehicles.store'))->assertForbidden();
    }
}
