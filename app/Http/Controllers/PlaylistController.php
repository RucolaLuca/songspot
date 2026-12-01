<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use App\Models\Song;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class PlaylistController extends Controller
{
    private const YOUTUBE_TITLE_SUFFIX_PATTERN = '/(?:\s*[\(\[]\s*|\s*[-–—]\s*|\s+)(?:official|lyrics?|music video|video|videoclip|audio|visuali[sz]er)\b.*$/iu';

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

    public function bulkStoreSongs(Request $request, Playlist $playlist): RedirectResponse
    {
        $validated = $request->validate([
            'audio_files' => ['required', 'array', 'min:1', 'max:20'],
            'audio_files.*' => ['required', 'file', 'mimes:mp3', 'extensions:mp3', 'max:51200'],
        ]);
        $uploadedCount = 0;
        $songsWithoutCoverArt = 0;
        $failures = [];
        $metadataWarnings = [];
        $musicBrainzLookups = 0;

        foreach ($validated['audio_files'] as $audioFile) {
            $audioData = [];
            $coverPath = null;

            try {
                $metadata = $this->readAudioMetadata($audioFile);
                $title = $metadata['title'] !== ''
                    ? $metadata['title']
                    : pathinfo($audioFile->getClientOriginalName(), PATHINFO_FILENAME);
                $title = trim($title);

                if ($title === '') {
                    $title = 'Untitled track';
                }

                $resolvedMetadata = null;

                if ($this->hasUnreliableAudioMetadata($metadata['title'], $metadata['artist'])) {
                    if ($musicBrainzLookups > 0) {
                        Sleep::for(1)->seconds();
                    }

                    $musicBrainzLookups++;

                    try {
                        $resolvedMetadata = $this->lookupMusicBrainzMetadata(
                            $metadata['title'],
                            $metadata['artist']
                        );
                    } catch (ConnectionException|RequestException $exception) {
                        Log::warning('MusicBrainz metadata lookup failed.', [
                            'exception' => $exception,
                        ]);
                    }

                    if ($resolvedMetadata === null) {
                        $metadataWarnings[] = $title;
                    }
                }

                if ($resolvedMetadata !== null) {
                    $title = $resolvedMetadata['title'];
                    $artistNames = $resolvedMetadata['artist_names'];
                } else {
                    $artistNames = preg_split('/(?:\r\n|\r|\n|;)/', $metadata['artist']) ?: [];
                }

                if (mb_strlen($title) > 255) {
                    throw ValidationException::withMessages([
                        'audio_files' => 'The detected song title is longer than 255 characters.',
                    ]);
                }

                $artist = $this->normalizeArtistNames(implode("\n", $artistNames));
                $audioData = $this->processAudioFile($audioFile);
                $coverPath = $this->extractEmbeddedCoverImage($audioFile);

                $playlist->songs()->create([
                    'title' => $title,
                    'artist' => $artist,
                    'cover_image' => $coverPath,
                    ...$audioData,
                ]);

                $uploadedCount++;

                if ($coverPath === null) {
                    $songsWithoutCoverArt++;
                }
            } catch (ValidationException $exception) {
                if ($audioData !== []) {
                    Storage::disk('public')->delete([
                        $audioData['audio_path'],
                        $audioData['clip_path'],
                    ]);
                }

                if ($coverPath !== null) {
                    Storage::disk('public')->delete($coverPath);
                }

                $messages = collect($exception->errors())->flatten()->all();
                $failures[] = $audioFile->getClientOriginalName().': '.implode(' ', $messages);
            }
        }

        if ($uploadedCount === 0) {
            return back()
                ->withErrors(['audio_files' => $failures])
                ->withInput();
        }

        $successMessage = 'Uploaded '.$uploadedCount.' '.Str::plural('song', $uploadedCount).'.';

        if ($songsWithoutCoverArt > 0) {
            $successMessage .= ' '.$songsWithoutCoverArt.' '
                .Str::plural('song', $songsWithoutCoverArt)
                .' '.($songsWithoutCoverArt === 1 ? 'has' : 'have')
                .' no embedded cover art.';
        }

        $redirect = redirect()
            ->route('playlists.show', $playlist)
            ->with('success', $successMessage)
            ->with('bulk_upload_errors', $failures);

        if ($metadataWarnings !== []) {
            $redirect->with('metadata_warnings', array_values(array_unique($metadataWarnings)));
        }

        return $redirect;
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

    private function hasUnreliableAudioMetadata(string $title, string $artists): bool
    {
        return preg_match(self::YOUTUBE_TITLE_SUFFIX_PATTERN, $title) === 1
            || preg_match('/\s+-\s+Topic\b/iu', $artists) === 1;
    }

    /**
     * @return array{title: string, artist_names: list<string>}|null
     */
    private function lookupMusicBrainzMetadata(string $title, string $artists): ?array
    {
        $hasVideoSuffix = preg_match(self::YOUTUBE_TITLE_SUFFIX_PATTERN, $title) === 1;
        $searchTitle = preg_replace(self::YOUTUBE_TITLE_SUFFIX_PATTERN, '', $title) ?? $title;
        $titleArtistHints = [];

        if ($hasVideoSuffix && preg_match('/^(.+?)\s+[-–—]\s+(.+)$/u', trim($searchTitle), $matches) === 1) {
            $titleArtistHints = $this->splitMusicBrainzArtistHints($matches[1]);
            $searchTitle = $matches[2];
        }

        $searchTitle = trim($searchTitle, " \t\n\r\0\x0B-–—");

        if ($searchTitle === '') {
            return null;
        }

        $response = Http::acceptJson()
            ->withUserAgent('SongSpot/1.0 (https://github.com/RucolaLuca/songspot)')
            ->connectTimeout(3)
            ->timeout(5)
            ->get('https://musicbrainz.org/ws/2/recording/', [
                'query' => 'recording:"'.$this->escapeMusicBrainzSearchTerm($searchTitle).'"',
                'fmt' => 'json',
                'limit' => 10,
            ])
            ->throw()
            ->json();

        $recordings = is_array($response) && is_array($response['recordings'] ?? null)
            ? $response['recordings']
            : [];
        $artistHints = array_map(
            fn (string $hint): string => $this->normalizeMusicBrainzText($hint),
            [...$titleArtistHints, ...$this->splitMusicBrainzArtistHints($artists)]
        );
        $normalizedSearchTitle = $this->normalizeMusicBrainzText($searchTitle);
        $matches = [];
        $hintedMatches = [];

        foreach ($recordings as $recording) {
            if (
                ! is_array($recording)
                || ! is_numeric($recording['score'] ?? null)
                || (int) $recording['score'] < 95
                || ! is_string($recording['title'] ?? null)
                || $this->normalizeMusicBrainzText($recording['title']) !== $normalizedSearchTitle
                || ! is_array($recording['artist-credit'] ?? null)
            ) {
                continue;
            }

            $artistNames = [];
            $normalizedArtistNames = [];

            foreach ($recording['artist-credit'] as $credit) {
                if (! is_array($credit)) {
                    continue;
                }

                $creditName = $credit['name'] ?? $credit['artist']['name'] ?? null;

                if (! is_string($creditName) || trim($creditName) === '') {
                    continue;
                }

                $normalizedCreditName = $this->normalizeMusicBrainzText($creditName);

                if (in_array($normalizedCreditName, $normalizedArtistNames, true)) {
                    continue;
                }

                $artistNames[] = trim($creditName);
                $normalizedArtistNames[] = $normalizedCreditName;
            }

            if ($artistNames === [] || count($artistNames) > 8) {
                continue;
            }

            $matchKey = serialize($normalizedArtistNames);
            $match = [
                'title' => trim($recording['title']),
                'artist_names' => $artistNames,
            ];
            $matches[$matchKey] = $match;

            if (array_intersect($artistHints, $normalizedArtistNames) !== []) {
                $hintedMatches[$matchKey] = $match;
            }
        }

        $confidentMatches = $hintedMatches !== [] ? $hintedMatches : $matches;

        return count($confidentMatches) === 1
            ? array_values($confidentMatches)[0]
            : null;
    }

    /**
     * @return list<string>
     */
    private function splitMusicBrainzArtistHints(string $artists): array
    {
        $artistLines = preg_split('/(?:\r\n|\r|\n|;)/', $artists) ?: [];
        $hints = [];

        foreach ($artistLines as $artistLine) {
            $artistLine = preg_replace('/\s+-\s+Topic\s*$/iu', '', trim($artistLine)) ?? $artistLine;
            $artistNames = preg_split('/\s*(?:&|,|\b(?:feat(?:uring)?|ft)\.?)\s*/iu', $artistLine) ?: [];

            foreach ($artistNames as $artistName) {
                if (trim($artistName) !== '') {
                    $hints[] = trim($artistName);
                }
            }
        }

        return $hints;
    }

    private function normalizeMusicBrainzText(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($value);
    }

    private function escapeMusicBrainzSearchTerm(string $value): string
    {
        return preg_replace_callback(
            '/[+\-&|!(){}\[\]^"~*?:\\\\\/]/u',
            fn (array $matches): string => '\\'.$matches[0],
            $value
        ) ?? $value;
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

    /**
     * @return array{title: string, artist: string}
     */
    private function readAudioMetadata(UploadedFile $audio): array
    {
        $probe = new Process([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format_tags=title,artist',
            '-of', 'json',
            $audio->getPathname(),
        ]);
        $probe->run();

        if (! $probe->isSuccessful()) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not read the MP3 tags. Make sure FFmpeg and FFprobe are installed and try another file.',
            ]);
        }

        $metadata = json_decode($probe->getOutput(), true);

        if (! is_array($metadata)) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not parse the MP3 tags from this file.',
            ]);
        }

        $tags = $metadata['format']['tags'] ?? [];

        if (! is_array($tags)) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not parse the MP3 tags from this file.',
            ]);
        }

        $tags = array_change_key_case($tags, CASE_LOWER);

        return [
            'title' => trim((string) ($tags['title'] ?? '')),
            'artist' => trim((string) ($tags['artist'] ?? '')),
        ];
    }

    private function extractEmbeddedCoverImage(UploadedFile $audio): ?string
    {
        $probe = new Process([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'stream=index:stream_disposition=attached_pic',
            '-of', 'json',
            $audio->getPathname(),
        ]);
        $probe->run();

        if (! $probe->isSuccessful()) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not inspect the MP3 for embedded cover art.',
            ]);
        }

        $metadata = json_decode($probe->getOutput(), true);

        if (! is_array($metadata) || ! is_array($metadata['streams'] ?? null)) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not inspect the MP3 streams for embedded cover art.',
            ]);
        }

        $streams = $metadata['streams'];
        $coverStreamIndex = null;

        foreach ($streams as $stream) {
            if (($stream['disposition']['attached_pic'] ?? 0) === 1) {
                $coverStreamIndex = $stream['index'] ?? null;

                break;
            }
        }

        if (! is_int($coverStreamIndex)) {
            return null;
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'songspot-cover-');

        if (! is_string($temporaryPath)) {
            throw ValidationException::withMessages([
                'audio_files' => 'Could not prepare the embedded cover art for import.',
            ]);
        }

        $coverImagePath = $temporaryPath.'.jpg';
        unlink($temporaryPath);

        try {
            $extract = new Process([
                'ffmpeg',
                '-y',
                '-v', 'error',
                '-i', $audio->getPathname(),
                '-map', '0:'.$coverStreamIndex,
                '-frames:v', '1',
                $coverImagePath,
            ]);
            $extract->run();

            if (! $extract->isSuccessful() || ! is_file($coverImagePath)) {
                throw ValidationException::withMessages([
                    'audio_files' => 'Could not extract the embedded cover art from this MP3.',
                ]);
            }

            return $this->storeCoverImage(new UploadedFile(
                $coverImagePath,
                'embedded-cover.jpg',
                'image/jpeg',
                null,
                true
            ));
        } finally {
            if (is_file($coverImagePath)) {
                unlink($coverImagePath);
            }
        }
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
