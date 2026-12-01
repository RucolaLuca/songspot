@extends('layouts.app')

@section('title', 'Play | SongSpot')

@section('content')
    <div class="game-header">
        <p class="eyebrow">THE SONG GUESSING GAME</p>
        <h1>Can you name that song?</h1>
        <p>Choose a playlist, listen to as little as 0.1 seconds, and guess the track.</p>
    </div>

    @if ($playlists->isEmpty())
        <section class="card">
            <h2>Start by creating a playlist</h2>
            <p>Create a playlist and upload audio files you have rights to use. Spotify playlists can be embedded for listening, but Spotify doesn’t let this game extract short clips from them.</p>
            <a href="{{ route('playlists') }}" class="button">Go to playlists</a>
        </section>
    @else
        <form action="{{ route('play') }}" method="GET" class="playlist-picker">
            <label for="playlist">Choose a playlist</label>
            <select id="playlist" name="playlist" onchange="this.form.submit()">
                <option value="">Select a playlist...</option>
                @foreach ($playlists as $option)
                    <option value="{{ $option->id }}" @selected($playlist?->id === $option->id)>
                        {{ $option->name }} ({{ $option->songs_count }} uploaded)
                    </option>
                @endforeach
            </select>
        </form>

        @if ($playlist)
            @if ($playlist->provider === 'spotify')
                @php
                    preg_match(
                        '#^https://open\.spotify\.com/playlist/([A-Za-z0-9]+)(?:\?.*)?$#',
                        $playlist->playlist_url ?? '',
                        $spotifyMatches
                    );
                    $spotifyPlaylistId = $spotifyMatches[1] ?? null;
                @endphp

                @if ($spotifyPlaylistId)
                    <section class="card spotify-player">
                        <h2>Listen on Spotify</h2>
                        <iframe
                            title="Spotify playlist: {{ $playlist->name }}"
                            src="https://open.spotify.com/embed/playlist/{{ $spotifyPlaylistId }}?utm_source=generator"
                            width="100%"
                            height="352"
                            frameborder="0"
                            allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture"
                            loading="lazy"
                        ></iframe>
                        <p class="form-help">
                            Spotify controls playback, so the game can’t select a random track or clip from this embed. Upload your own audio files below to play guessing rounds.
                        </p>
                    </section>
                @endif
            @endif

            @if ($playlist->songs_count > 1)
                <section
                    class="card song-game"
                    data-song-game
                    data-playlist-id="{{ $playlist->id }}"
                    data-round-url="{{ route('play.round') }}"
                    data-guess-url="{{ route('play.guess') }}"
                >
                    <div class="game-score">
                        <span>Score</span>
                        <strong data-score>0 / 0</strong>
                    </div>

                    <h2>Guess the song</h2>
                    <p data-game-message>Start a round when you’re ready.</p>

                    <audio preload="none"></audio>

                    <div data-game-controls hidden>
                        <label for="clip-duration">Clip length</label>
                        <div class="clip-length-control">
                            <input
                                type="range"
                                id="clip-duration"
                                min="0.1"
                                max="15"
                                step="0.1"
                                value="0.1"
                                data-clip-duration
                            >
                            <output data-duration-label>0.1 seconds</output>
                        </div>
                        <label for="game-volume">Volume</label>
                        <div class="clip-length-control">
                            <input
                                type="range"
                                id="game-volume"
                                min="0"
                                max="100"
                                step="1"
                                value="100"
                                data-game-volume
                            >
                            <output data-volume-label>100%</output>
                        </div>
                        <button type="button" data-play-clip disabled>Play clip</button>
                        <div class="game-options" data-game-options></div>
                        <button type="button" data-submit-guess disabled>Submit guess</button>
                    </div>

                    <button type="button" data-start-round>Start round</button>
                </section>
            @else
                <section class="card">
                    <h2>{{ $playlist->songs_count === 0 ? 'No uploaded audio yet' : 'Add one more audio file' }}</h2>
                    <p>The guessing game needs at least two uploaded tracks. Spotify playlists can be listened to in the embed above, but can’t be used as clip audio.</p>
                    <a href="{{ route('playlists.show', $playlist) }}" class="button">Open playlist</a>
                </section>
            @endif
        @endif
    @endif
@endsection