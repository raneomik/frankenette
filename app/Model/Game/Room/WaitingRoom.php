<?php

namespace App\Model\Game\Room;

readonly class WaitingRoom
{
    public function __construct(
        public string $id,
        public string $lonelyPlayer,
        public string $userId,
    ) {
    }
}
