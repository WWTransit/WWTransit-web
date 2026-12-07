<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Transitous-reisplanner — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />
        <main id="inhoud" class="departure-page">
            <div class="container">
                <h1 class="section-heading">Transitous-reisplanner</h1>
                <p class="section-intro">Plan je reis met Transitous. Kies twee haltes of stations en een vertrekmoment.</p>
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                <form action="{{ route('planner.results') }}" method="GET" class="row g-3 mb-4" data-transitous-planner data-location-url="{{ route('stops.search') }}" data-selection-url="{{ route('stops.select') }}">
                    <input type="hidden" name="provider" value="transitous">
                    <input type="hidden" name="tz" value="{{ old('tz', 'Europe/Amsterdam') }}">
                    @foreach (['from' => 'Van', 'to' => 'Naar'] as $field => $label)
                        <div class="col-md-4" data-planner-station>
                            <label class="form-label" for="transitous-{{ $field }}">{{ $label }}</label>
                            <div class="position-relative">
                                <input class="form-control" id="transitous-{{ $field }}" name="{{ $field }}Name" value="{{ old($field.'Name') }}" placeholder="Zoek een halte of station" required maxlength="100" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="transitous-{{ $field }}-results" aria-describedby="transitous-{{ $field }}-status">
                                <input type="hidden" name="{{ $field }}" value="{{ old($field) }}">
                                <ul class="stop-search-results" id="transitous-{{ $field }}-results" role="listbox" aria-label="{{ $label }}: haltesuggesties" hidden></ul>
                            </div>
                            <small id="transitous-{{ $field }}-status" role="status">Typ minimaal 3 tekens en kies een halte.</small>
                        </div>
                    @endforeach
                    <div class="col-md-4">
                        <label class="form-label" for="transitous-date">Vertrekdatum en tijd</label>
                        <input class="form-control" id="transitous-date" name="dateTime" type="datetime-local" required value="{{ old('dateTime', now('Europe/Amsterdam')->format('Y-m-d\TH:i')) }}" aria-describedby="transitous-timezone">
                        <small id="transitous-timezone">Tijdzone vertrek: <span data-planner-timezone>{{ old('tz', 'Europe/Amsterdam') }}</span></small>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-brand" type="submit">Plan mijn reis</button>
                    </div>
                </form>
                <noscript><p>Schakel JavaScript in om haltes te zoeken en te kiezen.</p></noscript>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
