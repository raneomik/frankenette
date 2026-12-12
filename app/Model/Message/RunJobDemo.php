<?php

declare(strict_types=1);

namespace App\Model\Message;

/**
 * async job demo (home page): run by the Messenger consumer, its progress published to the visitor's own topic
 */
final readonly class RunJobDemo
{
    public function __construct(
        public string $topic,
    ) {
    }
}
