<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Beheer — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link mb-4" href="{{ route('home') }}">← Terug naar de homepage</a>
            <h1 class="section-heading mb-3">Beheer</h1>
            <p class="section-intro">Welkom in het beheer van WWTransit.</p>
            <p>Beheer haltes en materieel van vervoerders.</p>
            <a class="btn btn-brand" href="{{ route('admin.stops.index') }}">Haltes beheren</a>
            <a class="btn btn-brand" href="{{ route('admin.vehicles.index') }}">Materieel beheren</a>
            <a class="btn btn-brand" href="{{ route('admin.operators.index') }}">Vervoerders beheren</a>
        </main>

        <x-site-footer />
    </body>
</html>
