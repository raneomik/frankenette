<?php

declare(strict_types=1);

namespace App\Model\Game\Room;

final readonly class Player
{
    public function __construct(
        public string $userId,
        public string $username,
        public int $joinedAt,
    ) {
    }
}
