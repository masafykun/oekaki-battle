<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Player;
use App\Models\Room;

trait ManagesPlayerSession
{
    protected function rememberPlayer(Player $player): void
    {
        session([
            'player_id' => $player->id,
            'player_token' => $player->token,
        ]);
    }

    /** Resolve the session's player *for this room*, or null if they are not a member. */
    protected function currentPlayer(Room $room): ?Player
    {
        $id = session('player_id');
        $token = session('player_token');

        if (! $id || ! $token) {
            return null;
        }

        return Player::where('id', $id)
            ->where('room_id', $room->id)
            ->where('token', $token)
            ->first();
    }
}
