<?php

declare(strict_types=1);

namespace App\Presentation\Home;

use App\Presentation\Accessory\Localized;
use Nette;
use Nette\Application\Application;
use Raneomik\NetteMercure\BroadcasterInterface;
use Raneomik\NetteMercure\Core\Publish\Latte\TurboStreamAction;
use Raneomik\NetteMercure\Core\Subscribe\AuthorizationInterface;
use Raneomik\NettePWA\Push\Notification;
use Raneomik\NettePWA\Push\PushSender;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;
use Raneomik\NetteRateLimiter\Exception\TooManyRequestsException;
use Tracy\Debugger;

final class HomePresenter extends Nette\Application\UI\Presenter
{
    use Localized;

	public function __construct(
	    private readonly BroadcasterInterface $broadcaster,
	    private readonly AuthorizationInterface $authorization,
	    private readonly PushSender $push,
	    private readonly Application $application,
	) {
    }

    /**
     * native notification demo (nette-pwa): each visitor gets a topic of their own, kept in the session,
     * so the demo only ever notifies the browser that asked (no notification sent to strangers)
     */
    private const string PushDemoSection = 'home.pushDemo';

    /**
     * seconds: the time to switch to another tab or app, the page cannot be clicked once in the background
     */
    private const int PushDemoDelay = 5;

    public function renderDefault(): void
    {
        $this->template->pushDemoTopic = $this->pushDemoTopic();
    }

    /**
     * sends a native notification to the visitor's own subscriptions; the topic comes from the session, never from the request.
     * "later": sent PushDemoDelay seconds after the response, to try it with the page in the background
     */
    #[RateLimit(name: 'push-demo', onExceeded: 'rateLimitExceeded')]
    public function handleNotifyMe(bool $later = false): void
    {
        $topic = $this->pushDemoTopic();
        $notification = fn (string $locale): Notification => new Notification(
            $this->translate('home.pushTitle', locale: $locale),
            $this->translate('home.pushBody', locale: $locale),
            $this->link('//default'),
            tag: 'push-demo',
            always: true, // shown even with this page in front: it is the demo (games leave it to Mercure)
        );

        $finishRequest = match (true) {
            \function_exists('frankenphp_finish_request') => frankenphp_finish_request(...),
            \function_exists('fastcgi_finish_request') => fastcgi_finish_request(...),
            default => null, // nothing to end the response early with: sent right away
        };

        if ($later && null !== $finishRequest) {
            // after the response is sent (Application::onShutdown follows Response::send()): the visitor does not wait.
            // Holds this worker for the delay, bounded by the push-demo rate limit; a queue would free it (Messenger).
            $this->application->onShutdown[] = function () use ($finishRequest, $topic, $notification): void {
                $this->getSession()->close(); // no session lock held during the sleep
                $finishRequest();
                sleep(self::PushDemoDelay);
                $this->sendPushDemo($topic, $notification);
            };
        } else {
            $this->sendPushDemo($topic, $notification);
        }

        if ($this->isAjax()) {
            $this->sendPayload();
        }

        $this->redirect('this');
    }

    /**
     * @param \Closure(string): Notification $notification
     */
    private function sendPushDemo(string $topic, \Closure $notification): void
    {
        try {
            foreach ($this->push->send($topic, $notification) as $failure) {
                Debugger::log("Web push failed: {$failure->getReason()}", Debugger::WARNING);
            }
        } catch (\Throwable $e) {
            Debugger::log($e, Debugger::EXCEPTION); // the demo button must not break the page
        }
    }

    private function pushDemoTopic(): string
    {
        $section = $this->getSession(self::PushDemoSection);
        $id = $section->get('id');
        if (! \is_string($id)) {
            $id = bin2hex(random_bytes(16));
            $section->set('id', $id);
        }

        return 'push-demo/' . $id;
    }

    protected function startup(): void
    {
        parent::startup();

        $this->authorization->setCookie(['test-topic']);
    }

    public function actionDefault(): void
    {
        $request = $this->getHttpRequest();
        if ($request->getUrl()->getPath() !== $request->getUrl()->getBasePath()) {
            return;
        }

        $this->getHttpResponse()->addHeader('Vary', 'Accept-Language, Cookie');

        $preferred = $this->preferredLocale();
        if (null === $request->getHeader('Referer')
            && $preferred !== $this->translator->getLocale()
        ) {
            $this->redirect('this', [
                'locale' => $preferred,
            ]);
        }
    }

    #[RateLimit(name: 'dispatch', onExceeded: 'rateLimitExceeded')]
    #[RateLimit(name: 'dispatch-all', onExceeded: 'rateLimitExceeded')]
	public function handleDispatch(string $type = 'plain'): void
	{
        if ('turbo' === $type) {
            $this->broadcaster->broadcast(
                topics: ['turbo-test-topic'],
                data: 'home.helloTurbo',
                options: [
                    'template' => 'test.stream.latte',
                    'target' => 'toast-container',
                    'action' => TurboStreamAction::Append,
                ],
            );

            return;
        }

        $this->broadcaster->broadcast(
            topics: ['test-topic'],
            data: 'home.hello',
            template: 'test.latte',
        );
    }

    public function rateLimitExceeded(TooManyRequestsException $exception): void
    {
        $this->flashMessage(
            $this->translate('app.error.429.text', [
                'count' => $exception->getRetryAfter(),
            ]),
            'error',
        );

        if ($this->isAjax()) {
            $this->redrawControl('toasts');
            $this->sendTemplate();   // only the invalidated snippets
        }

        $this->redirect('this');
    }
}
