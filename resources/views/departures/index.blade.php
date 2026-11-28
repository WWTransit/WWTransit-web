<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Een uur aan OV-vertrekken bij {{ $stopName }}, met reisinformatie van Transitous.">
        <meta name="theme-color" content="#1c6266">
        <title>Vertrektijden {{ $stopName }} — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="departure-page">
            <div class="container">
                <a class="text-link mb-4" href="{{ route('home') }}">← Terug naar de homepage</a>
                <form class="stop-search" role="search" data-stop-search data-search-url="{{ route('stops.search') }}">
                    <label class="stop-search-label" for="stop-search-input">Waar wil je vertrekken?</label>
                    <div class="stop-search-field">
                        <x-icon name="search" />
                        <input id="stop-search-input" class="form-control" type="search" name="text" placeholder="Zoek een halte of station…" autocomplete="off" maxlength="100" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="stop-search-results" aria-describedby="stop-search-status" spellcheck="false">
                        <ul id="stop-search-results" class="stop-search-results" role="listbox" aria-label="Haltes en stations" hidden></ul>
                    </div>
                    <p id="stop-search-status" class="stop-search-status" role="status" aria-live="polite">Typ minimaal 3 tekens. Kies daarna een halte of station uit de suggesties.</p>
                    <noscript><p class="stop-search-status">Voor live zoeken heb je JavaScript nodig. Je kunt het huidige vertrekbord hieronder blijven bekijken.</p></noscript>
                </form>
                <p id="departure-board-status" class="stop-search-status mb-3" role="status" aria-live="polite"></p>
                @fragment('departure-board')
                <section id="departure-board" data-board-url="{{ $boardUrl }}" data-selection-url="{{ route('stops.select') }}" data-identifier-update-url="{{ route('stops.identifiers.update') }}" data-stop-name="{{ $stopName }}" data-board-error="{{ $error ? 'true' : 'false' }}" aria-label="Vertrekbord">
                <div class="row align-items-end gy-4 mb-4">
                    <div class="col-md-8">
                        <span class="eyebrow"><span class="eyebrow-dot" aria-hidden="true"></span> Jouw volgende verbinding</span>
                        <h1 class="section-heading mt-3 mb-2">{{ $stopName }}</h1>
                        <p class="section-intro mb-0">Vertrekken in het gekozen uur. Kies je datum, tijd en vervoersmiddel.</p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <a class="btn btn-brand" href="{{ $boardUrl }}" data-departure-link><x-icon name="clock" /> Vertrektijden verversen</a>
                    </div>
                </div>

                <form action="{{ route('departures.index') }}" method="GET" class="row align-items-end gy-3 mb-4" data-departure-filters>
                    <input type="hidden" name="stopId" value="{{ $stopId }}">
                    <input type="hidden" name="tz" value="{{ $timezone }}">
                    <div class="col-sm-6 col-md-4">
                        <label for="departure-date-time" class="form-label">Datum en tijd</label>
                        <input id="departure-date-time" name="dateTime" type="text" @class(['form-control', 'is-invalid' => $errors->has('dateTime')]) value="{{ old('dateTime', $selectedDateTime) }}" placeholder="dd-mm-jjjj uu:mm" maxlength="16" pattern="[0-9]{2}-[0-9]{2}-[0-9]{4} [0-9]{2}:[0-9]{2}" aria-describedby="departure-date-time-help departure-date-time-error" @if ($errors->has('dateTime')) aria-invalid="true" @endif>
                        <div id="departure-date-time-error" class="invalid-feedback" role="alert">@error('dateTime'){{ $message }}@enderror</div>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <label for="departure-mode" class="form-label">Vervoersmiddel</label>
                        <select id="departure-mode" name="mode" class="form-select">
                            <option value="" @selected($selectedMode === null)>Alles</option>
                            @foreach ($transportModes as $mode => $label)
                                <option value="{{ $mode }}" @selected($selectedMode === $mode)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-auto">
                        <button type="submit" class="btn btn-outline-brand">Filter toepassen</button>
                        <a class="btn btn-outline-brand" href="{{ $nowUrl }}" data-departure-link>Nu</a>
                    </div>
                    <div class="col-12">
                        <p id="departure-date-time-help" class="form-text mb-0">Bijvoorbeeld 28-11-2026 14:00. Laat leeg voor vertrekken vanaf nu. Tijdzone: {{ $timezone }}.</p>
                    </div>
                </form>

                <div class="departure-context">
                    <span><x-icon name="clock" /> {{ $from->format('d-m-Y H:i') }} – {{ $until->format('d-m-Y H:i') }} <small>({{ $timezone }})</small></span>
                    <span><x-icon name="pin" /> Station en haltes binnen {{ $radius }} meter</span>
                </div>

                @if ($error)
                    <div class="departure-empty departure-error" role="alert">
                        <x-icon name="info" />
                        <h2>Even geen verbinding</h2>
                        <p>{{ $error }}</p>
                        <a class="btn btn-outline-brand" href="{{ $boardUrl }}" data-departure-link>Opnieuw proberen <x-icon name="arrow" /></a>
                    </div>
                @elseif ($departures->isEmpty())
                    <div class="departure-empty">
                        <x-icon name="clock" />
                        <h2>Geen vertrekken in dit uur</h2>
                        @if ($selectedMode !== null)
                            <p>Geen vertrekken voor het gekozen vervoersmiddel ({{ $transportModes[$selectedMode] }}) bij {{ $stopName }}. Kies Alles om alle vervoersmiddelen te bekijken.</p>
                        @else
                            <p>Transitous geeft voor het gekozen uur geen vertrekken door bij {{ $stopName }}.</p>
                        @endif
                    </div>
                @else
                    <div class="departure-table-wrap">
                        <table class="table departure-table align-middle mb-0">
                            <caption class="visually-hidden">{{ $departures->count() }} vertrekken bij {{ $stopName }} tussen {{ $from->format('H:i') }} en {{ $until->format('H:i') }}. Gesorteerd op verwachte vertrektijd, of geplande tijd als realtime ontbreekt.</caption>
                            <thead><tr><th scope="col">Vertrek</th><th scope="col">Verbinding</th><th scope="col">Bestemming</th><th scope="col">Perron / halte</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                @foreach ($departures as $departure)
                                    <tr @class(['departure-cancelled' => $departure['cancelled']])>
                                        <td class="departure-time-cell">
                                            <time datetime="{{ $departure['departure']->toIso8601String() }}">{{ $departure['departure']->format('H:i') }}</time>
                                            @if ($departure['departure']->ne($departure['scheduled_departure']))
                                                <small>Gepland {{ $departure['scheduled_departure']->format('H:i') }}</small>
                                            @endif
                                        </td>
                                        <td><span @class(['departure-line', 'mode-'.$departure['mode_icon']])><x-icon :name="$departure['mode_icon']" /> {{ $departure['line'] }}</span><small class="departure-mode">{{ $departure['mode_label'] }}</small></td>
                                        <td class="departure-destination-cell"><a href="{{ route('trips.show', ['tripId' => $departure['trip_id'], 'stopId' => $stopId, 'tz' => $timezone, 'mode' => $selectedMode, 'dateTime' => $selectedDateTime]) }}"><strong>{{ $departure['destination'] }}</strong></a><small>{{ $departure['stop_name'] }}</small></td>
                                        <td class="departure-platform">
                                            {{ $departure['track'] ?? 'Onbekend' }}
                                            @if ($departure['scheduled_track'] && $departure['track'] !== $departure['scheduled_track'])
                                                <small>Was {{ $departure['scheduled_track'] }}</small>
                                            @endif
                                        </td>
                                        <td><span class="departure-status status-{{ $departure['status_class'] }}">{{ $departure['status'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="departure-count">{{ $departures->count() }} vertrekken · Opgevraagd om {{ $updatedAt->format('H:i:s') }} · Gebruik de verversknop voor nieuwe informatie.</p>
                @endif
                </section>
                @endfragment

                <div class="departure-legend">
                    <x-icon name="info" />
                    <p><strong>Gepland</strong> betekent dat er geen actuele vertrekverwachting beschikbaar is. <strong>Op tijd</strong> verschijnt alleen bij een realtimeverwachting zonder afwijking. Een ontbrekend perron tonen we als onbekend.</p>
                </div>
                <p class="departure-source">Bron: <a href="https://transitous.org/" target="_blank" rel="noopener noreferrer">Transitous</a> en de <a href="https://transitous.org/sources/" target="_blank" rel="noopener noreferrer">oorspronkelijke gegevensleveranciers</a>.</p>
            </div>
        </main>

        <x-site-footer />
    </body>
</html>
