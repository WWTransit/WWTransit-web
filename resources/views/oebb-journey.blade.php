<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Reisdetails — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <a class="text-link" href="{{ $searchUrl }}">← Terug naar de reisplanner</a>
                <h1 class="section-heading mt-3">Reisdetails</h1>
                @if ($error)
                    <div class="alert alert-danger" role="alert">
                        {{ $error }}
                        <a href="{{ $expired ? $searchUrl : $refreshUrl }}">{{ $expired ? 'Opnieuw plannen' : 'Opnieuw proberen' }}</a>
                    </div>
                @else
                    <h2 class="h4">{{ $journey['legs'][0]['origin'] }} → {{ $journey['legs'][array_key_last($journey['legs'])]['destination'] }}</h2>
                    <p>{{ $journey['departure']->format('d-m-Y H:i') }} → {{ $journey['arrival']->format('d-m-Y H:i') }} · {{ $journey['transfers'] }} {{ $journey['transfers'] === 1 ? 'overstap' : 'overstappen' }}</p>
                    @if ($journey['cancelled'])<p class="alert alert-danger">Een of meer reisdelen zijn uitgevallen.</p>@endif
                    <a class="btn btn-brand mb-3" href="{{ $refreshUrl }}">Reisdetails verversen</a>
                    @if ($map['segments'] || $map['stations'])
                        <section aria-labelledby="journey-map-title" class="mb-4">
                            <h2 id="journey-map-title" class="h4">De volledige reis op de kaart</h2>
                            <div class="journey-map rounded border" data-journey-map="{{ json_encode($map, JSON_THROW_ON_ERROR) }}" data-tile-url="{{ config('services.oebb.map_tile_url') }}" role="region" aria-label="Routekaart van de gehele reis"></div>
                            <p class="mt-2" data-map-status role="status">Bolletjes tonen de haltes; grotere oranje bolletjes zijn overstapstations. Elke lijnkleur hoort bij een reisdeel.</p>
                            @if ($map['incomplete'])
                                <p class="alert alert-info">Voor delen van deze reis ontbreekt gedetailleerde routegeometrie. Gestippelde lijnen verbinden daar de bekende haltes schematisch en volgen niet het exacte spoor of looppad.</p>
                            @endif
                            <noscript><p>Schakel JavaScript in om de kaart te bekijken. De reisdelen staan hieronder.</p></noscript>
                        </section>
                    @else
                        <p class="alert alert-info">Voor deze reis zijn geen kaartcoördinaten beschikbaar.</p>
                    @endif
                    <h2 class="h4">Reisdelen en overstappen</h2>
                    <x-journey-timeline :legs="$journey['legs']" />
                    <button class="btn btn-outline-brand mt-3" type="button" disabled>Toevoegen aan mijn ritten</button>
                    <p class="departure-count">Opgevraagd om {{ $updatedAt->format('d-m-Y H:i:s') }} · Tijden in Europe/Vienna. Actuele informatie is niet voor elke verbinding beschikbaar.</p>
                @endif
                <p class="departure-source">Reisgegevens: <a href="https://fahrplan.oebb.at/">ÖBB</a>.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
