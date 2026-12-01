<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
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

    protected function artist(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $this->removeTopicSuffixes($value),
            set: fn (?string $value): ?string => $this->removeTopicSuffixes($value),
        );
    }

    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    private function removeTopicSuffixes(?string $artists): ?string
    {
        if ($artists === null) {
            return null;
        }

        return preg_replace('/[ \t]*-[ \t]*Topic[ \t]*(?=\r?$)/im', '', $artists) ?? $artists;
    }
}
