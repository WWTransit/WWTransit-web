<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>Haltekoppeling bevestigen — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link" href="{{ route('admin.stops.edit', ['stop' => $stop, 'nearby' => 1]) }}">← Terug naar de halte</a>
            <h1 class="section-heading mt-4 mb-3">Haltekoppeling bevestigen</h1>
            <p>Controleer de broncode en de gekozen WWTransit-halte voordat je opslaat.</p>

            <dl>
                <dt>Bronnaam</dt><dd>{{ $candidate['name'] }}</dd>
                <dt>Broncode</dt><dd>{{ $candidate['id'] }}</dd>
                <dt>Huidige registratie</dt>
                <dd>
                    @if ($current)
                        <a href="{{ route('admin.stops.edit', $current->stop) }}">{{ $current->stop->name }} — #{{ $current->stop->id }}</a>
                    @else
                        Nog niet geregistreerd
                    @endif
                </dd>
                <dt>Koppelen aan</dt><dd>{{ $stop->name }} — #{{ $stop->id }}</dd>
            </dl>

            @if ($alreadyLinked)
                <p class="alert alert-info" role="status">Deze broncode is al aan deze halte gekoppeld.</p>
            @elseif ($current)
                <p>Je verplaatst deze broncode van {{ $current->stop->name }} — #{{ $current->stop->id }} naar {{ $stop->name }} — #{{ $stop->id }}. Beide halterecords blijven bestaan.</p>
            @else
                <p>Je voegt deze broncode toe aan {{ $stop->name }} — #{{ $stop->id }}.</p>
            @endif

            @if (count($candidate['member_ids']) > 1 || $candidate['member_ids'][0] !== $candidate['id'])
                <p>Deze groep gebruikt de bovenstaande parentcode. We koppelen alleen die code. De onderliggende haltecodes worden niet afzonderlijk toegevoegd of verplaatst.</p>
            @endif

            @if ($registrations->isNotEmpty())
                <section aria-labelledby="member-registrations-title" class="my-4">
                    <h2 id="member-registrations-title" class="h4">Bestaande onderliggende registraties</h2>
                    <p>Deze registraties blijven behouden. Een registratie bij een andere halte blijft na deze actie apart bestaan.</p>
                    <div class="table-responsive">
                        <table class="table">
                            <caption>Afzonderlijk geregistreerde onderliggende haltecodes</caption>
                            <thead><tr><th scope="col">Broncode</th><th scope="col">Huidige WWTransit-halte</th></tr></thead>
                            <tbody>
                                @foreach ($registrations as $registration)
                                    <tr>
                                        <td>{{ $registration->external_id }}</td>
                                        <td><a href="{{ route('admin.stops.edit', $registration->stop) }}">{{ $registration->stop->name }} — #{{ $registration->stop->id }}</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @unless ($alreadyLinked)
                <form method="POST" action="{{ route('admin.stops.links.store', $stop) }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="selection" value="{{ $selection }}">
                    <div class="form-check mb-3">
                        <input id="confirm-link" name="confirmed" value="1" type="checkbox" class="form-check-input" required>
                        <label for="confirm-link" class="form-check-label">Ik wil deze broncode koppelen aan {{ $stop->name }} — #{{ $stop->id }}.</label>
                    </div>
                    <button class="btn btn-brand" type="submit">Koppeling bevestigen</button>
                    <a href="{{ route('admin.stops.edit', $stop) }}" class="btn btn-outline-brand">Annuleren</a>
                </form>
            @endunless
        </main>

        <x-site-footer />
    </body>
</html>
