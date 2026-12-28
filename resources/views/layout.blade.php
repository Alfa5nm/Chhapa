<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Catalogue') · Chhapa</title>
    <link rel="stylesheet" href="{{ asset('css/chhapa.css') }}">
    <script src="{{ asset('js/catalogue-form.js') }}" defer></script>
    <script src="{{ asset('js/whiteboard.js') }}" defer></script>
    <script src="{{ asset('js/palette-panel.js') }}" defer></script>
    <script src="{{ asset('js/review-proof.js') }}" defer></script>
    <script src="{{ asset('js/scheduling-board.js') }}" defer></script>
    <script src="{{ asset('js/purchasing.js') }}" defer></script>
</head>
<body>
<header class="masthead">
    <nav class="shell nav" aria-label="Main navigation">
        <a class="brand" href="{{ route('catalogue.index') }}">Chhapa<span>.</span></a>
        <div class="nav-links">
            <a href="{{ route('catalogue.index') }}">Browse catalogue</a>
            @auth
                <a href="{{ route('designs.index') }}">My designs</a>
                <a href="{{ route('artwork.index') }}">Artwork history</a>
                <a href="{{ route('palettes.index') }}">Color palettes</a>
                @if (auth()->user()->isBusinessAdmin())
                    <a href="{{ route('workspace.index') }}">Business workspace</a>
                @endif
                @can('viewAny', App\Models\Material::class)
                    <a href="{{ route('inventory.index') }}">Inventory</a>
                    <a href="{{ route('reservations.index') }}">Reservations</a>
                @endcan
                @can('viewAny', App\Models\ProductionJob::class)
                    <a href="{{ route('scheduling.index') }}">Scheduling</a>
                @can('viewAny', App\Models\PurchaseOrder::class)
                    <a href="{{ route('purchasing.index') }}">Purchasing</a>
                @endcan
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="text-button">Sign out</button>
                </form>
            @else
                <a href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
    </nav>
</header>
<main class="shell main">
    @if (session('success'))
        <p class="notice" role="status">{{ session('success') }}</p>
    @endif
    @yield('content')
</main>
</body>
</html>
