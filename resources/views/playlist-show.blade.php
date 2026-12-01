
@extends('layouts.app')

@section('title', $playlist->name . ' - SongSpot')

@section('content')

    {{-- Playlist header --}}
    <div class="playlist-header">

        <a href="{{ route('playlists') }}" class="button-secondary">
            ← Back to playlists
        </a>

        <div>
            <h1>{{ $playlist->name }}</h1>
            <p>{{ $playlist->description ?? 'No description' }}</p>
            <p>{{ $playlist->songs->count() }} uploaded songs</p>
        </div>

    </div>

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
                Spotify’s player handles playback. To use randomized short clips in the guessing game, upload audio files you have rights to use below.
            </p>
        </section>
    @endif

    {{-- Success message --}}
    @if (session('success'))
        <p class="success-message">
            {{ session('success') }}
        </p>
    @endif

    @if (session('metadata_warnings'))
        <div class="error-message">
            <p>Online metadata could not confidently match these songs. Their MP3 tags were kept; please check their titles and artists:</p>
            <ul>
                @foreach (session('metadata_warnings') as $title)
                    <li>{{ $title }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    {{-- Validation errors --}}
    @if ($errors->any())
        <div class="error-message">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if (session('bulk_upload_errors'))
        <div class="error-message">
            <p>Some files could not be imported:</p>
            <ul>
                @foreach (session('bulk_upload_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    {{-- Add song form --}}

    <div class="card">
        <h2>Add a song</h2>

        <form action="{{ route('playlists.songs.store', $playlist) }}"
            method="POST"
            enctype="multipart/form-data">
            @csrf

            <input
                type="text"
                name="title"
                placeholder="Song title"
                value="{{ old('title') }}"
                required
            >

            <label for="artist">Artists (one per line, up to 8)</label>
            <textarea
                id="artist"
                name="artist"
                rows="3"
                maxlength="2048"
                placeholder="Enter one artist per line"
            >{{ old('artist') }}</textarea>

            <label for="cover_image">Cover art (optional)</label>
            <input
                type="file"
                name="cover_image"
                id="cover_image"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            >
            <p class="form-help">JPG, PNG, or WebP; up to 5 MB.</p>

            <label for="audio">Audio file</label>
            <input
                type="file"
                name="audio"
                id="audio"
                accept=".mp3,audio/mpeg"
                required
            >

            <button type="submit">+ Upload song</button>
        </form>
    </div>

    <div class="card">
        <h2>Bulk upload MP3s</h2>
        <p class="form-help">
            Select up to 20 MP3 files. Song titles and artists are read from each file’s tags; the filename is used when a title is missing. Embedded cover art is imported when available. Songs without cover art remain editable.
        </p>

        <form
            action="{{ route('playlists.songs.bulk-store', $playlist) }}"
            method="POST"
            enctype="multipart/form-data"
        >
            @csrf

            <label for="audio_files">MP3 files</label>
            <input
                type="file"
                name="audio_files[]"
                id="audio_files"
                accept=".mp3,audio/mpeg"
                data-bulk-song-files
                data-max-files="20"
                multiple
                required
            >
            <p class="form-help">Each file must be at least 15 seconds and no larger than 50 MB. Large selections may need to be uploaded in smaller batches.</p>

            <button type="submit">Upload songs</button>
        </form>
    </div>


    <div class="card">
        <h2>Songs ({{ $playlist->songs->count() }})</h2>

        <div class="song-grid">
            @forelse ($playlist->songs as $song)
                <article class="song-item">
                    <div class="song-card-header">
                        <div class="song-cover" aria-hidden="true">
                            @if ($song->cover_image)
                                <img src="{{ asset('storage/' . $song->cover_image) }}" alt="">
                            @else
                                <span>♫</span>
                            @endif
                        </div>

                        <div class="song-info">
                            <strong>{{ $song->title }}</strong>
                            <p>
                                {{ $song->artist
                                    ? str_replace(["\r\n", "\r", "\n"], ' & ', $song->artist)
                                    : 'Unknown artist' }}
                            </p>
                        </div>

                        <div class="song-actions">
                            <details class="song-edit">
                                <summary>Edit</summary>
                                <form
                                    action="{{ route('playlists.songs.update', [$playlist, $song]) }}"
                                    method="POST"
                                    enctype="multipart/form-data"
                                >
                                    @csrf
                                    @method('PATCH')

                                    <label for="song-title-{{ $song->id }}">Song title</label>
                                    <input
                                        type="text"
                                        id="song-title-{{ $song->id }}"
                                        name="title"
                                        value="{{ $song->title }}"
                                        maxlength="255"
                                        required
                                    >

                                    <label for="song-artist-{{ $song->id }}">Artists (one per line, up to 8)</label>
                                    <textarea
                                        id="song-artist-{{ $song->id }}"
                                        name="artist"
                                        rows="3"
                                        maxlength="2048"
                                    >{{ $song->artist }}</textarea>

                                    <label for="song-cover-{{ $song->id }}">Replace cover art (optional)</label>
                                    <input
                                        type="file"
                                        id="song-cover-{{ $song->id }}"
                                        name="cover_image"
                                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    >
                                    <p class="form-help">JPG, PNG, or WebP; up to 5 MB.</p>

                                    <label for="song-audio-{{ $song->id }}">Replace audio file (optional)</label>
                                    <input
                                        type="file"
                                        id="song-audio-{{ $song->id }}"
                                        name="audio"
                                        accept=".mp3,audio/mpeg"
                                    >
                                    <p class="form-help">Leave empty to keep the current audio.</p>

                                    <button type="submit">Save changes</button>
                                </form>
                            </details>

                            <form
                                action="{{ route('playlists.songs.destroy', [$playlist, $song]) }}"
                                method="POST"
                                onsubmit="return confirm('Delete this song from the playlist?')"
                            >
                                @csrf
                                @method('DELETE')

                                <button type="submit" class="button-danger">
                                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none">
                                        <path d="M4 6h12m-10 0 .7 10h6.6L14 6M8 6V4h4v2m-3 3v4m2-4v4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span>Delete</span>
                                </button>
                            </form>
                        </div>
                    </div>

                    @if ($song->audio_path)
                        <div class="audio-preview" data-audio-preview>
                            <audio preload="metadata">
                                <source
                                    src="{{ asset('storage/' . $song->audio_path) }}"
                                    type="audio/mpeg"
                                >
                                Your browser does not support audio playback.
                            </audio>
                            <div class="audio-player-controls">
                                <button
                                    type="button"
                                    class="audio-toggle"
                                    data-audio-toggle
                                    aria-label="Play {{ $song->title }}"
                                    title="Play song"
                                >
                                    <span aria-hidden="true">▶</span>
                                </button>
                                <div class="audio-track-controls">
                                    <div class="audio-seek">
                                        <input
                                            type="range"
                                            min="0"
                                            max="1000"
                                            step="1"
                                            value="0"
                                            aria-label="Song position for {{ $song->title }}"
                                            data-audio-seek
                                            disabled
                                        >
                                        <output data-audio-time>0:00 / 0:00</output>
                                    </div>
                                    <div class="audio-volume">
                                        <label for="song-volume-{{ $song->id }}">Volume</label>
                                        <div class="clip-length-control">
                                            <input
                                                type="range"
                                                id="song-volume-{{ $song->id }}"
                                                min="0"
                                                max="100"
                                                step="1"
                                                value="10"
                                                data-audio-volume
                                            >
                                            <output data-volume-label>10%</output>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p class="form-help" data-volume-status aria-live="polite"></p>
                        </div>
                    @endif
                </article>
            @empty
                <p class="song-grid-empty">This playlist doesn't have any songs yet.</p>
            @endforelse
        </div>
    </div>




@endsection
