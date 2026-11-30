<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Alle haltes van je rit, met geplande tijden en beschikbare actuele reisinformatie.">
        <meta name="theme-color" content="#1c6266">
        <title>Ritdetails — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <a class="text-link mb-4" href="{{ $boardUrl }}">← Terug naar de vertrekstaat</a>
                <div class="row align-items-end gy-3 mb-4">
                    <div class="col-md-8">
                        <h1 class="section-heading">Ritdetails</h1>
                        <p class="section-intro mb-0">Alle haltes, van beginpunt tot eindpunt. Tijden in {{ $timezone }}.</p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <a class="btn btn-brand" href="{{ $tripUrl }}"><x-icon name="clock" /> Ritdetails verversen</a>
                    </div>
                </div>
                @if ($error)
                    <div class="departure-empty departure-error" role="alert">
                        <x-icon name="info" />
                        <h2>Rit niet beschikbaar</h2>
                        <p>{{ $error }}</p>
                    </div>
                @else
                    @foreach ($legs as $leg)
                        <section class="mb-4" aria-label="{{ $leg['line'] }} naar {{ $leg['destination'] }}">
                            <h2 class="h4 mb-3">{{ $leg['line'] }} naar {{ $leg['destination'] }}@if ($leg['date']) <span class="text-muted">({{ $leg['date']->format('d-m-Y') }})</span>@endif</h2>
                            @if ($leg['cancelled'])
                                <p class="alert alert-danger" role="alert">Deze rit is uitgevallen.</p>
                            @endif
                            @php($mapId = 'trip-map-'.$loop->index)
                            <div class="mb-4" data-trip-map="{{ json_encode($leg['map'], JSON_THROW_ON_ERROR) }}" data-tile-url="{{ config('services.transitous.map_tile_url') }}">
                                <form data-route-form>
                                    <fieldset class="row gy-3 align-items-end mb-3" data-route-controls disabled>
                                        <legend class="h5">Traject op de kaart</legend>
                                        <div class="col-sm-6 col-md-4">
                                            <label class="form-label" for="{{ $mapId }}-origin">Van halte</label>
                                            <select class="form-select" id="{{ $mapId }}-origin" data-route-origin>
                                                @foreach ($leg['stops'] as $index => $stop)
                                                    <option value="{{ $index }}">{{ $stop['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-sm-6 col-md-4">
                                            <label class="form-label" for="{{ $mapId }}-destination">Naar halte</label>
                                            <select class="form-select" id="{{ $mapId }}-destination" data-route-destination>
                                                @foreach ($leg['stops'] as $index => $stop)
                                                    <option value="{{ $index }}" @selected($loop->last)>{{ $stop['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-auto">
                                            <button class="btn btn-outline-brand" type="submit">Toon traject</button>
                                        </div>
                                    </fieldset>
                                </form>
                                <div id="{{ $mapId }}" class="journey-map rounded border" data-map-canvas role="region" aria-label="Routekaart van {{ $leg['line'] }}"></div>
                                <p class="form-text mt-2" data-map-status role="status" aria-live="polite">De kaart wordt geladen.</p>
                                <noscript><p>Schakel JavaScript in om de kaart te gebruiken. De haltes en tijden staan hieronder.</p></noscript>
                            </div>
                            <div class="departure-table-wrap">
                                <table class="table departure-table trip-table align-middle mb-0">
                                    <caption class="visually-hidden">Haltes in rijvolgorde. Per halte aankomst boven vertrek, met de geplande tijd links en de actuele tijd rechts.</caption>
                                    <thead><tr><th scope="col">Tijden <span class="trip-time-heading">Gepland · actueel</span></th><th scope="col">Halte</th><th scope="col">Perron / halte</th></tr></thead>
                                    <tbody>
                                        @foreach ($leg['stops'] as $stop)
                                            <tr>
                                                <td><x-trip-stop-times :arrival="$stop['arrival']" :departure="$stop['departure']" /></td>
                                                <td><strong>{{ $stop['name'] }}</strong>@if ($stop['cancelled'])<small>Deze halte vervalt</small>@endif</td>
                                                <td class="departure-platform">
                                                    {{ $stop['track'] ?? 'Onbekend' }}
                                                    @if ($stop['scheduled_track'] && $stop['track'] !== $stop['scheduled_track'])
                                                        <small>Was {{ $stop['scheduled_track'] }}</small>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endforeach
                    <p class="departure-count">Opgevraagd om {{ $updatedAt->format('H:i:s') }} · Gebruik de verversknop voor nieuwe informatie.</p>
                    <div class="departure-legend">
                        <x-icon name="info" />
                        <p>Links staat de <strong>geplande tijd</strong>, rechts de <strong>actuele tijd</strong>: groen bij op tijd, rood bij vertraging en blauw bij eerder rijden. Een streepje betekent dat er geen actuele tijd beschikbaar is. Bij uitval is de geplande tijd doorgestreept. Gelijke aankomst- en vertrektijden zonder afwijking delen één regel.</p>
                    </div>
                @endif
                <p class="departure-source">Bron: <a href="https://transitous.org/" target="_blank" rel="noopener noreferrer">Transitous</a> en de <a href="https://transitous.org/sources/" target="_blank" rel="noopener noreferrer">oorspronkelijke gegevensleveranciers</a>.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
