@props(['journeys', 'detailsRoute' => null])

@if (count($journeys))
    <div class="journey-results" data-journey-results>
        <div class="journey-options">
            <h2 class="h4 journey-results-heading">Reisopties</h2>
            <nav class="journey-option-list" aria-label="Reisopties">
                @foreach ($journeys as $index => $journey)
                    <a class="journey-option" href="#journey-detail-{{ $index }}" data-journey-choice>
                        <strong>{{ $journey['departure']->format('H:i') }} → {{ $journey['arrival']->format('H:i') }}</strong>
                        <span>{{ intdiv($journey['duration'], 60) }} uur {{ $journey['duration'] % 60 }} min · {{ $journey['transfers'] === 0 ? 'Rechtstreeks' : $journey['transfers'].' overstap'.($journey['transfers'] === 1 ? '' : 'pen') }}</span>
                        <small>{{ $journey['departure']->format('d-m-Y') }}@if (! $journey['departure']->isSameDay($journey['arrival'])) → {{ $journey['arrival']->format('d-m-Y') }}@endif</small>
                        @if ($journey['cancelled'])
                            <span class="text-danger">Bevat uitgevallen reisdelen</span>
                        @endif
                    </a>
                @endforeach
            </nav>
        </div>

        <div class="journey-details">
            <button class="journey-back btn btn-outline-brand mb-3" type="button" data-journey-back>← Alle reisopties</button>
            @foreach ($journeys as $index => $journey)
                <section id="journey-detail-{{ $index }}" data-journey-detail>
                    <div class="journey-results-heading">
                        <h2 class="h4 mb-0" tabindex="-1">Reis van {{ $journey['departure']->format('H:i') }} tot {{ $journey['arrival']->format('H:i') }}</h2>
                        <button class="btn btn-outline-brand" type="button" disabled>Hele reis toevoegen aan mijn ritten</button>
                    </div>
                    @if ($journey['cancelled'])
                        <p class="alert alert-danger">Een of meer reisdelen zijn uitgevallen.</p>
                    @endif
                    <x-journey-timeline :legs="$journey['legs']" :show-stops="false" />
                    <div class="d-flex flex-wrap gap-3 mt-3">
                        <button class="btn btn-outline-brand" type="button" disabled>Toevoegen aan mijn ritten</button>
                        @if ($detailsRoute && ($journey['reference'] ?? null))
                            <a class="btn btn-brand" href="{{ route($detailsRoute, ['journey' => $journey['reference']]) }}">Bekijk reis en kaart</a>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>
    </div>
@else
    <p role="status">Geen reizen gevonden. Probeer andere haltes of een ander vertrekmoment.</p>
@endif
