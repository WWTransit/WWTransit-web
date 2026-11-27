@props(['arrival' => null, 'departure' => null])

@php
    $combined = $arrival && $departure
        && $arrival['scheduled']->eq($departure['scheduled'])
        && $arrival['expected']->eq($departure['expected'])
        && $arrival['status_class'] === $departure['status_class']
        && $arrival['expected']->eq($arrival['scheduled']);
    $events = $combined
        ? ['Aank./vert.' => $arrival]
        : ['Aank.' => $arrival, 'Vert.' => $departure];
@endphp

<div {{ $attributes->merge(['class' => 'trip-stop-times']) }}>
    @foreach ($events as $label => $time)
        @if ($time)
            <div class="trip-time-row" aria-label="{{ $label }}">
                <span class="trip-time-label">{{ $label }}</span>
                <time @class(['trip-time-planned', 'trip-time-cancelled' => $time['status_class'] === 'cancelled']) datetime="{{ $time['scheduled']->toIso8601String() }}" title="Gepland {{ $time['scheduled']->format('d-m-Y H:i:s') }}"><span class="visually-hidden">Gepland </span><span class="trip-time-date">{{ $time['scheduled']->format('d-m') }} </span>{{ $time['scheduled']->format('H:i') }}</time>
                @if (in_array($time['status_class'], ['live', 'delayed', 'early'], true))
                    <time class="trip-time-expected trip-time-{{ $time['status_class'] }}" datetime="{{ $time['expected']->toIso8601String() }}" title="Actueel: {{ $time['status'] }}"><span class="visually-hidden">Actueel </span><span class="trip-time-date">{{ $time['expected']->format('d-m') }} </span>{{ $time['expected']->format('H:i') }}<span class="visually-hidden"> · {{ $time['status'] }}</span></time>
                @else
                    <span class="trip-time-unavailable" title="{{ $time['status_class'] === 'cancelled' ? 'Uitgevallen' : 'Geen actuele tijd beschikbaar' }}">—<span class="visually-hidden"> {{ $time['status'] }}</span></span>
                @endif
            </div>
        @endif
    @endforeach
    @if (! $arrival && ! $departure)
        <span class="trip-time-unavailable">Geen tijden beschikbaar</span>
    @endif
</div>
