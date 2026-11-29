@props(['legs'])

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
            @endif
        </li>
    @endforeach
</ol>
