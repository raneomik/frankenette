<?php

declare(strict_types=1);

namespace Tests\Support;

use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;

final readonly class TestResult
{
    public function __construct(
        public ?Response $response,
        public ?\Throwable $exception,
        private string $html = '',
    ) {
    }

    public function html(): string
    {
        return $this->html;
    }

    /**
     * @return array<string, string>
     */
    public function snippets(): array
    {
        $payload = $this->response instanceof JsonResponse ? $this->response->getPayload() : null;

        return (array) ($payload->snippets ?? []);
    }

    public function redirectUrl(): ?string
    {
        return $this->response instanceof RedirectResponse ? $this->response->getUrl() : null;
    }
}
