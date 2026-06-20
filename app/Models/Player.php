<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    protected $guarded = [];

    protected $casts = [
        'has_guessed' => 'boolean',
        'is_host' => 'boolean',
        'has_drawn' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    protected $hidden = ['token'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
