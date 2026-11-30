<?php

namespace App\Model\Game\RockPaperScissors\Value;

use App\Model\Game\RockPaperScissors\Enum\Hand;

readonly class Rule
{
    public function __construct(
        public Hand $player,
        public Hand $opponent,
    ) {
    }

    public function isAWin(): bool
    {
        return $this->player->beats($this->opponent);
    }
}
