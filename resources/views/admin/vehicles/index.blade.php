<x-vehicle-layout title="Materieel beheren">
    <a class="text-link" href="{{ route('admin.index') }}">← Terug naar beheer</a>
    <h1 class="section-heading mt-4 mb-3">Materieel beheren</h1>
    @if (session('status'))
        <p class="alert alert-success" role="status">{{ session('status') }}</p>
    @endif
    <a class="btn btn-brand mb-4" href="{{ route('admin.vehicles.create') }}">Voertuig toevoegen</a>

    <div class="table-responsive">
        <table class="table align-middle">
            <caption>Materieel per voertuig</caption>
            <thead>
                <tr>
                    <th scope="col">Nummer</th>
                    <th scope="col">Vervoerder</th>
                    <th scope="col">Vervoerswijze</th>
                    <th scope="col">Type</th>
                    <th scope="col">Bouwjaar</th>
                    <th scope="col">Kenteken</th>
                    <th scope="col">Status</th>
                    <th scope="col">Beheer</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($vehicles as $vehicle)
                    <tr>
                        <td>{{ $vehicle->fleet_number }}</td>
                        <td>
                            {{ $vehicle->operator->name }}
                            <small class="d-block text-muted">{{ $vehicle->brand }}</small>
                        </td>
                        <td>{{ \App\Models\Vehicle::MODES[$vehicle->vehicleType->transport_mode] }}</td>
                        <td>
                            {{ $vehicle->vehicleType->name }}
                            <small class="d-block text-muted">{{ $vehicle->vehicleSubtype?->name }}</small>
                        </td>
                        <td>{{ $vehicle->year_built ?? '—' }}</td>
                        <td>{{ $vehicle->bus?->license_plate ?? '—' }}</td>
                        <td>{{ $vehicle->status ?? '—' }}</td>
                        <td><a class="text-link" href="{{ route('admin.vehicles.edit', $vehicle) }}">Bewerken</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8">Er is nog geen materieel toegevoegd.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $vehicles->links('pagination::bootstrap-5') }}
</x-vehicle-layout>
