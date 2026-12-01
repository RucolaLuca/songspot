<?php

namespace Tests\Feature;

use App\Models\Playlist;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PlaylistGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_saves_a_spotify_playlist_link_and_embeds_it(): void
    {
        $this->post(route('playlists.store'), [
            'name' => 'My Spotify playlist',
            'playlist_url' => 'https://open.spotify.com/playlist/1nqNfDEODU0JaAoePAc8d2?si=b3840255954948c7',
        ])->assertRedirect(route('playlists'));

        $playlist = Playlist::firstOrFail();

        $this->assertSame('spotify', $playlist->provider);
        $this->assertSame(
            'https://open.spotify.com/playlist/1nqNfDEODU0JaAoePAc8d2',
            $playlist->playlist_url
        );

        $this->get(route('playlists.show', $playlist))
            ->assertOk()
            ->assertSee('open.spotify.com/embed/playlist/1nqNfDEODU0JaAoePAc8d2', false);
    }

    public function test_it_rejects_non_spotify_playlist_links(): void
    {
        $this->from(route('playlists'))->post(route('playlists.store'), [
            'name' => 'Not Spotify',
            'playlist_url' => 'https://example.com/playlist/anything',
        ])->assertRedirect(route('playlists'))
            ->assertSessionHasErrors('playlist_url');

        $this->assertDatabaseCount('playlists', 0);
    }

    public function test_playlist_song_preview_uses_the_full_audio_file(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Full song preview',
            'artist' => "Artist One\nArtist Two",
            'audio_path' => 'songs/originals/full-song.mp3',
            'clip_path' => 'songs/clips/short-clip.mp3',
        ]);
        Storage::disk('public')->put($song->audio_path, 'full audio');
        Storage::disk('public')->put($song->clip_path, 'short clip');

        $this->get(route('playlists.show', $playlist))
            ->assertOk()
            ->assertSee('Full song preview')
            ->assertSee('Artist One & Artist Two')
            ->assertSee('Full song')
            ->assertSee('class="song-grid"', false)
            ->assertSee('class="song-item"', false)
            ->assertSee('data-audio-toggle', false)
            ->assertSee('data-audio-volume', false)
            ->assertSee('data-audio-seek', false)
            ->assertSee('data-audio-time', false)
            ->assertSee('value="10"', false)
            ->assertSee('10%</output>', false)
            ->assertDontSee('<audio controls', false)
            ->assertSee('src="'.asset('storage/'.$song->audio_path).'"', false)
            ->assertDontSee(asset('storage/'.$song->clip_path));
    }

    public function test_uploaded_song_saves_and_displays_cover_art(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'songspot-');
        $audioPath = $temporaryPath.'.mp3';
        unlink($temporaryPath);

        try {
            (new Process([
                'ffmpeg',
                '-y',
                '-f', 'lavfi',
                '-i', 'sine=frequency=440:duration=16',
                '-c:a', 'libmp3lame',
                '-b:a', '64k',
                $audioPath,
            ]))->mustRun();

            $this->post(route('playlists.songs.store', $playlist), [
                'title' => 'Song with cover',
                'artist' => "Artist One\nArtist Two",
                'cover_image' => UploadedFile::fake()->image('cover.png'),
                'audio' => new UploadedFile(
                    $audioPath,
                    'song.mp3',
                    'audio/mpeg',
                    null,
                    true
                ),
            ])->assertRedirect(route('playlists.show', $playlist))
                ->assertSessionHas('success', 'Song uploaded successfully!');
        } finally {
            if (file_exists($audioPath)) {
                unlink($audioPath);
            }
        }

        $song = $playlist->songs()->firstOrFail();

        $this->assertSame("Artist One\nArtist Two", $song->artist);
        $this->assertNotNull($song->cover_image);
        Storage::disk('public')->assertExists($song->cover_image);

        $this->get(route('playlists.show', $playlist))
            ->assertOk()
            ->assertSee('src="'.asset('storage/'.$song->cover_image).'"', false);
    }

    public function test_song_cover_art_can_be_replaced_and_old_cover_is_removed(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Song with cover',
            'cover_image' => 'songs/covers/old.png',
        ]);
        Storage::disk('public')->put($song->cover_image, 'old cover');

        $this->patch(route('playlists.songs.update', [$playlist, $song]), [
            'title' => 'Song with cover',
            'artist' => '',
            'cover_image' => UploadedFile::fake()->image('new-cover.png'),
        ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHas('success', 'Song details and cover art updated successfully!');

        $song->refresh();

        $this->assertNotSame('songs/covers/old.png', $song->cover_image);
        Storage::disk('public')->assertMissing('songs/covers/old.png');
        Storage::disk('public')->assertExists($song->cover_image);
    }

    public function test_song_update_rejects_non_image_cover_art(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Song with cover',
            'cover_image' => 'songs/covers/current.png',
        ]);
        Storage::disk('public')->put($song->cover_image, 'existing cover');

        $this->from(route('playlists.show', $playlist))
            ->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => 'Song with cover',
                'artist' => '',
                'cover_image' => UploadedFile::fake()->create('not-an-image.txt', 1, 'text/plain'),
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('cover_image');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'cover_image' => 'songs/covers/current.png',
        ]);
        Storage::disk('public')->assertExists('songs/covers/current.png');
    }

    public function test_song_details_can_be_updated(): void
    {
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Old title',
            'artist' => 'Old artist',
        ]);

        $this->patch(route('playlists.songs.update', [$playlist, $song]), [
            'title' => 'New title',
            'artist' => 'New artist',
        ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHas('success', 'Song details updated successfully!');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'playlist_id' => $playlist->id,
            'title' => 'New title',
            'artist' => 'New artist',
        ]);
    }

    public function test_song_can_be_updated_with_eight_artists_on_separate_lines(): void
    {
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create(['title' => 'Collaboration']);
        $artists = ['Artist One', 'Artist Two', 'Artist Three', 'Artist Four', 'Artist Five', 'Artist Six', 'Artist Seven', 'Artist Eight'];

        $this->patch(route('playlists.songs.update', [$playlist, $song]), [
            'title' => 'Collaboration',
            'artist' => implode("\r\n", $artists),
        ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHas('success', 'Song details updated successfully!');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'artist' => implode("\n", $artists),
        ]);
    }

    public function test_song_update_rejects_more_than_eight_artists(): void
    {
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Collaboration',
            'artist' => 'Original artist',
        ]);

        $this->from(route('playlists.show', $playlist))
            ->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => 'Changed title',
                'artist' => implode("\n", array_fill(0, 9, 'Artist')),
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('artist');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'title' => 'Collaboration',
            'artist' => 'Original artist',
        ]);
    }

    public function test_song_details_cannot_be_updated_with_an_empty_title(): void
    {
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create(['title' => 'Original title']);

        $this->from(route('playlists.show', $playlist))
            ->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => '',
                'artist' => '',
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('title');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'title' => 'Original title',
        ]);
    }

    public function test_song_audio_can_be_replaced_and_old_files_are_removed(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Original title',
            'audio_path' => 'songs/originals/old.mp3',
            'clip_path' => 'songs/clips/old.mp3',
            'duration_seconds' => 180,
        ]);
        Storage::disk('public')->put($song->audio_path, 'old original');
        Storage::disk('public')->put($song->clip_path, 'old preview');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'songspot-');
        $replacementPath = $temporaryPath.'.mp3';
        unlink($temporaryPath);

        try {
            (new Process([
                'ffmpeg',
                '-y',
                '-f', 'lavfi',
                '-i', 'sine=frequency=440:duration=16',
                '-c:a', 'libmp3lame',
                '-b:a', '64k',
                $replacementPath,
            ]))->mustRun();

            $this->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => 'Updated title',
                'artist' => 'Updated artist',
                'audio' => new UploadedFile(
                    $replacementPath,
                    'replacement.mp3',
                    'audio/mpeg',
                    null,
                    true
                ),
            ])->assertRedirect(route('playlists.show', $playlist))
                ->assertSessionHas('success', 'Song details and audio updated successfully!');
        } finally {
            if (file_exists($replacementPath)) {
                unlink($replacementPath);
            }
        }

        $song->refresh();

        $this->assertSame('Updated title', $song->title);
        $this->assertSame('Updated artist', $song->artist);
        $this->assertGreaterThanOrEqual(15, $song->duration_seconds);
        $this->assertNotSame('songs/originals/old.mp3', $song->audio_path);
        $this->assertNotSame('songs/clips/old.mp3', $song->clip_path);
        Storage::disk('public')->assertMissing('songs/originals/old.mp3');
        Storage::disk('public')->assertMissing('songs/clips/old.mp3');
        Storage::disk('public')->assertExists($song->audio_path);
        Storage::disk('public')->assertExists($song->clip_path);
    }

    public function test_invalid_replacement_audio_keeps_the_existing_song_unchanged(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Original title',
            'audio_path' => 'songs/originals/current.mp3',
            'clip_path' => 'songs/clips/current.mp3',
        ]);
        Storage::disk('public')->put($song->audio_path, 'original audio');
        Storage::disk('public')->put($song->clip_path, 'original preview');

        $this->from(route('playlists.show', $playlist))
            ->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => 'Changed title',
                'artist' => 'Changed artist',
                'audio' => UploadedFile::fake()->create('replacement.txt', 1, 'text/plain'),
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('audio');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'title' => 'Original title',
            'audio_path' => 'songs/originals/current.mp3',
            'clip_path' => 'songs/clips/current.mp3',
        ]);
        Storage::disk('public')->assertExists($song->audio_path);
        Storage::disk('public')->assertExists($song->clip_path);
    }

    public function test_song_upload_rejects_non_mp3_audio(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);

        $this->from(route('playlists.show', $playlist))
            ->post(route('playlists.songs.store', $playlist), [
                'title' => 'WAV song',
                'artist' => 'Artist',
                'audio' => UploadedFile::fake()->create('track.wav', 1, 'audio/wav'),
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('audio');

        $this->assertDatabaseCount('songs', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_song_audio_replacement_rejects_non_mp3_audio(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Original title',
            'audio_path' => 'songs/originals/current.mp3',
            'clip_path' => 'songs/clips/current.mp3',
        ]);
        Storage::disk('public')->put($song->audio_path, 'original audio');
        Storage::disk('public')->put($song->clip_path, 'original preview');

        $this->from(route('playlists.show', $playlist))
            ->patch(route('playlists.songs.update', [$playlist, $song]), [
                'title' => 'Original title',
                'artist' => '',
                'audio' => UploadedFile::fake()->create('replacement.wav', 1, 'audio/wav'),
            ])->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHasErrors('audio');

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'audio_path' => 'songs/originals/current.mp3',
            'clip_path' => 'songs/clips/current.mp3',
        ]);
        Storage::disk('public')->assertExists($song->audio_path);
        Storage::disk('public')->assertExists($song->clip_path);
    }

    public function test_deleting_a_song_removes_its_audio_files_and_record(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'My playlist']);
        $song = $playlist->songs()->create([
            'title' => 'Song to delete',
            'audio_path' => 'songs/originals/delete.mp3',
            'clip_path' => 'songs/clips/delete.mp3',
            'cover_image' => 'songs/covers/delete.png',
        ]);
        Storage::disk('public')->put($song->audio_path, 'original audio');
        Storage::disk('public')->put($song->clip_path, 'preview audio');
        Storage::disk('public')->put($song->cover_image, 'cover image');

        $this->delete(route('playlists.songs.destroy', [$playlist, $song]))
            ->assertRedirect(route('playlists.show', $playlist))
            ->assertSessionHas('success', 'Song deleted successfully!');

        $this->assertDatabaseMissing('songs', ['id' => $song->id]);
        Storage::disk('public')->assertMissing($song->audio_path);
        Storage::disk('public')->assertMissing($song->clip_path);
        Storage::disk('public')->assertMissing($song->cover_image);
    }

    public function test_song_routes_cannot_change_a_song_in_another_playlist(): void
    {
        $playlist = Playlist::create(['name' => 'First playlist']);
        $otherPlaylist = Playlist::create(['name' => 'Second playlist']);
        $song = $otherPlaylist->songs()->create(['title' => 'Protected song']);

        $this->patch(route('playlists.songs.update', [$playlist, $song]), [
            'title' => 'Changed title',
            'artist' => 'Changed artist',
        ])->assertNotFound();

        $this->delete(route('playlists.songs.destroy', [$playlist, $song]))
            ->assertNotFound();

        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'playlist_id' => $otherPlaylist->id,
            'title' => 'Protected song',
        ]);
    }

    public function test_a_round_picks_a_song_and_accepts_a_guess_without_revealing_the_answer(): void
    {
        Storage::fake('public');
        $playlist = Playlist::create(['name' => 'Guessing game']);
        $song = $playlist->songs()->create([
            'title' => 'Hidden answer',
            'artist' => 'Test artist',
            'audio_path' => 'songs/originals/answer.mp3',
            'clip_path' => 'songs/clips/answer.mp3',
            'clip_start' => 42.5,
            'duration_seconds' => 210,
        ]);
        $playlist->songs()->create([
            'title' => 'Other choice',
            'artist' => 'Other artist',
            'audio_path' => 'songs/originals/other.mp3',
            'clip_path' => 'songs/clips/other.mp3',
            'clip_start' => 12,
            'duration_seconds' => 180,
        ]);
        Storage::disk('public')->put($song->audio_path, 'test audio');
        Storage::disk('public')->put('songs/originals/other.mp3', 'other test audio');

        $roundResponse = $this->postJson(route('play.round'), [
            'playlist_id' => $playlist->id,
        ])->assertOk()
            ->assertJsonFragment(['title' => 'Hidden answer'])
            ->assertJsonMissingPath('correct_option');

        $round = session('songspot_round');
        $correctOption = $round['correct_option'];
        $correctSong = Song::findOrFail($round['options'][$correctOption]);
        $startSeconds = $roundResponse->json('start_seconds');

        $this->assertSame(
            Storage::disk('public')->url($correctSong->audio_path),
            $roundResponse->json('audio_url')
        );
        $this->assertGreaterThanOrEqual(0, $startSeconds);
        $this->assertLessThanOrEqual($correctSong->duration_seconds - 15, $startSeconds);

        $wrongOption = collect($round['options'])->keys()
            ->first(fn (string $option) => $option !== $correctOption);

        $this->postJson(route('play.guess'), [
            'choice' => $wrongOption,
            'duration' => 0.1,
        ])->assertOk()
            ->assertJsonPath('correct', false)
            ->assertJsonPath('title', $correctSong->title);

        $this->postJson(route('play.round'), [
            'playlist_id' => $playlist->id,
        ])->assertOk();

        $round = session('songspot_round');
        $correctOption = $round['correct_option'];
        $correctSong = Song::findOrFail($round['options'][$correctOption]);

        $this->postJson(route('play.guess'), [
            'choice' => $correctOption,
            'duration' => 0.1,
        ])->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('title', $correctSong->title)
            ->assertJsonPath('duration', 0.1);
    }

    public function test_spotify_only_playlists_cannot_start_a_clip_round(): void
    {
        $playlist = Playlist::create([
            'name' => 'Spotify only',
            'provider' => 'spotify',
            'playlist_url' => 'https://open.spotify.com/playlist/1nqNfDEODU0JaAoePAc8d2',
        ]);

        $this->postJson(route('play.round'), [
            'playlist_id' => $playlist->id,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Upload at least two audio files to play a guessing round. Spotify embeds cannot be used as game clips.');
    }
}
