<?php

/**
 * TEST: the simulated job publishes each step to the visitor's topic, its streams render in every locale
 */

declare(strict_types=1);

use App\Model\Message\RunJobDemo;
use App\Model\Service\JobDemoHandler;
use App\Model\Service\JobDemoProgress;
use App\Model\Value\JobDemoState;
use Nette\Caching\Storages\MemoryStorage;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Raneomik\NetteMercure\Broadcaster;
use Tester\Assert;
use Tests\Support\TestContainer;

require __DIR__ . '/../bootstrap.php';

/**
 * records the publications instead of sending them to a hub
 */
final class SpyBroadcaster implements Broadcaster
{
    /**
     * @var list<array{topics: array<string>|string, data: mixed, options: array<string, mixed>, template: ?string}>
     */
    public array $sent = [];

    /**
     * @param ?int $failAt publication number (from 1) that throws, as an unreachable hub would
     */
    public function __construct(
        private ?int $failAt = null,
    ) {
    }

    public function broadcast(array|string $topics, array|object|string $data, array $options = [], ?string $template = null): string
    {
        if (\count($this->sent) + 1 === $this->failAt) {
            $this->failAt = null; // the next one (the "failed" line) goes through
            throw new RuntimeException('hub down');
        }

        $this->sent[] = compact('topics', 'data', 'options', 'template');

        return '';
    }
}

/**
 * @return list<array{progress: ?int, line: string, params: array<string, int|string>, level: string}>
 */
function run(float $slowChance, ?JobDemoProgress $progress = null): array
{
    $spy = new SpyBroadcaster();
    new JobDemoHandler($spy, $progress ?? new JobDemoProgress(new MemoryStorage()), pauseMs: 0, slowChance: $slowChance)(new RunJobDemo('job-demo/abc'));

    foreach ($spy->sent as $sent) {
        Assert::same('job-demo/abc', $sent['topics']);
        Assert::same(['private' => true], $sent['options'], "the visitor's own job only");
        Assert::same(JobDemoHandler::Template, $sent['template']);
    }

    return array_column($spy->sent, 'data');
}

test('from 0 to 100 %, never backwards, success at the end', function (): void {
    $steps = run(slowChance: 0);
    $progress = array_values(array_filter(array_column($steps, 'progress'), static fn (?int $p): bool => null !== $p));

    Assert::same(0, $progress[0]);
    Assert::same(100, end($progress));
    $sorted = $progress;
    sort($sorted);
    Assert::same($sorted, $progress);
    Assert::same(['home.jobDemo.done', 'success'], [end($steps)['line'], end($steps)['level']]);
    Assert::notContains('warning', array_column($steps, 'level'));
});

test('a slow source: a warning line that does not move the progress', function (): void {
    $warnings = array_values(array_filter(run(slowChance: 1), static fn (array $step): bool => 'warning' === $step['level']));

    Assert::count(1, $warnings);
    Assert::same(['home.jobDemo.slow', null], [$warnings[0]['line'], $warnings[0]['progress']]);
});

test('where the job stands is kept for a reload, until it ends', function (): void {
    $progress = new JobDemoProgress(new MemoryStorage());
    $steps = run(slowChance: 0, progress: $progress);

    Assert::null($progress->running('job-demo/abc'), 'finished: nothing to follow');
    $last = $progress->load('job-demo/abc');
    Assert::type(JobDemoState::class, $last);
    Assert::same([100, true], [$last->progress, $last->ended]);
    Assert::same(array_column($steps, 'line'), array_column($last->lines, 'line'));
    Assert::same([true], array_values(array_unique(array_slice(array_column($steps, 'ended'), -1))));
    Assert::notContains(true, array_slice(array_column($steps, 'ended'), 0, -1), 'only the last step ends it');
});

test('a step that fails: the console ends on a red line, after the lines already shown', function (): void {
    $progress = new JobDemoProgress(new MemoryStorage());
    $spy = new SpyBroadcaster(failAt: 4);
    $handler = new JobDemoHandler($spy, $progress, pauseMs: 0, slowChance: 0);

    Assert::exception(fn () => $handler(new RunJobDemo('job-demo/abc')), RuntimeException::class, 'hub down');

    $last = end($spy->sent)['data'];
    Assert::same(['home.jobDemo.failed', 'error', true], [$last['line'], $last['level'], $last['ended']]);
    $state = $progress->load('job-demo/abc');
    Assert::true($state?->ended);
    // the 4th step was saved before its publication failed: kept, then the red line
    Assert::same(
        ['home.jobDemo.picked', 'home.jobDemo.fetching', 'home.jobDemo.fetched', 'home.jobDemo.fetched', 'home.jobDemo.failed'],
        array_column($state->lines, 'line'),
    );
});

test('the stream renders translated, with the progress only when it moves', function (): void {
    $container = TestContainer::create(TestContainer::database(), new Request(new UrlScript('https://localhost/')));
    $latte = $container->getByType(LatteFactory::class)->create();

    $moving = $latte->renderToString(JobDemoHandler::Template, [
        'progress' => 42,
        'line' => 'home.jobDemo.fetched',
        'params' => ['n' => 2, 'count' => 3, 'ms' => 120],
        'level' => 'success',
        'ended' => false,
    ]);
    Assert::contains('target="job-demo-progress"', $moving);
    Assert::notContains('data-job-end', $moving);
    Assert::contains('--value:42', $moving);
    Assert::contains('Source 2/3 fetched in 120 ms', $moving);
    Assert::contains('class="text-success"', $moving);

    $still = $latte->renderToString(JobDemoHandler::Template, [
        'progress' => null,
        'line' => 'home.jobDemo.slow',
        'params' => ['n' => 2],
        'level' => 'warning',
        'ended' => false,
    ]);
    Assert::notContains('job-demo-progress', $still);
    Assert::contains('data-prefix="!"', $still);

    $failed = $latte->renderToString(JobDemoHandler::Template, [
        'progress' => null,
        'line' => 'home.jobDemo.failed',
        'params' => [],
        'level' => 'error',
        'ended' => true,
    ]);
    Assert::contains('data-job-end', $failed);
    Assert::contains('class="text-error"', $failed);
    Assert::contains('data-prefix="✗"', $failed);
});
