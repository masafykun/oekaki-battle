<?php

namespace Tests\Feature;

use App\Game\GameService;
use App\Models\Player;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GamePlayTest extends TestCase
{
    use RefreshDatabase;

    private function game(): GameService
    {
        return app(GameService::class);
    }

    public function test_creating_a_room_makes_a_host_player(): void
    {
        [$room, $host] = $this->game()->createRoom('アリス');

        $this->assertSame('waiting', $room->status);
        $this->assertTrue($host->is_host);
        $this->assertSame($host->id, $room->host_player_id);
        $this->assertSame(5, strlen($room->code));
    }

    public function test_host_can_start_once_two_players_are_present(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('アリス');
        $game->joinRoom($room, 'ボブ');

        $game->startGame($room->fresh(), $host);
        $room->refresh();

        $this->assertSame('playing', $room->status);
        $this->assertNotNull($room->current_drawer_id);
        $this->assertNotNull($room->current_word);
        $this->assertSame(1, $room->round);
    }

    public function test_a_solo_room_cannot_start(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('ひとり');

        $this->expectException(HttpException::class);
        $game->startGame($room->fresh(), $host);
    }

    public function test_a_correct_guess_scores_both_guesser_and_drawer(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('アリス');
        $game->joinRoom($room, 'ボブ');
        $game->joinRoom($room, 'キャロル');
        $game->startGame($room->fresh(), $host);
        $room->refresh();

        $guesser = $room->players()->where('id', '!=', $room->current_drawer_id)->first();
        $game->submitGuess($room->fresh(), $guesser->fresh(), $room->current_word);

        $this->assertTrue($guesser->fresh()->has_guessed);
        $this->assertGreaterThan(0, $guesser->fresh()->score);
        $this->assertSame(30, Player::find($room->current_drawer_id)->score);
    }

    public function test_guess_matching_is_kana_insensitive(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('アリス');
        $game->joinRoom($room, 'ボブ');
        $game->joinRoom($room, 'キャロル'); // 3 players so a single correct guess does not end the turn
        $game->startGame($room->fresh(), $host);
        $room->refresh();
        $room->update(['current_word' => 'ねこ']);

        $guesser = $room->players()->where('id', '!=', $room->current_drawer_id)->first();
        $game->submitGuess($room->fresh(), $guesser->fresh(), 'ネコ'); // katakana guess

        $this->assertTrue($guesser->fresh()->has_guessed);
    }

    public function test_turn_advances_when_everyone_has_guessed(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('アリス');
        $game->joinRoom($room, 'ボブ');
        $game->startGame($room->fresh(), $host);
        $room->refresh();
        $firstSeq = $room->turn_seq;

        $guesser = $room->players()->where('id', '!=', $room->current_drawer_id)->first();
        $game->submitGuess($room->fresh(), $guesser->fresh(), $room->current_word);

        $this->assertGreaterThan($firstSeq, $room->fresh()->turn_seq);
    }

    public function test_masked_word_hides_the_letters(): void
    {
        $room = new Room(['current_word' => 'ねこ']);
        $this->assertSame('＿ ＿', $room->maskedWord());
    }

    public function test_home_page_loads(): void
    {
        $this->get('/')->assertOk()->assertSee('お絵描き当てっこ');
    }

    public function test_create_room_endpoint_redirects_into_a_room(): void
    {
        $this->post('/rooms', ['name' => 'テスター'])->assertRedirect();
        $this->assertSame(1, Room::count());
    }

    public function test_secret_word_is_forbidden_to_non_drawers(): void
    {
        $game = $this->game();
        [$room, $host] = $game->createRoom('アリス');
        $game->joinRoom($room, 'ボブ');
        $game->startGame($room->fresh(), $host);

        $this->get("/r/{$room->code}/word")->assertForbidden();
    }
}
