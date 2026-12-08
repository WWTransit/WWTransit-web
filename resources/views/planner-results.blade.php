<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="csrf-token" content="{{ csrf_token() }}">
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
                <x-transitous-planner-form :search="$search" />
                @if ($error)
                    <div class="alert alert-danger" role="alert">{{ $error }} <a href="{{ $retryUrl }}">Opnieuw proberen</a></div>
                @else
                    <x-journey-results :journeys="$journeys" />
                @endif
                <p class="departure-source">Bron: <a href="https://transitous.org/">Transitous</a> en de <a href="https://transitous.org/sources/">oorspronkelijke gegevensleveranciers</a>. Actuele informatie is niet voor elke verbinding beschikbaar.</p>
            </div>
        </main>
        <x-site-footer />
    </body>
</html>
