<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Reisplanner — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <h1 class="section-heading">Reisplanner</h1>
                <p class="section-intro">Plan je reis met ÖBB. Kies twee stations en een vertrekmoment. Alle tijden in Europe/Vienna.</p>
                <form action="{{ route('oebb-planner.index') }}" method="GET" class="row g-3 align-items-start mb-4" data-oebb-planner data-location-url="{{ route('oebb-planner.locations') }}">
                    @foreach (['from' => 'Van', 'to' => 'Naar'] as $field => $label)
                        <div class="col-md-4" data-planner-station>
                            <label class="form-label" for="planner-{{ $field }}">{{ $label }}</label>
                            <div class="position-relative">
                                <input class="form-control" id="planner-{{ $field }}" name="{{ $field }}Name" value="{{ old($field.'Name', $search[$field.'Name'] ?? '') }}" required maxlength="100" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="planner-{{ $field }}-results" aria-describedby="planner-{{ $field }}-status" placeholder="Typ een stationsnaam">
                                <input type="hidden" name="{{ $field }}" value="{{ old($field, $search[$field] ?? '') }}">
                                <ul class="list-group position-absolute w-100 shadow z-3" id="planner-{{ $field }}-results" role="listbox" aria-label="{{ $label }}: stationsuggesties" hidden></ul>
                            </div>
                            <small id="planner-{{ $field }}-status" role="status">Typ minimaal 3 tekens en kies een station.</small>
                        </div>
                    @endforeach
                    <div class="col-md-4">
                        <label class="form-label" for="planner-date">Vertrekdatum en tijd</label>
                        <input class="form-control" id="planner-date" name="dateTime" type="datetime-local" required value="{{ old('dateTime', $search['dateTime'] ?? $defaultDateTime) }}">
                    </div>
                    <div class="col-12"><button class="btn btn-brand" type="submit">Plan mijn reis</button></div>
                </form>
                <noscript><p class="alert alert-info">Schakel JavaScript in om stations te kiezen uit de suggesties.</p></noscript>
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                @if ($error)
                    <div class="alert alert-danger" role="alert">{{ $error }}</div>
                @elseif (isset($search['from'], $search['to']))
                    <h2 class="h4 mb-3">Reisopties van {{ $search['fromName'] }} naar {{ $search['toName'] }}</h2>
                    @forelse ($journeys as $journey)
                        <article class="border rounded p-3 p-md-4 mb-3 bg-white">
                            <h3 class="h5">{{ $journey['departure']->format('H:i') }} → {{ $journey['arrival']->format('H:i') }}</h3>
                            <p>{{ $journey['departure']->format('d-m-Y') }}@if (! $journey['departure']->isSameDay($journey['arrival'])) → {{ $journey['arrival']->format('d-m-Y') }}@endif · {{ intdiv($journey['duration'], 60) }} uur {{ $journey['duration'] % 60 }} min · {{ $journey['transfers'] === 0 ? 'Rechtstreeks' : $journey['transfers'].' '.($journey['transfers'] === 1 ? 'overstap' : 'overstappen') }}</p>
                            <p>{{ $journey['summary'] }}</p>
                            @if ($journey['reference'])
                                <a class="btn btn-brand mb-3" href="{{ route('oebb-planner.show', ['journey' => $journey['reference']]) }}">Bekijk reis en kaart</a>
                            @endif
                            @if ($journey['cancelled'])
                                <p class="alert alert-danger">Een of meer reisdelen zijn uitgevallen.</p>
                            @endif
                            <details>
                                <summary class="text-link">Toon reisdelen en overstapstations</summary>
                                <x-oebb-journey-legs :legs="$journey['legs']" />
                            </details>
                        </article>
                    @empty
                        <p role="status">Geen reizen gevonden. Probeer andere stations of een ander vertrekmoment.</p>
                    @endforelse
                @endif
                <p class="departure-source">Bron: <a href="https://fahrplan.oebb.at/">ÖBB</a>. Actuele informatie is niet voor elke verbinding beschikbaar.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
