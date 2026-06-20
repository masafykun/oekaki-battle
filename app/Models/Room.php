<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    protected $guarded = [];

    protected $casts = [
        'turn_ends_at' => 'datetime',
    ];

    public function players(): HasMany
    {
        return $this->hasMany(Player::class)->orderBy('id');
    }

    public function drawer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'current_drawer_id');
    }

    public function isPlaying(): bool
    {
        return $this->status === 'playing';
    }

    /** Word shown to non-drawers: one ＿ per character. */
    public function maskedWord(): ?string
    {
        if (! $this->current_word) {
            return null;
        }

        $chars = preg_split('//u', $this->current_word, -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_map(
            fn (string $c) => $c === ' ' ? '　' : '＿',
            $chars
        ));
    }

    /** State broadcast to every client in the room (never leaks the word). */
    public function snapshot(): array
    {
        $this->loadMissing('players');

        return [
            'code' => $this->code,
            'status' => $this->status,
            'round' => $this->round,
            'total_rounds' => $this->total_rounds,
            'turn_seq' => $this->turn_seq,
            'current_drawer_id' => $this->current_drawer_id,
            'word_length' => $this->current_word ? mb_strlen($this->current_word) : null,
            'masked_word' => $this->maskedWord(),
            'turn_ends_at' => optional($this->turn_ends_at)->toIso8601String(),
            'host_player_id' => $this->host_player_id,
            'players' => $this->players->map(fn (Player $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'score' => $p->score,
                'has_guessed' => (bool) $p->has_guessed,
                'is_host' => (bool) $p->is_host,
                'is_drawer' => $p->id === $this->current_drawer_id,
            ])->values()->all(),
        ];
    }
}
