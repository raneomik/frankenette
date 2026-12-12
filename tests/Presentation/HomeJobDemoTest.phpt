<?php

/**
 * TEST: async job demo, the page listens to a topic of the visitor's own and the signal queues the job for that topic
 */

declare(strict_types=1);

use App\Model\Message\RunJobDemo;
use App\Model\Service\JobDemoProgress;
use App\Model\Value\JobDemoState;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Tester\Assert;
use Tests\Support\TestClient;
use Tests\Support\TestContainer;

require __DIR__ . '/../bootstrap.php';

$visitor = new TestClient('home-visitor', 'Visitor');
$html = $visitor->request('default')->html();

Assert::match('%A%data-turbo-listen="job-demo/%h%"%A%', $html);
Assert::contains('do=runJobDemo', $html);
Assert::contains('data-job-demo-follow', $html); // reopens the modal, queues nothing
Assert::contains('Queued, waiting for a worker…', $html);
Assert::notContains('home.jobDemo', $html); // every string of the demo translated
preg_match('~data-turbo-listen="(job-demo/\w+)"~', $html, $topic);

$run = $visitor->request('default', ['do' => 'runJobDemo'], ajax: true);
Assert::null($run->exception);
$transport = $run->container?->getService('messenger.transport.async');
Assert::type(InMemoryTransport::class, $transport);
Assert::equal(
    [new RunJobDemo($topic[1])],
    array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $transport->getSent()),
);

// nothing running: the follow button hidden, no refetch once Mercure is connected (an extra request for nothing)
Assert::match('%A%<button type="button" class="btn btn-dash hidden" data-job-demo-follow>%A%', $html);
Assert::notContains('data-refetch-on-connect', $html);

// a reload while the job runs: the modal resumes where it stands, the follow button shown
$progress = TestContainer::create(TestContainer::database(), new Request(new UrlScript('https://localhost/')))->getByType(JobDemoProgress::class);
$running = new JobDemoState()
    ->withStep(0, 'home.jobDemo.picked', ['pid' => 7], 'info', false)
    ->withStep(17, 'home.jobDemo.fetched', ['n' => 1, 'count' => 3, 'ms' => 90], 'success', false);
$progress->save($topic[1], $running);

$resumed = $visitor->request('default')->html();
Assert::contains('Worker picked the message up (pid 7)', $resumed);
Assert::contains('Source 1/3 fetched in 90 ms', $resumed);
Assert::contains('--value:17', $resumed);
Assert::match('%A%<button type="button" class="btn btn-dash" data-job-demo-follow>%A%', $resumed);
Assert::same(3, substr_count($resumed, 'data-refetch-on-connect')); // follow button, progress, console

// finished (or failed): back to the initial modal, nothing to follow
$progress->save($topic[1], $running->withStep(100, 'home.jobDemo.done', ['seconds' => '9.1'], 'success', true));
$ended = $visitor->request('default')->html();
Assert::notContains('Done in', $ended);
Assert::match('%A%<button type="button" class="btn btn-dash hidden" data-job-demo-follow>%A%', $ended);
