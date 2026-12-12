<?php

declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Message\RunJobDemo;
use App\Model\Value\JobDemoState;
use Random\Randomizer;
use Raneomik\NetteMercure\Broadcaster;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Tracy\Debugger;

/**
 * Simulated job, run by the Messenger consumer (bin/console messenger:consume async): each step publishes, on the
 * visitor's topic, the progress (radial progress) and a line for the console of the modal (home page), and keeps
 * where the job stands (JobDemoProgress) for a page reloaded meanwhile
 */
// shortcut: explicit priority, contributte/messenger uses the null default of Symfony 8 as an array key (deprecated
// in PHP 8.5, an exception with Tracy strictMode); drop it once HandlerPass falls back to 0
#[AsMessageHandler(priority: 0)]
final readonly class JobDemoHandler
{
    public const string Template = __DIR__ . '/../../Presentation/Home/jobDemo.stream.latte';

    private const int Sources = 3;

    private const int Images = 4;

    /**
     * @param int $pauseMs before each step: the time to watch it happen
     * @param float $slowChance of a "slow source, retrying" warning line, between 0 and 1
     */
    public function __construct(
        private Broadcaster $broadcaster,
        private JobDemoProgress $progress,
        private int $pauseMs = 700,
        private float $slowChance = 0.5,
        private Randomizer $random = new Randomizer(),
    ) {
    }

    public function __invoke(RunJobDemo $job): void
    {
        try {
            $this->run($job, hrtime(as_number: true));
        } catch (\Throwable $e) {
            // the visitor's modal ends on a red line instead of waiting forever; the cause goes to the logs
            try {
                $this->step($job, $this->progress->load($job->topic) ?? new JobDemoState(), progress: null, line: 'failed', params: [], level: 'error', ended: true);
            } catch (\Throwable $publishError) {
                Debugger::log($publishError, Debugger::EXCEPTION);
            }

            throw $e;
        }
    }

    private function run(RunJobDemo $job, int $start): void
    {
        $state = $this->step($job, new JobDemoState(), 0, 'picked', [
            'pid' => getmypid() ?: '?', // false: unknown to the system, never in practice
        ]);

        $state = $this->step($job, $state, 5, 'fetching', [
            'count' => self::Sources,
        ]);
        for ($source = 1; self::Sources >= $source; ++$source) {
            if (2 === $source && $this->random->getFloat(0, 1) < $this->slowChance) {
                $state = $this->step($job, $state, progress: null, line: 'slow', params: [
                    'n' => $source,
                ], level: 'warning');
            }

            $state = $this->step($job, $state, 5 + 12 * $source, 'fetched', [
                'n' => $source,
                'count' => self::Sources,
                'ms' => $this->random->getInt(40, 400),
            ], 'success');
        }

        $state = $this->step($job, $state, 45, 'resizing', [
            'count' => self::Images,
        ]);
        for ($image = 1; self::Images >= $image; ++$image) {
            $state = $this->step($job, $state, 45 + 10 * $image, 'resized', [
                'n' => $image,
                'kb' => $this->random->getInt(30, 250),
            ], 'success');
        }

        $state = $this->step($job, $state, 90, 'report');

        $this->step($job, $state, 100, 'done', [
            'seconds' => number_format((hrtime(as_number: true) - $start) / 1e9, 1),
        ], 'success', ended: true);
    }

    /**
     * @param ?int $progress null: the progress does not move
     * @param array<string, int|string> $params of the translated line
     * @param 'info'|'success'|'warning'|'error' $level
     * @param bool $ended the last step: the page stops offering to follow the job
     */
    private function step(
        RunJobDemo $job,
        JobDemoState $state,
        ?int $progress,
        string $line,
        array $params = [],
        string $level = 'info',
        bool $ended = false,
    ): JobDemoState {
        usleep($this->pauseMs * 1000);

        $line = "home.jobDemo.{$line}";
        $state = $state->withStep($progress, $line, $params, $level, $ended);
        $this->progress->save($job->topic, $state);

        $this->broadcaster->broadcast($job->topic, [
            'progress' => $progress,
            'line' => $line,
            'params' => $params,
            'level' => $level,
            'ended' => $ended,
        ], [
            'private' => true,
        ], self::Template);

        return $state;
    }
}
