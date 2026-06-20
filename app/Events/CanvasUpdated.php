<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A drawing action (stroke / clear / undo). Broadcast to everyone except the drawer. */
class CanvasUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public string $code, public array $payload)
    {
    }

    public function broadcastOn(): array
    {
        return [new Channel('room.'.$this->code)];
    }

    public function broadcastAs(): string
    {
        return 'canvas.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
