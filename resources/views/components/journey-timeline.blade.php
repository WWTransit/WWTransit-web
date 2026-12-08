@props(['legs', 'showStops' => true])

<ol class="journey-timeline">
    @foreach ($legs as $legIndex => $leg)
        @if ($leg['transfer'])
            <li class="journey-transfer">
                <x-icon name="route" />
                <div>
                    <strong>Overstappen in {{ $leg['origin'] }}</strong>
                    <p>{{ $leg['duration'] < 0 ? 'Aansluiting mogelijk niet haalbaar' : $leg['duration'].' min overstaptijd' }} · {{ $leg['departure']->format('H:i') }} → {{ $leg['arrival']->format('H:i') }}</p>
                    @if (($legs[$legIndex - 1]['arrival_platform'] ?? null) && ($legs[$legIndex + 1]['departure_platform'] ?? null))
                        <p>Perron {{ $legs[$legIndex - 1]['arrival_platform'] }} → {{ $legs[$legIndex + 1]['departure_platform'] }}</p>
                    @endif
                </div>
            </li>
        @else
            <li @class(['journey-leg-card', 'journey-leg-cancelled' => $leg['cancelled']])>
                <div class="journey-route">
                    @foreach (['departure' => 'Vertrek', 'arrival' => 'Aankomst'] as $event => $label)
                        <div class="journey-timeline-row journey-endpoint">
                            <div class="journey-endpoint-time">
                                <time @class([
                                    'journey-time',
                                    'journey-time-cancelled' => $leg['cancelled'],
                                    'journey-time-delayed' => ! $leg['cancelled'] && $leg['realtime_'.$event] && $leg['planned_'.$event] && $leg[$event]->gt($leg['planned_'.$event]),
                                    'journey-time-early' => ! $leg['cancelled'] && $leg['realtime_'.$event] && $leg['planned_'.$event] && $leg[$event]->lt($leg['planned_'.$event]),
                                ]) datetime="{{ $leg[$event]->toIso8601String() }}" title="{{ $leg[$event]->format('d-m-Y H:i') }}">{{ $leg[$event]->format('H:i') }}</time>
                                @if ($leg['planned_'.$event] && ! $leg['planned_'.$event]->eq($leg[$event]))
                                    <small>gepland {{ $leg['planned_'.$event]->format('H:i') }}</small>
                                @endif
                                @if (! $leg[$event]->isSameDay($legs[0]['departure']))
                                    <small>{{ $leg[$event]->format('d-m') }}</small>
                                @endif
                            </div>
                            <span class="journey-node" aria-hidden="true"></span>
                            <div class="journey-station">
                                <strong>{{ $event === 'departure' ? $leg['origin'] : $leg['destination'] }}</strong>
                                <span class="visually-hidden">{{ $label }}@if (! $leg['walking']) · {{ $leg['cancelled'] ? 'Uitgevallen' : ($leg['realtime_'.$event] ? 'Actueel' : 'Gepland') }}@endif</span>
                            </div>
                            @if (! $leg['walking'])
                                <span class="journey-platform-badge">Perron {{ $leg[$event.'_platform'] ?? 'onbekend' }}</span>
                            @endif
                        </div>
                        @if ($event === 'departure')
                            <div class="journey-leg-info">
                                <span class="journey-service"><x-icon :name="$leg['icon'] ?? ($leg['walking'] ? 'route' : 'train')" /> {{ $leg['line'] }}</span>
                                <span class="journey-leg-direction">→ {{ $leg['destination'] }}</span>
                                @if ($leg['cancelled'])<span class="badge text-bg-danger">Uitgevallen</span>@endif
                                @if ($leg['walking'])<span class="journey-leg-duration">{{ $leg['duration'] }} min lopen @if ($leg['distance'] !== null) · {{ $leg['distance'] }} meter @endif</span>@endif
                            </div>
                        @endif
                        @if ($showStops && $event === 'departure' && ! $leg['walking'])
                            <details class="journey-stops">
                                <summary class="journey-stops-toggle">
                                    <span>Tussenstations tonen @if ($leg['stops'] !== null)<span class="journey-stop-count">{{ count($leg['stops']) }}</span>@endif</span>
                                    <span class="journey-toggle-chevron" aria-hidden="true"></span>
                                </summary>
                                @if ($leg['stops'] === null)
                                    <p class="journey-stop-message">Voor dit reisdeel zijn geen tussenhaltes aangeleverd.</p>
                                @elseif ($leg['stops'] === [])
                                    <p class="journey-stop-message">Dit reisdeel heeft geen tussenstations in de aangeleverde gegevens.</p>
                                @else
                                    <ol class="journey-intermediate-stops" aria-label="Tussenstations van {{ $leg['line'] }}">
                                        @foreach ($leg['stops'] as $stop)
                                            <li class="journey-timeline-row journey-intermediate">
                                                <x-trip-stop-times :arrival="$stop['arrival']" :departure="$stop['departure']" />
                                                <span class="journey-node" aria-hidden="true"></span>
                                                <div class="journey-station">
                                                    <strong>{{ $stop['name'] }}</strong>
                                                    @if ($stop['cancelled'])<small class="journey-stop-cancelled">Deze halte vervalt</small>@endif
                                                </div>
                                                <div class="journey-stop-platform">
                                                    <span>Aank.: {{ $stop['arrival_platform'] ?? 'Onbekend' }}</span>
                                                    @if ($stop['arrival_platform'] && $stop['planned_arrival_platform'] && $stop['arrival_platform'] !== $stop['planned_arrival_platform'])<small>Was {{ $stop['planned_arrival_platform'] }}</small>@endif
                                                    <span>Vert.: {{ $stop['departure_platform'] ?? 'Onbekend' }}</span>
                                                    @if ($stop['departure_platform'] && $stop['planned_departure_platform'] && $stop['departure_platform'] !== $stop['planned_departure_platform'])<small>Was {{ $stop['planned_departure_platform'] }}</small>@endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ol>
                                    <p class="journey-stop-message">Tijden: gepland · actueel. Een streepje betekent dat er geen actuele tijd beschikbaar is. Doorgestreepte tijden betekenen uitval.</p>
                                @endif
                            </details>
                        @endif
                    @endforeach
                    @if (! $leg['walking'] && ! $leg['transfer'])
                        <div class="journey-leg-actions">
                            <button class="btn btn-outline-brand" type="button" disabled>Toevoegen aan mijn ritten</button>
                        </div>
                    @endif
                </div>
            </li>
        @endif
    @endforeach
</ol>
