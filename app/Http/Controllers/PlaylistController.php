<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use App\Models\Song;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class PlaylistController extends Controller
{
    public function index()
    {
        $playlists = Playlist::withCount('songs')
            ->latest()
            ->get();

        return view('playlists', compact('playlists'));
    }

    public function play(Request $request)
    {
        $playlists = Playlist::withCount('songs')->latest()->get();
        $playlist = $request->integer('playlist')
            ? $playlists->firstWhere('id', $request->integer('playlist'))
            : null;

        return view('play', compact('playlists', 'playlist'));
    }

    public function show(Playlist $playlist)
    {
        $playlist->load('songs');
        $spotifyPlaylistId = null;

        if ($playlist->provider === 'spotify' && $playlist->playlist_url) {
            preg_match(
                '#^https://open\.spotify\.com/playlist/([A-Za-z0-9]+)(?:\?.*)?$#',
                $playlist->playlist_url,
                $matches
            );
            $spotifyPlaylistId = $matches[1] ?? null;
        }

        return view('playlist-show', compact('playlist', 'spotifyPlaylistId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'playlist_url' => 'nullable|url|max:2048',
        ]);

        $playlistUrl = $validated['playlist_url'] ?? null;

        if ($playlistUrl !== null) {
            preg_match(
                '#^https://open\.spotify\.com/playlist/([A-Za-z0-9]+)/?(?:\?.*)?$#i',
                $playlistUrl,
                $matches
            );

            if (! isset($matches[1])) {
                return back()
                    ->withErrors(['playlist_url' => 'Enter a Spotify playlist link from open.spotify.com.'])
                    ->withInput();
            }

            $playlistUrl = 'https://open.spotify.com/playlist/'.$matches[1];
        }

        Playlist::create([
            ...$validated,
            'playlist_url' => $playlistUrl,
            'provider' => $playlistUrl === null ? null : 'spotify',
        ]);

        return redirect()
            ->route('playlists')
            ->with('success', 'Playlist created successfully!');
    }

    public function destroy(Playlist $playlist)
    {
        foreach ($playlist->songs as $song) {
            Storage::disk('public')->delete(array_filter([
                $song->audio_path,
                $song->clip_path,
                $song->cover_image,
            ]));
        }

        $playlist->delete();

        return redirect()
            ->route('playlists')
            ->with('success', 'Playlist deleted successfully!');
    }

    public function storeSong(Request $request, Playlist $playlist)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'artist' => 'nullable|string|max:2048',
            'audio' => ['required', 'file', 'mimes:mp3', 'extensions:mp3', 'max:51200'],
        ]);
        $artist = $this->normalizeArtistNames($validated['artist'] ?? null);
        $audioData = $this->processAudioFile($request->file('audio'));
        $coverPath = null;

        if ($request->hasFile('cover_image')) {
            try {
                $coverPath = $this->storeCoverImage($request->file('cover_image'));
            } catch (ValidationException $exception) {
                Storage::disk('public')->delete([
                    $audioData['audio_path'],
                    $audioData['clip_path'],
                ]);

                throw $exception;
            }
        }

        $playlist->songs()->create([
            'title' => $validated['title'],
            'artist' => $artist,
            'cover_image' => $coverPath,
            ...$audioData,
        ]);

        return redirect()
            ->route('playlists.show', $playlist)
            ->with('success', 'Song uploaded successfully!');
    }

    public function updateSong(Request $request, Playlist $playlist, Song $song): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'artist' => 'nullable|string|max:2048',
            'audio' => ['nullable', 'file', 'mimes:mp3', 'extensions:mp3', 'max:51200'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $artist = $this->normalizeArtistNames($validated['artist'] ?? null);

        $newAudio = isset($validated['audio'])
            ? $this->processAudioFile($validated['audio'])
            : [];
        $newCoverPath = null;

        if (isset($validated['cover_image'])) {
            try {
                $newCoverPath = $this->storeCoverImage($validated['cover_image']);
            } catch (ValidationException $exception) {
                if ($newAudio !== []) {
                    Storage::disk('public')->delete([
                        $newAudio['audio_path'],
                        $newAudio['clip_path'],
                    ]);
                }

                throw $exception;
            }
        }

        $oldAudioPaths = array_filter([
            $song->audio_path,
            $song->clip_path,
        ]);
        $oldCoverPath = $song->cover_image;

        $song->update([
            'title' => $validated['title'],
            'artist' => $artist,
            ...$newAudio,
            ...($newCoverPath === null ? [] : ['cover_image' => $newCoverPath]),
        ]);

        if ($newAudio !== []) {
            Storage::disk('public')->delete($oldAudioPaths);
        }

        if ($newCoverPath !== null && $oldCoverPath) {
            Storage::disk('public')->delete($oldCoverPath);
        }

        return redirect()
            ->route('playlists.show', $playlist)
            ->with(
                'success',
                match ([$newAudio !== [], $newCoverPath !== null]) {
                    [true, true] => 'Song details, audio, and cover art updated successfully!',
                    [true, false] => 'Song details and audio updated successfully!',
                    [false, true] => 'Song details and cover art updated successfully!',
                    default => 'Song details updated successfully!',
                }
            );
    }

    public function destroySong(Playlist $playlist, Song $song): RedirectResponse
    {
        Storage::disk('public')->delete(array_filter([
            $song->audio_path,
            $song->clip_path,
            $song->cover_image,
        ]));

        $song->delete();

        return redirect()
            ->route('playlists.show', $playlist)
            ->with('success', 'Song deleted successfully!');
    }

    private function normalizeArtistNames(?string $artists): ?string
    {
        if ($artists === null) {
            return null;
        }

        $names = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $artists) ?: []),
            fn (string $name): bool => $name !== ''
        ));

        if (count($names) > 8) {
            throw ValidationException::withMessages([
                'artist' => 'Enter no more than 8 artists, one per line.',
            ]);
        }

        return $names === [] ? null : implode("\n", $names);
    }

    private function storeCoverImage(UploadedFile $coverImage): string
    {
        $coverPath = $coverImage->store('songs/covers', 'public');

        if (! is_string($coverPath)) {
            throw ValidationException::withMessages([
                'cover_image' => 'Could not save this cover image. Please try again.',
            ]);
        }

        return $coverPath;
    }

    /**
     * @return array{audio_path: string, clip_path: string, clip_start: float, duration_seconds: float}
     */
    private function processAudioFile(UploadedFile $audio): array
    {
        $originalPath = $audio->store('songs/originals', 'public');

        if (! is_string($originalPath)) {
            throw ValidationException::withMessages([
                'audio' => 'Could not save this audio file. Please try again.',
            ]);
        }

        $fullPath = Storage::disk('public')->path($originalPath);
        $probe = new Process([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $fullPath,
        ]);
        $probe->run();

        if (! $probe->isSuccessful()) {
            Storage::disk('public')->delete($originalPath);

            throw ValidationException::withMessages([
                'audio' => 'Could not read this audio file. Make sure FFmpeg is installed and try another file.',
            ]);
        }

        $duration = (float) trim($probe->getOutput());

        if ($duration < 15) {
            Storage::disk('public')->delete($originalPath);

            throw ValidationException::withMessages([
                'audio' => 'The audio file must be at least 15 seconds long.',
            ]);
        }

        $maxStart = (int) floor(($duration - 15) * 1000);
        $start = random_int(0, $maxStart) / 1000;
        $clipPath = 'songs/clips/'.Str::uuid().'.mp3';
        $fullClipPath = Storage::disk('public')->path($clipPath);
        Storage::disk('public')->makeDirectory('songs/clips');

        $ffmpeg = new Process([
            'ffmpeg',
            '-y',
            '-ss', (string) $start,
            '-i', $fullPath,
            '-t', '15',
            '-vn',
            '-c:a', 'libmp3lame',
            '-b:a', '192k',
            $fullClipPath,
        ]);
        $ffmpeg->run();

        if (! $ffmpeg->isSuccessful()) {
            Storage::disk('public')->delete([$originalPath, $clipPath]);

            report(new \RuntimeException('FFmpeg failed to create a SongSpot clip: '.$ffmpeg->getErrorOutput()));

            throw ValidationException::withMessages([
                'audio' => 'Could not create a preview from this file. Check that FFmpeg is installed and try again.',
            ]);
        }

        return [
            'audio_path' => $originalPath,
            'clip_path' => $clipPath,
            'clip_start' => $start,
            'duration_seconds' => $duration,
        ];
    }

    public function startRound(Request $request)
    {
        $validated = $request->validate([
            'playlist_id' => 'required|integer|exists:playlists,id',
        ]);

        $playlist = Playlist::findOrFail($validated['playlist_id']);
        $songs = $playlist->songs()
            ->whereNotNull('audio_path')
            ->whereNotNull('duration_seconds')
            ->where('duration_seconds', '>=', 15)
            ->get();

        if ($songs->count() < 2) {
            return response()->json([
                'message' => 'Upload at least two audio files to play a guessing round. Spotify embeds cannot be used as game clips.',
            ], 422);
        }

        $answer = $songs->random();
        $maxStartMilliseconds = (int) floor(($answer->duration_seconds - 15) * 1000);
        $startSeconds = random_int(0, $maxStartMilliseconds) / 1000;
        $choices = $songs
            ->where('id', '!=', $answer->id)
            ->shuffle()
            ->take(3)
            ->prepend($answer)
            ->shuffle();
        $options = [];
        $publicOptions = [];

        foreach ($choices as $song) {
            $optionId = (string) Str::uuid();
            $options[$optionId] = $song->id;
            $publicOptions[] = [
                'id' => $optionId,
                'title' => $song->title,
                'artist' => $song->artist,
            ];
        }

        $correctOption = array_search($answer->id, $options, true);

        $request->session()->put('songspot_round', [
            'playlist_id' => $playlist->id,
            'correct_option' => $correctOption,
            'options' => $options,
        ]);

        return response()->json([
            'audio_url' => Storage::disk('public')->url($answer->audio_path),
            'start_seconds' => $startSeconds,
            'options' => $publicOptions,
        ]);
    }

    public function submitGuess(Request $request)
    {
        $validated = $request->validate([
            'choice' => 'required|uuid',
            'duration' => 'required|numeric|between:0.1,15',
        ]);
        $round = $request->session()->get('songspot_round');

        if (! is_array($round) || ! array_key_exists($validated['choice'], $round['options'] ?? [])) {
            return response()->json([
                'message' => 'Start a new round before submitting a guess.',
            ], 409);
        }

        $answer = Song::findOrFail($round['options'][$round['correct_option']]);
        $correct = $validated['choice'] === $round['correct_option'];
        $request->session()->forget('songspot_round');

        return response()->json([
            'correct' => $correct,
            'title' => $answer->title,
            'artist' => $answer->artist,
            'duration' => (float) $validated['duration'],
        ]);
    }
}
