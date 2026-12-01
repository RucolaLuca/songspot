<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Playlist extends Model
{
    protected $fillable = [
        'name',
        'description',
        'provider',
        'playlist_url',
        'cover_image',
    ];

    public function songs(): HasMany
    {
        return $this->hasMany(Song::class);
    }
}
