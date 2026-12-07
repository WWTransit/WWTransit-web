<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Reisopties — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <a class="text-link mb-4" href="{{ route('transitous-planner.index') }}">← Nieuwe reis plannen</a>
                <h1 class="section-heading">Reisopties</h1>
                <p class="section-intro">Van {{ $search['fromName'] }} naar {{ $search['toName'] }}. Alle tijden in {{ $timezone }}.</p>
                @if ($error)
                    <div class="alert alert-danger" role="alert">{{ $error }} <a href="{{ $retryUrl }}">Opnieuw proberen</a></div>
                @else
                    @forelse ($journeys as $journey)
                        <article class="border rounded p-3 p-md-4 mb-3 bg-white">
                            <h2 class="h5">{{ $journey['departure']->format('H:i') }} → {{ $journey['arrival']->format('H:i') }}</h2>
                            <p>{{ $journey['departure']->format('d-m-Y') }}@if (! $journey['departure']->isSameDay($journey['arrival'])) → {{ $journey['arrival']->format('d-m-Y') }}@endif · {{ intdiv($journey['duration'], 60) }} uur {{ $journey['duration'] % 60 }} min · {{ $journey['transfers'] === 0 ? 'Rechtstreeks' : $journey['transfers'].' '.($journey['transfers'] === 1 ? 'overstap' : 'overstappen') }}</p>
                            <ol class="list-unstyled mb-0">
                                @foreach ($journey['legs'] as $leg)
                                    <li class="border-top py-3">
                                        <strong>{{ $leg['line'] }}</strong>
                                        <p class="mb-0">{{ $leg['departure']->format('d-m-Y H:i') }} {{ $leg['origin'] }} → {{ $leg['arrival']->format('d-m-Y H:i') }} {{ $leg['destination'] }}</p>
                                        @if ($leg['cancelled'])
                                            <span class="text-danger">Uitgevallen</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </article>
                    @empty
                        <p role="status">Geen reizen gevonden. Probeer andere haltes of een ander vertrekmoment.</p>
                    @endforelse
                @endif
                <p class="departure-source">Bron: <a href="https://transitous.org/">Transitous</a> en de <a href="https://transitous.org/sources/">oorspronkelijke gegevensleveranciers</a>. Actuele informatie is niet voor elke verbinding beschikbaar.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
