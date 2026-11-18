@props(['preview' => false])

<footer class="site-footer">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-5">
                <a class="navbar-brand footer-brand m-0" href="{{ route('home') }}"><img class="brand-logo" src="{{ asset('wwtransit-logo.png') }}" alt="" width="33" height="28"><span class="brand-name">WW<span>Transit</span></span></a>
                <p class="footer-description">Jouw openbaar vervoer. Samen in beweging.</p>
            </div>
            <div class="col-md-7">
                <nav class="footer-links" aria-label="Footernavigatie">
                    <a href="{{ route('departures.index') }}">Vertrektijden</a>
                    <a href="https://transitous.org/sources/" target="_blank" rel="noopener noreferrer">Transitous-bronnen ↗</a>
                    <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap-bijdragers · ODbL ↗</a>
                </nav>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; {{ date('Y') }} WWTransit</span>
            <span>{{ $preview ? 'In ontwikkeling · Voorbeelden bevatten geen actuele OV-data' : 'Reisinformatie via Transitous · Beschikbaarheid verschilt per rit' }}</span>
        </div>
    </div>
</footer>
