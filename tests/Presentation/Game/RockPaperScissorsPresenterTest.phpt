<?php

/**
 * TEST: rock paper scissors presenter, two players through the test client
 */

declare(strict_types=1);

use Nette\Application\BadRequestException;
use Tester\Assert;
use Tester\DomQuery;
use Tests\Support\TestClient;
use Tests\Support\TestResult;

require __DIR__ . '/../../bootstrap.php';

/**
 * room id behind the lobby's "new game" button
 */
function newRoom(TestClient $client): string
{
    $href = (string) DomQuery::fromHtml($client->request('default')->html())->find('a.btn-primary')[0]['href'];
    Assert::match('~^/rock-paper-scissors/([A-Za-z0-9-]+)/game$~', $href);

    return explode('/', $href)[2];
}

function assertBadRequest(TestResult $result, int $code): void
{
    Assert::type(BadRequestException::class, $result->exception);
    Assert::same($code, $result->exception->getCode());
}

/**
 * @return list<array{topic: string, params: array<string, mixed>, template: string}>
 */
function sent(TestResult $result, string $template): array
{
    return array_values(array_filter($result->published, static fn (array $sent): bool => basename($sent['template']) === $template));
}

test('room id outside the mask: 404', function (): void {
    assertBadRequest(new TestClient('a', 'Alice')->request('game', ['room' => 'x y']), 404);
});

test('unknown room not issued by the lobby: back to the lobby', function (): void {
    $result = new TestClient('a', 'Alice')->request('game', ['room' => 'never-issued']);
    Assert::match('~^http://localhost/rock-paper-scissors/(\?_fid=\w+)?$~', (string) $result->redirectUrl()); // with the roomGone flash
});

test('a duel: arrival, reload, moves', function (): void {
    $a = new TestClient('a', 'Alice');
    $b = new TestClient('b', 'Bob');
    $room = newRoom($a);

    // A opens the room issued by the lobby: listed in the lobby
    $opened = $a->request('game', ['room' => $room]);
    Assert::null($opened->exception);
    Assert::contains('data-leave-url', $opened->html());
    Assert::contains('waitingRooms.stream.latte', $opened->publishedTemplates('room/lobby'));

    // B arrives: A is told
    $joined = sent($b->request('game', ['room' => $room]), 'joined.stream.latte');
    Assert::count(1, $joined);
    Assert::same("room/{$room}", $joined[0]['topic']);
    Assert::same('b', $joined[0]['params']['sender']);

    // B reloads: nothing new for A
    Assert::same([], sent($b->request('game', ['room' => $room]), 'joined.stream.latte'));

    // A plays
    $played = $a->signal('play', ['room' => $room, 'hand' => 'rock']);
    Assert::true(isset($played->snippets()['snippet--toasts'], $played->snippets()['snippet--opponent']));
    $streams = sent($played, 'played.stream.latte');
    Assert::count(1, $streams);
    Assert::same('a', $streams[0]['params']['sender']);

    // A plays again before B: refused
    $ahead = $a->signal('play', ['room' => $room, 'hand' => 'paper']);
    Assert::contains("Your opponent hasn't played yet.", html_entity_decode($ahead->snippets()['snippet--toasts'] ?? '', ENT_QUOTES));
    Assert::same([], sent($ahead, 'played.stream.latte'));

    // unknown hand: 404
    assertBadRequest($a->signal('play', ['room' => $room, 'hand' => 'banana']), 404);

    // play! is POST only
    Assert::type(BadRequestException::class, $a->request('game', ['room' => $room, 'do' => 'play', 'hand' => 'rock'])->exception);
});

test('B leaves: A goes back to waiting, without B as opponent', function (): void {
    $a = new TestClient('a', 'Alice');
    $b = new TestClient('b', 'Bob');
    $room = newRoom($a);
    $a->request('game', ['room' => $room]);
    $leaveUrl = html_entity_decode((string) DomQuery::fromHtml($b->request('game', ['room' => $room])->html())->find('[data-leave-url]')[0]['data-leave-url']);
    parse_str((string) parse_url($leaveUrl, PHP_URL_QUERY), $query);

    $left = sent($b->signal('leave', ['room' => $room, 'page' => $query['page']]), 'left.stream.latte');
    Assert::count(1, $left);
    Assert::null($left[0]['params']['state']->opponent);
});
