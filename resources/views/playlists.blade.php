@extends('layouts.app')

@section('title', 'My Playlists | SongSpot')

@section('content')

    <div class="playlist-header">
        <div>
            <p class="eyebrow">YOUR MUSIC COLLECTION</p>
            <h1>My Playlists</h1>
            <p>Manage your playlists and choose what you want to play.</p>
        </div>

        <button onclick="openImportModal()">
            + Create playlist
        </button>
    </div>

    @if(session('success'))
        <div class="success-message">
            {{ session('success') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="error-message" role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <div class="playlist-toolbar">
        <input
            type="text"
            id="playlistSearch"
            placeholder="Search playlists..."
            oninput="searchPlaylists()"
        >
    </div>

    <div class="playlist-grid" id="playlistGrid">

        @forelse($playlists as $playlist)

            <div class="playlist-card">

                <div class="playlist-cover cover-purple">
                    <span>♫</span>
                </div>

                <div class="playlist-info">
                    <a href="{{ route('playlists.show', $playlist) }}">
                        {{ $playlist->name }}
                    </a>

                    <p>
                        {{ $playlist->songs_count }}
                        songs
                    </p>
                    @if ($playlist->provider === 'spotify')
                        <p>Spotify playlist</p>
                    @endif
                </div>

                <a href="{{ route('play', ['playlist' => $playlist->id]) }}" class="button">
                    Play playlist
                </a>

                <form
                    action="{{ route('playlists.destroy', $playlist) }}"
                    method="POST"
                    onsubmit="return confirm('Are you sure you want to delete this playlist?')"
                    style="margin-top: 10px;"
                >
                    @csrf
                    @method('DELETE')

                    <button type="submit" class="button-secondary" style="width: 100%;">
                        Delete playlist
                    </button>
                </form>

            </div>

        @empty

            <div class="empty-playlists">
                <h2>No playlists yet</h2>
                <p>Create your first playlist to get started!</p>
            </div>

        @endforelse

    </div>

    <!-- CREATE PLAYLIST MODAL -->

    <div id="importModal" class="modal {{ $errors->any() ? 'active' : '' }}">

        <div class="modal-content">

            <button class="modal-close" onclick="closeImportModal()">×</button>

            <p class="eyebrow">YOUR MUSIC COLLECTION</p>

            <h2>Create playlist</h2>

            <p>Give your new playlist a name.</p>

            <form action="{{ route('playlists.store') }}" method="POST">

                @csrf

                <input
                    type="text"
                    name="name"
                    placeholder="Playlist name..."
                    maxlength="255"
                    required
                >

                <input
                    type="text"
                    name="description"
                    placeholder="Description (optional)..."
                >

                <label for="playlist_url">Spotify playlist link (optional)</label>
                <input
                    type="url"
                    id="playlist_url"
                    name="playlist_url"
                    placeholder="https://open.spotify.com/playlist/..."
                    value="{{ old('playlist_url') }}"
                >
                <p class="form-help">
                    This adds Spotify’s player to your playlist page. Spotify tracks can’t be cut into game clips; upload audio files you have rights to use to play the guessing game.
                </p>

                <button type="submit" class="import-submit">
                    Create playlist
                </button>

            </form>

        </div>

    </div>

@endsection
