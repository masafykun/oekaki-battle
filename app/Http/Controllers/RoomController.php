<?php

namespace App\Http\Controllers;

use App\Events\CanvasUpdated;
use App\Game\GameService;
use App\Http\Controllers\Concerns\ManagesPlayerSession;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    use ManagesPlayerSession;

    public function __construct(private GameService $game)
    {
    }

    public function show(Room $room)
    {
        $player = $this->currentPlayer($room);

        return view('room', [
            'room' => $room,
            'player' => $player,
            'state' => $room->snapshot(),
            'turnSeconds' => GameService::TURN_SECONDS,
        ]);
    }

    /** Secret word — only the active drawer may read it. */
    public function word(Room $room)
    {
        $player = $this->currentPlayer($room);
        abort_unless($player && $player->id === $room->current_drawer_id, 403);

        return response()->json(['word' => $room->current_word]);
    }

    public function start(Room $room)
    {
        $player = $this->requirePlayer($room);
        $this->game->startGame($room, $player);

        return response()->noContent();
    }

    public function guess(Room $room, Request $request)
    {
        $player = $this->requirePlayer($room);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:120'],
        ]);

        $this->game->submitGuess($room, $player, $data['text']);

        return response()->noContent();
    }

    public function draw(Room $room, Request $request)
    {
        $player = $this->requirePlayer($room);
        abort_unless($player->id === $room->current_drawer_id, 403, '描けるのは出題者だけです');

        $data = $request->validate([
            'type' => ['required', Rule::in(['stroke', 'clear'])],
            'points' => ['array', 'max:300'],
            'points.*' => ['array', 'size:2'],
            'points.*.*' => ['numeric'],
            'color' => ['nullable', 'string', 'max:16'],
            'width' => ['nullable', 'numeric', 'min:1', 'max:48'],
        ]);

        broadcast(new CanvasUpdated($room->code, $data))->toOthers();

        return response()->noContent();
    }

    public function timeout(Room $room, Request $request)
    {
        $this->requirePlayer($room);
        $this->game->timeoutTurn($room, (int) $request->input('turn_seq'));

        return response()->noContent();
    }

    public function restart(Room $room)
    {
        $player = $this->requirePlayer($room);
        $this->game->restart($room, $player);

        return response()->noContent();
    }

    private function requirePlayer(Room $room)
    {
        $player = $this->currentPlayer($room);
        abort_unless($player, 403, 'この部屋のプレイヤーではありません');

        return $player;
    }
}
