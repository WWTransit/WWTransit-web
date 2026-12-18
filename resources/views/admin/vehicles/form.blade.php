@php($title = $vehicle->exists ? 'Voertuig bewerken' : 'Voertuig toevoegen')
<x-vehicle-layout :title="$title">
    <a class="text-link" href="{{ route('admin.vehicles.index') }}">← Terug naar materieel</a>
    <h1 class="section-heading mt-4 mb-3">{{ $title }}</h1>

    <form method="POST" data-vehicle-form class="col-lg-8" action="{{ $vehicle->exists ? route('admin.vehicles.update', $vehicle) : route('admin.vehicles.store') }}">
        @csrf
        @if ($vehicle->exists)
            @method('PUT')
        @endif

        <label class="form-label" for="operator">Vervoerder</label>
        <input class="form-control" id="operator" name="operator" list="operators" value="{{ old('operator', $vehicle->operator?->name) }}" required>
        <datalist id="operators">
            @foreach ($operators as $operator)
                <option value="{{ $operator }}"></option>
            @endforeach
        </datalist>
        @error('operator')<p class="text-danger" role="alert">{{ $message }}</p>@enderror

        <label class="form-label mt-3" for="transport_mode">Vervoerswijze</label>
        <select class="form-select" id="transport_mode" name="transport_mode" required>
            @foreach ($modes as $mode => $label)
                <option value="{{ $mode }}" @selected(old('transport_mode', $vehicle->vehicleType?->transport_mode) === $mode)>{{ $label }}</option>
            @endforeach
        </select>
        @error('transport_mode')<p class="text-danger" role="alert">{{ $message }}</p>@enderror

        <label class="form-label mt-3" for="fleet_number">Materieelnummer</label>
        <input class="form-control" id="fleet_number" name="fleet_number" value="{{ old('fleet_number', $vehicle->fleet_number) }}" required>
        @error('fleet_number')<p class="text-danger" role="alert">{{ $message }}</p>@enderror

        <label class="form-label mt-3" for="model">Materieeltype</label>
        <input class="form-control" id="model" name="model" list="types" value="{{ old('model', $vehicle->vehicleType?->name) }}" required>
        <datalist id="types">
            @foreach ($types as $type)
                <option data-mode="{{ $type->transport_mode }}" value="{{ $type->name }}"></option>
            @endforeach
        </datalist>
        @error('model')<p class="text-danger" role="alert">{{ $message }}</p>@enderror

        <fieldset class="mt-4">
            <legend>Extra gegevens (optioneel)</legend>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="subtype">Materieelsubtype</label>
                    <input class="form-control" id="subtype" name="subtype" list="subtypes" value="{{ old('subtype', $vehicle->vehicleSubtype?->name) }}">
                    <datalist id="subtypes">
                        @foreach ($types as $type)
                            @foreach ($type->subtypes as $subtype)
                                <option data-mode="{{ $type->transport_mode }}" data-type="{{ $type->name }}" value="{{ $subtype->name }}"></option>
                            @endforeach
                        @endforeach
                    </datalist>
                    @error('subtype')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                @foreach ([
                    'brand' => 'Merk (bijvoorbeeld R-net)',
                    'vehicle_class' => 'Materieelsoort',
                    'propulsion' => 'Aandrijving',
                    'status' => 'Status',
                    'subcontractor' => 'Onderaannemer',
                    'year_built' => 'Bouwjaar',
                ] as $field => $label)
                    <div class="col-md-6">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $vehicle->$field) }}">
                        @error($field)<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="mt-4">
            <legend>Gegevens per vervoerswijze (optioneel)</legend>
            <div class="row g-3">
                @foreach ([
                    'license_plate' => ['Kenteken', 'bus'],
                    'number_of_doors' => ['Aantal deuren', 'bus'],
                    'emission_class' => ['Emissieklasse', 'bus'],
                    'number_of_carriages' => ['Aantal rijtuigen', 'tram metro train'],
                    'track_gauge_mm' => ['Spoorwijdte (mm)', 'tram metro train'],
                    'european_vehicle_number' => ['Europees voertuignummer (EVN)', 'train'],
                    'maximum_speed_kmh' => ['Maximumsnelheid (km/u)', 'train'],
                    'imo_number' => ['IMO-nummer', 'boat'],
                ] as $field => [$label, $applicableModes])
                    <div class="col-md-6" data-modes="{{ $applicableModes }}">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $details?->$field) }}">
                        @error($field)<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </fieldset>

        <button class="btn btn-brand mt-4" type="submit">Opslaan</button>
    </form>

    @if ($vehicle->exists)
        <form method="POST" class="mt-4" action="{{ route('admin.vehicles.destroy', $vehicle) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">Voertuig verwijderen</button>
        </form>
    @endif
</x-vehicle-layout>
