<?php

declare(strict_types=1);

namespace App\Model\Service;

use Raneomik\NettePWA\Push\TopicAuthorizer;

/**
 * Which topics the visitor may listen to: Mercure subscriber JWT (SubscribePresenter) and Web Push
 * (nette-pwa). Anyone could otherwise ask for "*".
 */
final readonly class TopicAccess implements TopicAuthorizer
{
    /**
     * topics readable by every visitor
     */
    private const array PublicTopics = ['turbo-test-topic'];

    /**
     * native notification demo: one topic per visitor (HomePresenter), random and unguessable
     */
    private const string PushDemoTopic = '~^push-demo/[0-9a-f]{32}$~D';

    public function isAllowed(string $topic): bool
    {
        return \in_array($topic, self::PublicTopics, strict: true)
            || 1 === preg_match(self::PushDemoTopic, $topic);
    }
}
