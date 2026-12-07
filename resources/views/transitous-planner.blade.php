<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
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
                <p class="section-intro">Hier kun je straks je reis plannen met Transitous. Deze reisplanner is in ontwikkeling.</p>
            </div>
        </main>
        <x-site-footer :preview="true" />
    </body>
</html>
