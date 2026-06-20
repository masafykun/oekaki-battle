<?php

namespace App\Events;

use App\Models\Room;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Full room-state snapshot pushed to everyone in the room. Never contains the secret word. */
class RoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public array $state;

    public function __construct(Room $room, public ?string $notice = null)
    {
        $this->state = $room->snapshot();
        $this->code = $room->code;
    }

    public string $code;

    public function broadcastOn(): array
    {
        return [new Channel('room.'.$this->code)];
    }

    public function broadcastAs(): string
    {
        return 'room.updated';
    }

    public function broadcastWith(): array
    {
        return ['state' => $this->state, 'notice' => $this->notice];
    }
}
