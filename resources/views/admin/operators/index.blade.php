<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Vervoerders beheren — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link" href="{{ route('admin.index') }}">← Terug naar beheer</a>
            <h1 class="section-heading mt-4 mb-3">Vervoerders beheren</h1>
            @if (session('status'))
                <p class="alert alert-success" role="status">{{ session('status') }}</p>
            @endif
            <a class="btn btn-brand mb-4" href="{{ route('admin.operators.create') }}">Vervoerder toevoegen</a>

            <div class="table-responsive">
                <table class="table align-middle">
                    <caption>Bestaande WWTransit-vervoerders</caption>
                    <thead><tr><th scope="col">Naam</th><th scope="col">Gekoppelde ritten</th><th scope="col">Beheer</th></tr></thead>
                    <tbody>
                        @forelse ($operators as $operator)
                            <tr>
                                <td>{{ $operator->name }}</td>
                                <td>{{ $operator->trips_count }}</td>
                                <td><a href="{{ route('admin.operators.edit', $operator) }}">Bewerken <span class="visually-hidden">{{ $operator->name }}</span></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">Er zijn nog geen vervoerders toegevoegd.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $operators->links('pagination::bootstrap-5') }}
        </main>

        <x-site-footer />
    </body>
</html>
