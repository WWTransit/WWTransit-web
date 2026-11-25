<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Haltes beheren — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link" href="{{ route('admin.index') }}">← Terug naar beheer</a>
            <h1 class="section-heading mt-4 mb-3">Haltes beheren</h1>
            <p>Open een halte om de naam te wijzigen, bronverwijzingen te bekijken en in de omgeving te zoeken.</p>
            @if (session('status'))
                <p class="alert alert-success" role="status">{{ session('status') }}</p>
            @endif
            @error('stop')<p class="alert alert-warning" role="alert">{{ $message }}</p>@enderror

            <form method="GET" action="{{ route('admin.stops.index') }}" class="mb-4" role="search">
                <label for="stop-query" class="form-label">Zoek op haltenaam, bronnaam of externe code</label>
                <div class="d-flex gap-2">
                    <input id="stop-query" name="q" value="{{ $search }}" type="search" maxlength="100" class="form-control">
                    <button class="btn btn-brand" type="submit">Zoeken</button>
                </div>
                @error('q')<p class="text-danger mt-2" role="alert">{{ $message }}</p>@enderror
            </form>

            <div class="table-responsive">
                <table class="table align-middle">
                    <caption>Bestaande WWTransit-haltes</caption>
                    <thead><tr><th scope="col">Naam</th><th scope="col">Land</th><th scope="col">Bronverwijzingen</th><th scope="col">Beheer</th></tr></thead>
                    <tbody>
                        @forelse ($stops as $stop)
                            <tr>
                                <td>{{ $stop->name }}</td>
                                <td>{{ $stop->country_code ?? 'Onbekend' }}</td>
                                <td>{{ $stop->identifiers_count }}</td>
                                <td>
                                    <a href="{{ route('admin.stops.edit', $stop) }}">Bekijken <span class="visually-hidden">{{ $stop->name }}</span></a>
                                    @if ($stop->identifiers_count === 0)
                                        <form method="POST" action="{{ route('admin.stops.destroy', $stop) }}" class="mt-2" onsubmit="return confirm('Deze halte zonder bronverwijzingen definitief verwijderen?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-outline-danger btn-sm" type="submit">Verwijderen<span class="visually-hidden">: {{ $stop->name }}</span></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4">Geen haltes gevonden.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $stops->links('pagination::bootstrap-5') }}
        </main>

        <x-site-footer />
    </body>
</html>
