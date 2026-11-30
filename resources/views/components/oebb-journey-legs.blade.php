@props(['legs', 'showStops' => false])

<ol class="list-unstyled mt-3 mb-0">
    @foreach ($legs as $leg)
        <li class="border-top py-3">
            @if ($leg['transfer'])
                <strong>Overstappen in {{ $leg['origin'] }}</strong>
                <p class="mb-0">{{ $leg['duration'] < 0 ? 'Aansluiting mogelijk niet haalbaar' : $leg['duration'].' min overstaptijd' }} · {{ $leg['departure']->format('H:i') }} → {{ $leg['arrival']->format('H:i') }}</p>
            @else
                <strong>{{ $leg['line'] }}: {{ $leg['origin'] }} → {{ $leg['destination'] }}</strong>
                @if ($leg['cancelled'])<span class="badge text-bg-danger">Uitgevallen</span>@endif
                @if ($leg['walking'])
                    <p class="mb-0">{{ $leg['duration'] }} min lopen @if ($leg['distance'] !== null) · {{ $leg['distance'] }} meter @endif</p>
                @endif
                <div>
                    Vertrek <time datetime="{{ $leg['departure']->toIso8601String() }}">{{ $leg['departure']->format('d-m H:i') }}</time>
                    @if ($leg['planned_departure'] && ! $leg['planned_departure']->eq($leg['departure']))<span class="text-muted">(gepland {{ $leg['planned_departure']->format('H:i') }})</span>@endif
                    @if (! $leg['walking'])<small>· {{ $leg['realtime_departure'] ? 'Actueel' : 'Gepland' }}</small>@endif
                    @if ($leg['departure_platform']) · Perron {{ $leg['departure_platform'] }}@endif
                </div>
                <div>
                    Aankomst <time datetime="{{ $leg['arrival']->toIso8601String() }}">{{ $leg['arrival']->format('d-m H:i') }}</time>
                    @if ($leg['planned_arrival'] && ! $leg['planned_arrival']->eq($leg['arrival']))<span class="text-muted">(gepland {{ $leg['planned_arrival']->format('H:i') }})</span>@endif
                    @if (! $leg['walking'])<small>· {{ $leg['realtime_arrival'] ? 'Actueel' : 'Gepland' }}</small>@endif
                    @if ($leg['arrival_platform']) · Perron {{ $leg['arrival_platform'] }}@endif
                </div>
                @if ($showStops && ! $leg['walking'])
                    <details class="mt-3">
                        <summary class="btn btn-outline-secondary">Tussenstations tonen @if ($leg['stops'] !== null) ({{ count($leg['stops']) }}) @endif</summary>
                        @if ($leg['stops'] === null)
                            <p class="mt-3 mb-0">ÖBB levert voor dit reisdeel geen tussenhaltes aan.</p>
                        @elseif ($leg['stops'] === [])
                            <p class="mt-3 mb-0">Dit reisdeel heeft geen tussenstations in de aangeleverde gegevens.</p>
                        @else
                            <div class="departure-table-wrap mt-3">
                                <table class="table departure-table trip-table align-middle mb-0">
                                    <caption class="visually-hidden">Tussenstations van {{ $leg['line'] }}, van {{ $leg['origin'] }} naar {{ $leg['destination'] }}. Aankomst en vertrek met geplande en beschikbare actuele tijden.</caption>
                                    <thead><tr><th scope="col">Gepland · actueel</th><th scope="col">Tussenstation</th><th scope="col">Perron</th></tr></thead>
                                    <tbody>
                                        @foreach ($leg['stops'] as $stop)
                                            <tr>
                                                <td><x-trip-stop-times :arrival="$stop['arrival']" :departure="$stop['departure']" /></td>
                                                <td><strong>{{ $stop['name'] }}</strong>@if ($stop['cancelled'])<small>Deze halte vervalt</small>@endif</td>
                                                <td>
                                                    <div>Aank.: {{ $stop['arrival_platform'] ?? 'Onbekend' }}@if ($stop['arrival_platform'] && $stop['planned_arrival_platform'] && $stop['arrival_platform'] !== $stop['planned_arrival_platform'])<small>Was {{ $stop['planned_arrival_platform'] }}</small>@endif</div>
                                                    <div>Vert.: {{ $stop['departure_platform'] ?? 'Onbekend' }}@if ($stop['departure_platform'] && $stop['planned_departure_platform'] && $stop['departure_platform'] !== $stop['planned_departure_platform'])<small>Was {{ $stop['planned_departure_platform'] }}</small>@endif</div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <p class="mt-2 mb-0 small">Een streepje betekent dat er geen actuele tijd beschikbaar is. Doorgestreepte tijden betekenen uitval.</p>
                        @endif
                    </details>
                @endif
            @endif
        </li>
    @endforeach
</ol>
