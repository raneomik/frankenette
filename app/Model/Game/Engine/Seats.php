<?php

declare(strict_types=1);

namespace App\Model\Game\Engine;

final readonly class Seats
{
    public function __construct(
        public int $min,
        public int $max,
    ) {
    }
}
