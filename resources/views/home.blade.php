
@extends('layouts.app')

@section('title', 'Home | SongSpot')

@section('content')

    <section class="hero">
        <p style="color: var(--primary); font-weight: bold;">
            YOUR MUSIC. YOUR GAME.
        </p>

        <h1>
            How well do you<br>
            know your music?
        </h1>

        <p>
            Listen to a short preview, recognize the song
            and prove how well you know your playlist.
        </p>

        <div style="display: flex; gap: 12px; margin-top: 30px;">
            <a href="{{ route('play') }}" class="button">
                Start playing
            </a>

            <a href="{{ route('playlists') }}" class="button button-secondary">
                My playlists
            </a>
        </div>
    </section>

    <section style="margin-top: 80px;">
        <h2>Get started</h2>

        <div style="
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        ">
            <div class="card">
                <h2>Play a game</h2>
                <p>Test your music knowledge and guess the songs.</p>
            </div>

            <div class="card">
                <h2>Your playlists</h2>
                <p>Choose your music and create your own games.</p>
            </div>

            <div class="card">
                <h2>Leaderboard</h2>
                <p>Keep track of your scores and achievements.</p>
            </div>
        </div>
    </section>

@endsection
