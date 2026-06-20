<?php

namespace App\Game;

use App\Events\CanvasUpdated;
use App\Events\ChatPosted;
use App\Events\RoomUpdated;
use App\Models\Player;
use App\Models\Room;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class GameService
{
    public const TURN_SECONDS = 80;
    public const MIN_PLAYERS = 2;

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Create a new room with its host player. */
    public function createRoom(string $name): array
    {
        return DB::transaction(function () use ($name) {
            $room = Room::create([
                'code' => $this->uniqueCode(),
                'status' => 'waiting',
            ]);

            $player = $this->addPlayer($room, $name, isHost: true);

            $room->update(['host_player_id' => $player->id]);

            return [$room->fresh(), $player];
        });
    }

    /** Join an existing room. */
    public function joinRoom(Room $room, string $name): Player
    {
        $player = $this->addPlayer($room, $name, isHost: false);

        $this->systemLine($room, "{$player->name} が参加しました");
        $this->broadcastState($room);

        return $player;
    }

    private function addPlayer(Room $room, string $name, bool $isHost): Player
    {
        return $room->players()->create([
            'name' => mb_substr(trim($name), 0, 30) ?: 'ぬし',
            'token' => bin2hex(random_bytes(16)),
            'is_host' => $isHost,
            'last_seen_at' => now(),
        ]);
    }

    /** Host starts the game. */
    public function startGame(Room $room, Player $actor): void
    {
        abort_unless($actor->is_host, 403, 'ホストのみ開始できます');
        abort_if($room->status === 'playing', 422, 'すでに進行中です');

        $room->load('players');
        abort_if($room->players->count() < self::MIN_PLAYERS, 422, '2人以上必要です');

        $room->players()->update(['score' => 0, 'has_drawn' => false, 'has_guessed' => false]);
        $room->update(['status' => 'playing', 'round' => 1]);

        $room->load('players');
        $this->beginTurn($room, $room->players->first());
    }

    /** Start a drawing turn for $drawer. */
    private function beginTurn(Room $room, Player $drawer): void
    {
        $room->update([
            'current_drawer_id' => $drawer->id,
            'current_word' => WordBank::random(),
            'turn_seq' => $room->turn_seq + 1,
            'turn_ends_at' => now()->addSeconds(self::TURN_SECONDS),
            'status' => 'playing',
        ]);
        $room->players()->update(['has_guessed' => false]);

        broadcast(new CanvasUpdated($room->code, ['type' => 'clear']));
        $this->systemLine($room, "{$drawer->name} さんの番です。お題を描いてください！");
        $this->broadcastState($room->fresh(), 'turn_started');
    }

    /** A player submits a chat line which may be a guess. */
    public function submitGuess(Room $room, Player $player, string $text): void
    {
        $text = trim($text);
        if ($text === '') {
            return;
        }

        // Drawer and already-correct players may not chat during a live turn (would leak the word).
        if ($room->status === 'playing'
            && ($player->id === $room->current_drawer_id || $player->has_guessed)) {
            return;
        }

        $isGuessableState = $room->status === 'playing'
            && $player->id !== $room->current_drawer_id
            && ! $player->has_guessed;

        if ($isGuessableState && $this->matches($text, $room->current_word)) {
            $this->awardCorrectGuess($room, $player);

            return;
        }

        // Plain chat / wrong guess — visible to everyone.
        broadcast(new ChatPosted($room->code, [
            'kind' => 'chat',
            'name' => $player->name,
            'text' => $text,
        ]));
    }

    private function awardCorrectGuess(Room $room, Player $player): void
    {
        Cache::lock("room:{$room->id}", 5)->block(3, function () use ($room, $player) {
            $room->refresh();
            $player->refresh();
            if ($player->has_guessed || $player->id === $room->current_drawer_id) {
                return;
            }

            $remaining = max(0, now()->diffInSeconds($room->turn_ends_at, false));
            $points = (int) max(20, round($remaining / self::TURN_SECONDS * 100));

            $player->update(['has_guessed' => true, 'score' => $player->score + $points]);

            if ($room->current_drawer_id) {
                Player::where('id', $room->current_drawer_id)->increment('score', 30);
            }

            $this->systemLine($room, "🎉 {$player->name} さんが正解！ (+{$points})", 'correct');
            $this->broadcastState($room->fresh());

            if ($this->everyoneGuessed($room->fresh())) {
                $this->endTurn($room->fresh());
            }
        });
    }

    private function everyoneGuessed(Room $room): bool
    {
        $room->load('players');
        $guessers = $room->players->where('id', '!=', $room->current_drawer_id);

        return $guessers->isNotEmpty() && $guessers->every->has_guessed;
    }

    /** End the current turn: reveal the word and advance. */
    public function endTurn(Room $room): void
    {
        $word = $room->current_word;
        if ($word) {
            $this->systemLine($room, "⏱ 正解は「{$word}」でした", 'reveal');
        }

        if ($room->current_drawer_id) {
            Player::where('id', $room->current_drawer_id)->update(['has_drawn' => true]);
        }

        $this->advance($room->fresh());
    }

    /** Time ran out — only advances if the reported turn is still the live one. */
    public function timeoutTurn(Room $room, int $turnSeq): void
    {
        Cache::lock("room:{$room->id}", 5)->block(3, function () use ($room, $turnSeq) {
            $room->refresh();
            if ($room->status !== 'playing' || $room->turn_seq !== $turnSeq) {
                return;
            }
            if ($room->turn_ends_at && $room->turn_ends_at->isFuture()) {
                return;
            }
            $this->endTurn($room);
        });
    }

    /** Pick the next drawer, advance the round, or finish the game. */
    private function advance(Room $room): void
    {
        $room->load('players');
        $next = $room->players->firstWhere('has_drawn', false);

        if ($next) {
            $this->beginTurn($room, $next);

            return;
        }

        // Round complete.
        if ($room->round >= $room->total_rounds) {
            $this->finishGame($room);

            return;
        }

        $room->update(['round' => $room->round + 1]);
        $room->players()->update(['has_drawn' => false]);
        $room->load('players');
        $this->beginTurn($room, $room->players->first());
    }

    private function finishGame(Room $room): void
    {
        $room->update([
            'status' => 'finished',
            'current_drawer_id' => null,
            'current_word' => null,
            'turn_ends_at' => null,
        ]);

        $room->load('players');
        $winner = $room->players->sortByDesc('score')->first();
        if ($winner) {
            $this->systemLine($room, "🏆 ゲーム終了！優勝は {$winner->name}（{$winner->score}点）", 'win');
        }
        $this->broadcastState($room->fresh(), 'game_ended');
    }

    /** Reset a finished room back to the lobby keeping players & names. */
    public function restart(Room $room, Player $actor): void
    {
        abort_unless($actor->is_host, 403, 'ホストのみ操作できます');

        $room->update([
            'status' => 'waiting',
            'round' => 0,
            'current_drawer_id' => null,
            'current_word' => null,
            'turn_ends_at' => null,
        ]);
        $room->players()->update(['score' => 0, 'has_drawn' => false, 'has_guessed' => false]);

        $this->systemLine($room, 'ロビーに戻りました。もう一度遊べます！');
        $this->broadcastState($room->fresh());
    }

    private function matches(string $guess, ?string $word): bool
    {
        if (! $word) {
            return false;
        }

        return $this->normalize($guess) === $this->normalize($word);
    }

    private function normalize(string $s): string
    {
        // Normalize so guesses match regardless of kana form or width.
        $s = mb_strtolower(trim($s));
        $s = mb_convert_kana($s, 'KV'); // half-width kana -> full-width katakana
        $s = mb_convert_kana($s, 'c');  // full-width katakana -> hiragana

        return preg_replace('/\s+/u', '', $s);
    }

    private function systemLine(Room $room, string $text, string $kind = 'system'): void
    {
        broadcast(new ChatPosted($room->code, ['kind' => $kind, 'text' => $text]));
    }

    private function broadcastState(Room $room, ?string $notice = null): void
    {
        $room->load('players');
        broadcast(new RoomUpdated($room, $notice));
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 5; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Room::where('code', $code)->exists());

        return $code;
    }
}
