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
// native notification demo: a topic of the visitor's own, and the signal that notifies only them
Assert::match('%A%data-pwa-push="push-demo/%h%"%A%', $html);
Assert::contains('do=notifyMe', $html);
Assert::contains('https://minigames.raneomik.fr/en"', $html); // minigames, a site of its own
Assert::notContains('home.', $html);
