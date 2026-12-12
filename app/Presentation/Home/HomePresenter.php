<?php

declare(strict_types=1);

namespace App\Presentation\Home;

use App\Model\Message\RunJobDemo;
use App\Model\Service\JobDemoProgress;
use App\Presentation\Accessory\Localized;
use Nette;
use Nette\Application\Application;
use Raneomik\NetteMercure\Broadcaster;
use Raneomik\NetteMercure\Core\Publish\Latte\TurboStreamAction;
use Raneomik\NetteMercure\Core\Subscribe\Authorization;
use Raneomik\NettePWA\Push\Notification;
use Raneomik\NettePWA\Push\PushSender;
use Raneomik\NetteRateLimiter\Attribute\RateLimit;
use Raneomik\NetteRateLimiter\Exception\TooManyRequestsException;
use Raneomik\NetteRealtimeContracts\Locale\PerLocale;
use Symfony\Component\Messenger\MessageBusInterface;
use Tracy\Debugger;

final class HomePresenter extends Nette\Application\UI\Presenter
{
    use Localized;

	public function __construct(
	    private readonly Broadcaster $broadcaster,
	    private readonly Authorization $authorization,
	    private readonly PushSender $push,
	    private readonly Application $application,
	    private readonly MessageBusInterface $bus,
	    private readonly JobDemoProgress $jobDemoProgress,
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

    /**
     * async job demo (Messenger): like the push demo, a topic of the visitor's own, so only they watch their job
     */
    private const string JobDemoSection = 'home.jobDemo';

    public function renderDefault(): void
    {
        $this->template->pushDemoTopic = $this->pushDemoTopic();
        $this->template->jobDemoTopic = $this->jobDemoTopic();
        $this->template->jobDemo = $this->jobDemoProgress->running($this->template->jobDemoTopic); // a reload resumes it
    }

    /**
     * queues the simulated job: the consumer (bin/console messenger:consume async) runs it and publishes its steps to
     * the visitor's topic, already listened to by the page (subscribed before the job exists: nothing is missed)
     */
    #[RateLimit(name: 'job-demo', onExceeded: 'rateLimitExceeded')]
    public function handleRunJobDemo(): void
    {
        $this->bus->dispatch(new RunJobDemo($this->jobDemoTopic()));

        if ($this->isAjax()) {
            $this->sendPayload();
        }

        $this->redirect('this');
    }

    /**
     * sends a native notification to the visitor's own subscriptions; the topic comes from the session, never from the request.
     * "later": sent PushDemoDelay seconds after the response, to try it with the page in the background
     */
    #[RateLimit(name: 'push-demo', onExceeded: 'rateLimitExceeded')]
    public function handleNotifyMe(bool $later = false): void
    {
        $topic = $this->pushDemoTopic();
        // translated in each listener's locale: the translator is switched to it (nette-pwa)
        $notification = new PerLocale(fn (): Notification => new Notification(
            $this->translate('home.pushTitle'),
            $this->translate('home.pushBody'),
            $this->link('//default'),
            tag: 'push-demo',
            always: true, // shown even with this page in front: it is the demo (games leave it to Mercure)
        ));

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

    private function sendPushDemo(string $topic, PerLocale $notification): void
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
        return $this->visitorTopic(self::PushDemoSection, 'push-demo');
    }

    private function jobDemoTopic(): string
    {
        return $this->visitorTopic(self::JobDemoSection, 'job-demo');
    }

    /**
     * "<prefix>/<random id>": a topic of this visitor's own, kept in the session, never taken from the request
     */
    private function visitorTopic(string $section, string $prefix): string
    {
        $section = $this->getSession($section);
        $id = $section->get('id');
        if (! \is_string($id)) {
            $id = bin2hex(random_bytes(16));
            $section->set('id', $id);
        }

        return "{$prefix}/{$id}";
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
                    'target' => 'toast-container',
                    'action' => TurboStreamAction::Append,
                ],
                template: 'test.stream.latte',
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
