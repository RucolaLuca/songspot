<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'SongSpot')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>

    <nav>
        <a href="{{ route('home') }}">SongSpot</a>

        <div>
            <a href="{{ route('home') }}">Home</a>
            <a href="{{ route('play') }}">Play</a>
            <a href="{{ route('playlists') }}">Playlists</a>
            <a href="{{ route('leaderboard') }}">Leaderboard</a>
        </div>
    </nav>

    <main>
        @yield('content')
    </main>

</body>
</html>
