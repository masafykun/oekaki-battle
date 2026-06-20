<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** A chat line: a normal message, an (incorrect) guess, a correct-guess notice, or a system line. */
class ChatPosted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /** @param array{kind:string,name?:string,text:string} $message */
    public function __construct(public string $code, public array $message)
    {
    }

    public function broadcastOn(): array
    {
        return [new Channel('room.'.$this->code)];
    }

    public function broadcastAs(): string
    {
        return 'chat.posted';
    }

    public function broadcastWith(): array
    {
        return ['message' => $this->message];
    }
}
