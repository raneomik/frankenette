<?php

declare(strict_types=1);

namespace App\Model\Value;

/**
 * where a job demo stands: what its modal shows (JobDemoProgress, JobDemoHandler)
 */
final readonly class JobDemoState
{
    /**
     * @param list<array{line: string, params: array<string, int|string>, level: string}> $lines of the console
     * @param bool $ended finished or failed: nothing more to follow
     */
    public function __construct(
        public int $progress = 0,
        public array $lines = [],
        public bool $ended = false,
    ) {
    }

    /**
     * @param ?int $progress null: unchanged
     * @param array<string, int|string> $params
     */
    public function withStep(?int $progress, string $line, array $params, string $level, bool $ended): self
    {
        return new self($progress ?? $this->progress, [...$this->lines, [
            'line' => $line,
            'params' => $params,
            'level' => $level,
        ]], $ended);
    }
}
