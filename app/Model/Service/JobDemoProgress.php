<?php

declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Value\JobDemoState;
use Nette\Caching\Cache;
use Nette\Caching\Storage;

/**
 * Where the job demo stands, per visitor topic: written by JobDemoHandler (consumer) at each step, read by the home
 * page to resume the modal after a reload. In the app's cache, shared by the web workers and the consumer
 * (same container, same var/temp).
 */
final readonly class JobDemoProgress
{
    /**
     * after the last step: a job that stopped moving (consumer killed) is forgotten, so is a finished one
     */
    private const string Ttl = '30 seconds';

    private Cache $cache;

    public function __construct(Storage $storage)
    {
        $this->cache = new Cache($storage, 'job-demo');
    }

    public function save(string $topic, JobDemoState $state): void
    {
        $this->cache->save($topic, $state, [
            Cache::Expire => self::Ttl,
        ]);
    }

    /**
     * the last job on this topic, ended or not; null when none or forgotten (Ttl)
     */
    public function load(string $topic): ?JobDemoState
    {
        $state = $this->cache->load($topic);

        return $state instanceof JobDemoState ? $state : null;
    }

    /**
     * the job still running on this topic, null when none (never run, finished, failed or abandoned)
     */
    public function running(string $topic): ?JobDemoState
    {
        $state = $this->load($topic);

        return $state instanceof JobDemoState && ! $state->ended ? $state : null;
    }
}
