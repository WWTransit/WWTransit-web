<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>{{ $operator->exists ? 'Vervoerder bewerken' : 'Vervoerder toevoegen' }} — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link" href="{{ route('admin.operators.index') }}">← Terug naar vervoerders</a>
            <h1 class="section-heading mt-4 mb-3">{{ $operator->exists ? 'Vervoerder bewerken' : 'Vervoerder toevoegen' }}</h1>
            @if (session('status'))
                <p class="alert alert-success" role="status">{{ session('status') }}</p>
            @endif
            @error('operator')<p class="alert alert-warning" role="alert">{{ $message }}</p>@enderror

            <form method="POST" action="{{ $operator->exists ? route('admin.operators.update', $operator) : route('admin.operators.store') }}" class="mb-5">
                @csrf
                @if ($operator->exists)
                    @method('PATCH')
                @endif
                <div class="mb-3">
                    <label for="operator-name" class="form-label">Naam van de vervoerder</label>
                    <input id="operator-name" name="name" type="text" value="{{ old('name', $operator->name) }}" required maxlength="255" @class(['form-control', 'is-invalid' => $errors->has('name')]) @error('name') aria-invalid="true" aria-describedby="operator-name-error" @enderror>
                    @error('name')<p id="operator-name-error" class="text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-brand" type="submit">{{ $operator->exists ? 'Wijzigingen opslaan' : 'Vervoerder toevoegen' }}</button>
                <a class="btn btn-outline-brand" href="{{ route('admin.operators.index') }}">Annuleren</a>
            </form>

            @if ($operator->exists)
                <section aria-labelledby="delete-title">
                    <h2 id="delete-title" class="h4">Vervoerder verwijderen</h2>
                    @if ($operator->trips_count > 0)
                        <p>Deze vervoerder heeft nog gekoppelde ritten en kan niet worden verwijderd.</p>
                    @else
                        <p>Verwijderen is definitief.</p>
                        <form method="POST" action="{{ route('admin.operators.destroy', $operator) }}" onsubmit="return confirm('Deze vervoerder definitief verwijderen?')">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-outline-danger" type="submit">Vervoerder verwijderen</button>
                        </form>
                    @endif
                </section>
            @endif
        </main>

        <x-site-footer />
    </body>
</html>
