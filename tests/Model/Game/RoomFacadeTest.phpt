<?php

declare(strict_types=1);

use App\Model\Game\Room\Player;
use App\Model\Game\Room\RoomFacade;
use App\Model\Game\Room\WaitingRoom;
use Tester\Assert;
use Tests\Support\TestDatabase;

require __DIR__ . '/../../bootstrap.php';

test('reload: second join of the same player is not an arrival', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    Assert::true($rooms->join('r1', 'rps', 'a', 'Alice', 'p1'));
    Assert::false($rooms->join('r1', 'rps', 'a', 'Alice', 'p2'));
});

test('stale beacon from the previous page does not remove the player', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p1');
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p2');
    Assert::false($rooms->leave('r1', 'a', 'p1'));
    Assert::true($rooms->exists('r1', 'rps'));
    Assert::true($rooms->leave('r1', 'a', 'p2'));
    Assert::false($rooms->exists('r1', 'rps'));
});

test('waiting rooms list rooms with exactly one player, oldest first', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p1');
    $rooms->join('r2', 'rps', 'b', 'Bob', 'p2');
    $rooms->join('r2', 'rps', 'c', 'Carol', 'p3');
    Assert::equal([new WaitingRoom('r1', 'Alice', 'a')], $rooms->waitingRooms('rps', 2));
});

test('cleanRooms(-1) removes every presence', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p1');
    $rooms->join('r1', 'rps', 'b', 'Bob', 'p2');
    Assert::same(2, $rooms->cleanRooms(-1));
    Assert::false($rooms->exists('r1', 'rps'));
});

test('players() returns arrival order', function (): void {
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    $rooms->join('r1', 'rps', 'b', 'Bob', 'p1');
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p2');
    $database->table('room_players')->where('userId', 'b')->update(['joinedAt' => 2000]);
    $database->table('room_players')->where('userId', 'a')->update(['joinedAt' => 1000]);
    Assert::equal([new Player('a', 'Alice', 1000), new Player('b', 'Bob', 2000)], $rooms->players('r1'));
});

test('opponent() is the last other arrival', function (): void {
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    foreach (['a' => 'Alice', 'b' => 'Bob', 'c' => 'Carol'] as $userId => $username) {
        $rooms->join('r1', 'rps', $userId, $username, "p-{$userId}");
    }
    $database->table('room_players')->where('userId', 'a')->update(['joinedAt' => 1000]);
    $database->table('room_players')->where('userId', 'b')->update(['joinedAt' => 2000]);
    $database->table('room_players')->where('userId', 'c')->update(['joinedAt' => 3000]);
    Assert::equal(new Player('c', 'Carol', 3000), $rooms->opponent('r1', 'a'));
    Assert::equal(new Player('b', 'Bob', 2000), $rooms->opponent('r1', 'c'));
    Assert::null($rooms->opponent('r2', 'a'));
});

test('a room belongs to one game', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p1');
    Assert::true($rooms->exists('r1', 'rps'));
    Assert::false($rooms->exists('r1', 'other-game'));
});

test('waiting rooms of another game are not listed', function (): void {
    $rooms = new RoomFacade(TestDatabase::create());
    $rooms->join('r1', 'other-game', 'a', 'Alice', 'p1');
    $rooms->join('r2', 'rps', 'b', 'Bob', 'p2');
    Assert::equal([new WaitingRoom('r2', 'Bob', 'b')], $rooms->waitingRooms('rps', 2));
    Assert::equal([new WaitingRoom('r1', 'Alice', 'a')], $rooms->waitingRooms('other-game', 6));
});

test('cleanRooms drops the empty rooms older than the ttl, keeps the events', function (): void {
    $database = TestDatabase::create();
    $rooms = new RoomFacade($database);
    $rooms->join('r1', 'rps', 'a', 'Alice', 'p1');
    $rooms->join('r2', 'rps', 'b', 'Bob', 'p2');
    $database->query("INSERT INTO game_events (room, type, createdAt) VALUES ('r1', 'handChosen', 1)");
    $database->table('room_players')->where('room', 'r1')->update(['joinedAt' => 1]);
    $database->table('rooms')->where('id', 'r1')->update(['createdAt' => 1]);
    Assert::same(1, $rooms->cleanRooms());
    Assert::same(['r2'], $database->table('rooms')->fetchPairs(null, 'id'));
    Assert::same(1, $database->table('game_events')->count());
});
