<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Treinen zoeken — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <h1 class="section-heading">Treinen zoeken</h1>
                <p class="section-intro">Zoek op ritnummer in de gegevens van ÖBB en selecteer een trein voor actuele ritinformatie. Tijden in {{ $timezone }}.</p>
                <form action="{{ route('oebb-trains.index') }}" method="GET" class="row g-3 align-items-end mb-4">
                    <div class="col-md-4">
                        <label class="form-label" for="train-number">Ritnummer</label>
                        <input class="form-control" id="train-number" name="number" inputmode="numeric" pattern="[0-9]{1,8}" maxlength="8" required value="{{ old('number', $search['number'] ?? '') }}" placeholder="Bijvoorbeeld 26060">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="train-date">Datum en tijd (optioneel)</label>
                        <input class="form-control" id="train-date" name="dateTime" type="datetime-local" value="{{ old('dateTime', $search['dateTime'] ?? '') }}" aria-describedby="train-date-help">
                        <small id="train-date-help">Laat leeg om rond dit moment te zoeken.</small>
                    </div>
                    <div class="col-md-3"><button class="btn btn-brand" type="submit">Treinen zoeken</button></div>
                </form>
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                @if ($error)
                    <div class="alert alert-danger" role="alert">
                        {{ $error }}
                        <a href="{{ $expired ? route('oebb-trains.index', $search) : $refreshUrl }}">{{ $expired ? 'Opnieuw zoeken' : 'Opnieuw proberen' }}</a>
                    </div>
                @elseif ($trip)
                    <a class="text-link" href="{{ route('oebb-trains.index', $search) }}">← Terug naar de zoekresultaten</a>
                    <h2 class="h4 mt-4">{{ $trip['line']['name'] ?? 'Trein' }} naar {{ $trip['destination']['name'] ?? 'onbekende bestemming' }}</h2>
                    @if ($trip['cancelled'] ?? false)
                        <p class="alert alert-danger" role="alert">Deze rit is uitgevallen.</p>
                    @endif
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                        <a class="btn btn-brand" href="{{ $refreshUrl }}">Ritdetails verversen</a>
                        <label class="form-check"><input class="form-check-input" type="checkbox" data-oebb-refresh> Elke 60 seconden verversen</label>
                    </div>
                    <div class="departure-table-wrap">
                        <table class="table departure-table trip-table align-middle mb-0">
                            <caption class="visually-hidden">Haltes in rijvolgorde, met geplande en actuele tijden.</caption>
                            <thead><tr><th scope="col">Gepland · actueel</th><th scope="col">Halte</th><th scope="col">Perron</th></tr></thead>
                            <tbody>
                                @foreach ($stops as $stop)
                                    <tr>
                                        <td><x-trip-stop-times :arrival="$stop['arrival']" :departure="$stop['departure']" /></td>
                                        <td><strong>{{ $stop['name'] }}</strong>@if ($stop['cancelled'])<small>Deze halte vervalt</small>@endif</td>
                                        <td>{{ $stop['platform'] ?? $stop['planned_platform'] ?? 'Onbekend' }}@if ($stop['platform'] && $stop['planned_platform'] && $stop['platform'] !== $stop['planned_platform'])<small>Was {{ $stop['planned_platform'] }}</small>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="departure-count">Opgevraagd om {{ $updatedAt->format('d-m-Y H:i:s') }}. Een streepje betekent dat er geen actuele tijd beschikbaar is. Doorgestreepte tijden betekenen uitval.</p>
                @elseif (isset($search['number']))
                    <h2 class="h4">Resultaten voor ritnummer {{ $search['number'] }}</h2>
                    @forelse ($trips as $result)
                        <article class="border rounded p-3 mb-3">
                            <h3 class="h5">{{ $result['line']['name'] }}</h3>
                            <p>{{ $result['origin']['name'] ?? 'Onbekend vertrekpunt' }} → {{ $result['destination']['name'] ?? 'Onbekende bestemming' }}</p>
                            @if ($result['departure_at'])
                                <p>Gepland vertrek: <time datetime="{{ $result['departure_at']->toIso8601String() }}">{{ $result['departure_at']->format('d-m-Y H:i') }}</time></p>
                            @endif
                            <a class="btn btn-brand" href="{{ route('oebb-trains.index', [...$search, 'trip' => $result['reference']]) }}">Selecteer deze trein</a>
                        </article>
                    @empty
                        <p role="status">Geen treinen gevonden met dit ritnummer rond het gekozen tijdstip. Probeer een andere datum of tijd.</p>
                    @endforelse
                @endif
                <p class="departure-source">Bron: <a href="https://fahrplan.oebb.at/">ÖBB</a>. Beschikbaarheid en actualiteit verschillen per trein.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
