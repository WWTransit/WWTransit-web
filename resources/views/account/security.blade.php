<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Beveiliging — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link mb-4" href="{{ route('home') }}">← Terug naar de homepage</a>
            <h1 class="section-heading mb-3">Beveiliging</h1>
            <p class="section-intro">Beheer de beveiliging van je WWTransit-account.</p>

            <h2>Tweestapsverificatie</h2>

            @if (session('success'))
                <div class="alert alert-success">
                    {{ session('success') }}
                </div>
            @endif

            @if (auth()->user()->hasEnabledTwoFactorAuthentication())

                <span class="badge text-bg-success">Ingeschakeld</span>

            @elseif (auth()->user()->two_factor_secret)

                <h3>Google Authenticator koppelen</h3>

                <p>Scan onderstaande QR-code met je authenticator-app.</p>

                <div class="bg-white p-3 d-inline-block mb-3">
                    {!! auth()->user()->twoFactorQrCodeSvg() !!}
                </div>

                <form method="POST" action="{{ route('account.security.confirm') }}">
                @csrf

                <div class="mb-3">
                    <label for="code" class="form-label">
                        Verificatiecode
                    </label>

                    <input
                        type="text"
                        name="code"
                        id="code"
                        class="form-control @error('code') is-invalid @enderror"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        required
                    >

                    @error('code')
                        <div class="invalid-feedback">
                            {{ $message }}
                        </div>
                    @enderror
                </div>

                <button type="submit" class="btn btn-brand">
                    Bevestigen
                </button>
            </form>

            @else

                <span class="badge text-bg-secondary">Uitgeschakeld</span>

                <form method="POST" action="{{ route('account.security.enable') }}">
                    @csrf
                    <button type="submit" class="btn btn-brand mt-3">
                        Tweestapsverificatie inschakelen
                    </button>
                </form>

            @endif
        </main>

        <x-site-footer />
    </body>
</html>