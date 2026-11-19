<!DOCTYPE html>
<html lang="nl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#1c6266">
        <title>{{ $stop->name }} beheren — WWTransit</title>
        <link rel="icon" type="image/png" href="{{ asset('wwtransit-logo.png') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <a class="skip-link" href="#inhoud">Naar de inhoud</a>
        <x-site-header />

        <main id="inhoud" class="container py-5">
            <a class="text-link" href="{{ route('admin.stops.index') }}">← Terug naar haltes</a>
            <h1 class="section-heading mt-4 mb-3">{{ $stop->name }}</h1>

            @if (session('status'))
                <p class="alert alert-success" role="status">{{ session('status') }}</p>
            @endif
            @error('selection')<p class="alert alert-warning" role="alert">{{ $message }}</p>@enderror
            @error('confirmed')<p class="alert alert-warning" role="alert">{{ $message }}</p>@enderror

            <section aria-labelledby="stop-name-title" class="mb-5">
                <h2 id="stop-name-title" class="h4">Eigen haltenaam</h2>
                <form method="POST" action="{{ route('admin.stops.update', $stop) }}">
                    @csrf
                    @method('PATCH')
                    <label for="stop-name" class="form-label">Naam binnen WWTransit</label>
                    <input id="stop-name" name="name" type="text" value="{{ old('name', $stop->name) }}" required maxlength="255" @class(['form-control', 'is-invalid' => $errors->has('name')]) aria-describedby="stop-name-help @error('name') stop-name-error @enderror" @error('name') aria-invalid="true" @enderror>
                    <p id="stop-name-help" class="form-text">De oorspronkelijke namen bij de bronverwijzingen blijven behouden.</p>
                    @error('name')<p id="stop-name-error" class="text-danger" role="alert">{{ $message }}</p>@enderror
                    <button class="btn btn-brand" type="submit">Naam opslaan</button>
                </form>
            </section>

            <section aria-labelledby="identifiers-title" class="mb-5">
                <h2 id="identifiers-title" class="h4">Huidige bronverwijzingen</h2>
                <div class="table-responsive">
                    <table class="table">
                        <caption>Bronvermeldingen die bij deze WWTransit-halte horen</caption>
                        <thead><tr><th scope="col">Bron</th><th scope="col">Oorspronkelijke naam</th><th scope="col">Externe code</th></tr></thead>
                        <tbody>
                            @forelse ($stop->identifiers as $identifier)
                                <tr><td>{{ $identifier->source }}</td><td>{{ $identifier->name ?? 'Onbekend' }}</td><td>{{ $identifier->external_id }}</td></tr>
                            @empty
                                <tr><td colspan="3">Deze halte heeft nog geen bronverwijzingen.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="nearby-title">
                <h2 id="nearby-title" class="h4">Haltes binnen 1 km</h2>
                <p>Zoek hemelsbreed rond de locatie van deze halte. Bekijk namen en vervoermiddelen om mogelijke koppelingen te beoordelen.</p>
                <form method="GET" action="{{ route('admin.stops.edit', $stop) }}" class="mb-4">
                    <input type="hidden" name="nearby" value="1">
                    <div class="mb-3">
                        <label for="nearby-name" class="form-label">Naam bevat (optioneel)</label>
                        <input id="nearby-name" name="nearby_name" type="search" maxlength="100" value="{{ $nameFilter }}" class="form-control">
                        @error('nearby_name')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="nearby-mode" class="form-label">Vervoermiddel</label>
                        <select id="nearby-mode" name="mode" class="form-select">
                            <option value="">Alle vervoermiddelen</option>
                            @foreach ($modeLabels as $value => $label)
                                <option value="{{ $value }}" @selected($mode === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('mode')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-outline-brand" type="submit">Zoek haltes binnen 1 km</button>
                </form>

                @if ($error)
                    <p class="alert alert-warning" role="alert">{{ $error }}</p>
                @elseif ($searched)
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <caption>{{ $candidates->count() }} {{ $candidates->count() === 1 ? 'halte' : 'haltes' }} binnen 1 km, gegroepeerd op parent-ID of haltecode, passend bij de filters</caption>
                            <thead><tr><th scope="col">Bronnaam</th><th scope="col">Afstand</th><th scope="col">Vervoer</th><th scope="col">Externe code</th><th scope="col">Koppeling</th></tr></thead>
                            <tbody>
                                @forelse ($candidates as $candidate)
                                    <tr>
                                        <td>{{ $candidate['name'] }}</td>
                                        <td>{{ number_format($candidate['distance_meters'], 0, ',', '.') }} m</td>
                                        <td>
                                            @forelse ($candidate['modes'] as $candidateMode)
                                                <span class="badge text-bg-light">{{ $modeLabels[$candidateMode] }}</span>
                                            @empty
                                                Onbekend
                                            @endforelse
                                        </td>
                                        <td>
                                            {{ $candidate['id'] }}
                                            @if (count($candidate['member_ids']) > 1 || $candidate['member_ids'][0] !== $candidate['id'])
                                                <details class="mt-2">
                                                    <summary>{{ count($candidate['member_ids']) }} {{ count($candidate['member_ids']) === 1 ? 'onderliggende haltecode' : 'onderliggende haltecodes' }}</summary>
                                                    <ul>
                                                        @foreach ($candidate['member_ids'] as $memberId)
                                                            @php($memberLink = $existingLinks->get($memberId))
                                                            <li>
                                                                {{ $memberId }} —
                                                                @if ($memberLink)
                                                                    geregistreerd bij <a href="{{ route('admin.stops.edit', $memberLink->stop) }}">{{ $memberLink->stop->name }} — #{{ $memberLink->stop->id }}</a>
                                                                @else
                                                                    Niet afzonderlijk geregistreerd
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($candidate['linked_stops']->count() > 1)
                                                <div>Deze groep verwijst naar meerdere WWTransit-haltes:</div>
                                            @elseif ($candidate['linked_stops']->isNotEmpty())
                                                <div>Hoort bij bestaande halte:</div>
                                            @endif
                                            @forelse ($candidate['linked_stops'] as $linkedStop)
                                                <div>
                                                    {{ $linkedStop->name }} — #{{ $linkedStop->id }}
                                                    @if ($linkedStop->id === $stop->id)
                                                        <small>(deze halte)</small>
                                                    @endif
                                                    <a href="{{ route('admin.stops.edit', $linkedStop) }}">Bekijk halte<span class="visually-hidden"> {{ $linkedStop->name }} — #{{ $linkedStop->id }}</span></a>
                                                </div>
                                            @empty
                                                Nog niet gekoppeld
                                            @endforelse
                                            @if ($existingLinks->get($candidate['id'])?->stop_id === $stop->id)
                                                <p class="form-text mb-0">Deze broncode is al bij deze halte geregistreerd.</p>
                                            @elseif ($candidate['selection'] !== null)
                                                <form method="POST" action="{{ route('admin.stops.links.create', $stop) }}" class="mt-2">
                                                    @csrf
                                                    <input type="hidden" name="selection" value="{{ $candidate['selection'] }}">
                                                    <button class="btn btn-outline-brand" type="submit">Koppelen aan deze halte<span class="visually-hidden">: {{ $candidate['name'] }}</span></button>
                                                </form>
                                            @else
                                                <p class="form-text mb-0">Deze brongegevens zijn niet geschikt om een koppeling op te slaan.</p>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5">Geen haltes binnen 1 km gevonden die aan de filters voldoen.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Start de zoekactie om haltevermeldingen uit Transitous te bekijken.</p>
                @endif
            </section>
        </main>

        <x-site-footer />
    </body>
</html>
