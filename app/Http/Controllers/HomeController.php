<?php

namespace App\Http\Controllers;

use App\Game\GameService;
use App\Http\Controllers\Concerns\ManagesPlayerSession;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    use ManagesPlayerSession;

    public function __construct(private GameService $game)
    {
    }

    public function index()
    {
        return view('home');
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30'],
        ]);

        [$room, $player] = $this->game->createRoom($data['name']);
        $this->rememberPlayer($player);

        return redirect()->route('room.show', $room->code);
    }

    public function join(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'size:5'],
        ]);

        $code = Str::upper($data['code']);
        $room = Room::where('code', $code)->first();

        if (! $room) {
            return back()->withErrors(['code' => 'その合言葉の部屋は見つかりませんでした'])->withInput();
        }

        $player = $this->game->joinRoom($room, $data['name']);
        $this->rememberPlayer($player);

        return redirect()->route('room.show', $room->code);
    }
}
