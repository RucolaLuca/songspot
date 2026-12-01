<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Song extends Model
{
    protected $fillable = [
        'playlist_id',
        'title',
        'artist',
        'provider_track_id',
        'track_url',
        'audio_path',
        'clip_path',
        'clip_start',
        'duration_seconds',
        'cover_image',
    ];

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }
}
