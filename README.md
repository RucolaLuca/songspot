# SongSpot

SongSpot is a Laravel music-guessing game. Create a playlist and upload audio files you have rights to use. The playlist page lets you play each full song; game rounds pick a fresh random section of up to 15 seconds, and the slider lets you choose how much to hear (0.1 to 15 seconds).

## Local setup

```powershell
composer install
npm install
php artisan migrate
php artisan storage:link
npm run dev
```

With Herd, open the project's local site in your browser. Keep `npm run dev` running while you work on the frontend.

FFmpeg and FFprobe must be installed and available on `PATH` to process uploaded audio. Upload MP3 files only; files must be at least 15 seconds long. You can enter up to eight artists, one per line. A playlist needs at least two uploaded tracks to start a guessing round.

## Spotify playlists

Paste a Spotify playlist link when creating a playlist to add Spotify's official embedded player. Spotify controls playback inside that player; its tracks are not available to this app as audio files, so they cannot be shuffled into short guessing clips. To play guessing rounds, upload audio files you have the right to use. Spotify playlists are saved as listening references and are not automatically imported as audio.

Run the test suite with:

```powershell
php artisan test
```
