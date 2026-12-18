<?php

namespace App\Http\Controllers;

use App\Models\Operator;
use App\Models\Vehicle;
use App\Models\VehicleType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminVehicleController extends Controller
{
    public function index(): View
    {
        return view('admin.vehicles.index', [
            'vehicles' => Vehicle::with(['operator', 'vehicleType', 'vehicleSubtype', 'bus'])->orderBy('fleet_number')->orderBy('id')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Vehicle);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new Vehicle);

        return to_route('admin.vehicles.index')->with('status', 'Voertuig toegevoegd.');
    }

    public function edit(Vehicle $vehicle): View
    {
        return $this->form($vehicle);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->save($request, $vehicle);

        return to_route('admin.vehicles.index')->with('status', 'Voertuig bijgewerkt.');
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->delete();

        return to_route('admin.vehicles.index')->with('status', 'Voertuig verwijderd.');
    }

    private function form(Vehicle $vehicle): View
    {
        return view('admin.vehicles.form', [
            'vehicle' => $vehicle,
            'modes' => Vehicle::MODES,
            'types' => VehicleType::with('subtypes')->orderBy('name')->get(),
            'details' => $vehicle->exists ? $vehicle->{$vehicle->vehicleType->transport_mode} : null,
            'operators' => Operator::orderBy('name')->pluck('name'),
        ]);
    }

    private function save(Request $request, Vehicle $vehicle): void
    {
        $data = $request->validate([
            'operator' => ['required', 'string', 'max:255'],
            'transport_mode' => ['required', 'string', Rule::in(array_keys(Vehicle::MODES))],
            'fleet_number' => ['required', 'string', 'max:255'],
            'model' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'subtype' => ['nullable', 'string', 'max:255'],
            'vehicle_class' => ['nullable', 'string', 'max:255'],
            'propulsion' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:255'],
            'subcontractor' => ['nullable', 'string', 'max:255'],
            'year_built' => ['nullable', 'digits:4'],
        ]);

        $mode = $data['transport_mode'];
        $number = ['nullable', 'integer', 'between:0,65535'];
        $text = ['nullable', 'string', 'max:255'];
        $rail = ['number_of_carriages' => $number, 'track_gauge_mm' => $number];
        $details = $request->validate(match ($mode) {
            'bus' => ['license_plate' => $text, 'number_of_doors' => $number, 'emission_class' => $text],
            'tram', 'metro' => $rail,
            'train' => $rail + ['european_vehicle_number' => $text, 'maximum_speed_kmh' => $number],
            'boat' => ['imo_number' => $text],
        });

        DB::transaction(function () use ($vehicle, $mode, $data, $details): void {
            $previousMode = $vehicle->vehicleType?->transport_mode;
            $type = VehicleType::firstOrCreate(['transport_mode' => $mode, 'name' => $data['model']]);
            $subtype = isset($data['subtype']) ? $type->subtypes()->firstOrCreate(['name' => $data['subtype']]) : null;

            $vehicle->fill(Arr::except($data, ['operator', 'model', 'subtype', 'transport_mode']));
            $vehicle->operator()->associate(Operator::firstOrCreate(['name' => $data['operator']]));
            $vehicle->vehicleType()->associate($type);
            $vehicle->vehicleSubtype()->associate($subtype);
            $vehicle->save();

            if ($previousMode && $previousMode !== $mode) {
                $vehicle->{$previousMode}()->delete();
            }

            $vehicle->{$mode}()->updateOrCreate([], $details);
        });
    }
}
