<?php

use App\Http\Controllers\PlaylistController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/play', [PlaylistController::class, 'play'])->name('play');
Route::post('/play/round', [PlaylistController::class, 'startRound'])
    ->name('play.round');
Route::post('/play/guess', [PlaylistController::class, 'submitGuess'])
    ->name('play.guess');

Route::get('/playlists', [PlaylistController::class, 'index'])
    ->name('playlists');

Route::post('/playlists', [PlaylistController::class, 'store'])
    ->name('playlists.store');

Route::delete('/playlists/{playlist}', [PlaylistController::class, 'destroy'])
    ->name('playlists.destroy');

Route::get('/playlists/{playlist}', [PlaylistController::class, 'show'])
    ->name('playlists.show');

Route::post('/playlists/{playlist}/songs', [PlaylistController::class, 'storeSong'])
    ->name('playlists.songs.store');

Route::post('/playlists/{playlist}/songs/bulk', [PlaylistController::class, 'bulkStoreSongs'])
    ->name('playlists.songs.bulk-store');

Route::patch('/playlists/{playlist}/songs/{song}', [PlaylistController::class, 'updateSong'])
    ->scopeBindings()
    ->name('playlists.songs.update');

Route::delete('/playlists/{playlist}/songs/{song}', [PlaylistController::class, 'destroySong'])
    ->scopeBindings()
    ->name('playlists.songs.destroy');

Route::view('/leaderboard', 'leaderboard')->name('leaderboard');
