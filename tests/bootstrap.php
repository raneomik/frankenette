<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

Tester\Environment::setup();
Tester\Environment::setupFunctions();

// rate limiter counters persist in files between runs (no APCu in CLI): start each run from zero
// test files run in parallel: an atomic rename lets one process take the directory, the others skip it
$rateLimiterDir = dirname(__DIR__, 2) . '/var/temp/tests/rate-limiter';
if (@rename($rateLimiterDir, $trash = $rateLimiterDir . '.' . getmypid())) {
    Nette\Utils\FileSystem::delete($trash);
}
