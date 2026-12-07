<?php

/**
 * TEST: the home page renders the live demos and points to the games, every string translated
 */

declare(strict_types=1);

use Tester\Assert;
use Tests\Support\TestClient;

require __DIR__ . '/../bootstrap.php';

$html = new TestClient('home-visitor', 'Visitor')->request('default')->html();

Assert::contains('do=dispatch', $html);
Assert::contains('//minigames.raneomik.fr', $html);
Assert::notContains('home.', $html);
