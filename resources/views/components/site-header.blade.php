<header class="site-header sticky-top">
    <nav class="navbar navbar-expand-lg" aria-label="Hoofdnavigatie">
        <div class="container">
            <a class="navbar-brand" href="{{ route('home') }}" aria-label="WWTransit, naar de homepage">
                <img class="brand-logo" src="{{ asset('wwtransit-logo.png') }}" alt="" width="47" height="39">
                <span class="brand-name">WW<span>Transit</span></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-navigation" aria-controls="main-navigation" aria-expanded="false" aria-label="Menu openen of sluiten">
                <x-icon name="menu" />
            </button>
            <div class="collapse navbar-collapse" id="main-navigation">
                <ul class="navbar-nav mx-auto">
                    <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#ontdek">Ontdek WWTransit</a></li>
                    <li class="nav-item"><a @class(['nav-link', 'active' => request()->routeIs('departures.index')]) href="{{ route('departures.index') }}" @if(request()->routeIs('departures.index')) aria-current="page" @endif>Vertrektijden</a></li>
                    <li class="nav-item"><a @class(['nav-link', 'active' => request()->routeIs('oebb-trains.index')]) href="{{ route('oebb-trains.index') }}" @if(request()->routeIs('oebb-trains.index')) aria-current="page" @endif>Treinen zoeken</a></li>
                    <li class="nav-item dropdown">
                        <button @class(['nav-link dropdown-toggle', 'active' => request()->routeIs('oebb-planner.*', 'transitous-planner.*', 'motis-planner.*', 'planner.results')]) id="planner-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false">Reisplanner</button>
                        <ul class="dropdown-menu" aria-labelledby="planner-menu">
                            <li><a @class(['dropdown-item', 'active' => request()->routeIs('transitous-planner.*', 'planner.results')]) href="{{ route('transitous-planner.index') }}" @if(request()->routeIs('transitous-planner.*', 'planner.results')) aria-current="page" @endif>Transitous</a></li>
                            <li><a @class(['dropdown-item', 'active' => request()->routeIs('oebb-planner.*')]) href="{{ route('oebb-planner.index') }}" @if(request()->routeIs('oebb-planner.*')) aria-current="page" @endif>ÖBB</a></li>
                            <li><a @class(['dropdown-item', 'active' => request()->routeIs('motis-planner.*')]) href="{{ route('motis-planner.index') }}" @if(request()->routeIs('motis-planner.*')) aria-current="page" @endif>MOTIS</a></li>
                        </ul>
                    </li>
                    <li class="nav-item"><span class="nav-link">Materieel</span></li>
                    <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#over">Over het project</a></li>
                </ul>
                @auth
                    <div class="dropdown">
                        <button class="btn btn-discord dropdown-toggle" id="user-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false">{{ auth()->user()->name }}</button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="user-menu">
                            @can('access-admin')
                                <li><a @class(['dropdown-item', 'active' => request()->routeIs('admin.*')]) href="{{ route('admin.index') }}" @if(request()->routeIs('admin.*')) aria-current="page" @endif>Beheer</a></li>
                                <li><hr class="dropdown-divider"></li>
                            @endcan
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button class="dropdown-item" type="submit">Uitloggen</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                @else
                    <a class="btn btn-discord" href="{{ route('auth.discord.redirect') }}"><x-icon name="user" /> Verbinden met Discord</a>
                @endauth
            </div>
        </div>
    </nav>
</header>
