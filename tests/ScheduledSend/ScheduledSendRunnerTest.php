<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\ScheduledSend;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use VHUG\NewsletterElementsBundle\ScheduledSend\AlertInterface;
use VHUG\NewsletterElementsBundle\ScheduledSend\DispatcherInterface;
use VHUG\NewsletterElementsBundle\ScheduledSend\Issue;
use VHUG\NewsletterElementsBundle\ScheduledSend\RunResult;
use VHUG\NewsletterElementsBundle\ScheduledSend\ScheduledSendRunner;

class ScheduledSendRunnerTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /** @var list<string> */
    private array $mails = [];

    /** @var array<string, string> Result per address, "sent" if not set */
    private array $results = [];

    /** @var list<string> */
    private array $alerts = [];

    private \Closure|null $beforeSend = null;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('@'.self::NOW);
    }

    public function testSendsInBatchesAndOnlyOnce(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test', 'c@x.test']);

        $this->assertSame(RunResult::PARTIAL, $this->run_($storage)->status);
        $this->assertTrue($storage->sent);
        $this->assertSame(0, $storage->lock);
        $this->assertSame(RunResult::SENT, $this->run_($storage)->status);
        $this->assertSame(RunResult::NOTHING, $this->run_($storage)->status);
        $this->assertSame(['a@x.test', 'b@x.test', 'c@x.test'], $this->mails);
    }

    public function testTheWebCronSendsSmallerBatches(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test', 'c@x.test']);

        $this->assertSame(RunResult::PARTIAL, $this->run_($storage, web: true)->status);
        $this->assertSame(['a@x.test'], $this->mails);
        $this->assertSame(0, $storage->lock);
        $this->assertSame(RunResult::SENT, $this->run_($storage)->status, 'The command line continues');
        $this->assertSame(['a@x.test', 'b@x.test', 'c@x.test'], $this->mails);
    }

    public function testTheWebCronStaysWithinItsTimeBudget(): void
    {
        $emails = ['a@x.test', 'b@x.test', 'c@x.test', 'd@x.test'];
        $storage = new InMemoryStorage($emails);
        $this->beforeSend = fn () => $this->clock->sleep(4);

        // 4 s per mail: a third one would end after 10 s
        $this->assertSame(RunResult::PARTIAL, $this->run_($storage, ['web_batch_size' => 50], true)->status);
        $this->assertSame(['a@x.test', 'b@x.test'], $this->mails);
        $this->assertSame(0, $storage->lock);
        $this->assertSame(RunResult::SENT, $this->run_($storage, ['web_batch_size' => 50], true)->status);
        $this->assertSame($emails, $this->mails);
    }

    public function testASlowMailerStillSendsOneMailPerWebRun(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $this->beforeSend = fn () => $this->clock->sleep(60);

        $this->assertSame(RunResult::PARTIAL, $this->run_($storage, ['web_batch_size' => 50], true)->status);
        $this->assertSame(['a@x.test'], $this->mails);
    }

    public function testDoesNothingWithoutApproval(): void
    {
        $storage = new InMemoryStorage(['a@x.test']);
        $storage->approved = false;

        $this->assertSame(RunResult::NOTHING, $this->run_($storage)->status);
        $this->assertSame([], $this->mails);
    }

    public function testRespectsTheLockUntilItIsStale(): void
    {
        $storage = new InMemoryStorage(['a@x.test']);
        [$storage->state, $storage->lock] = ['sending', self::NOW - 60];

        $this->assertSame(RunResult::NOTHING, $this->run_($storage)->status);

        $storage->lock = self::NOW - 601;

        $this->assertSame(RunResult::SENT, $this->run_($storage)->status);
    }

    public function testSkipsAddressesThatAreAlreadyLogged(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $storage->log['a@x.test'] = 1;

        $this->run_($storage);

        $this->assertSame(['b@x.test'], $this->mails);
    }

    public function testSkipsInactiveMembersUnlessDisabled(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $storage->recipients['a@x.test'] = ['email' => 'a@x.test', 'id' => 7, 'disable' => 1];

        $this->assertSame(RunResult::SENT, $this->run_($storage)->status);
        $this->assertSame(['b@x.test'], $this->mails);

        $this->mails = [];
        $storage = new InMemoryStorage(['a@x.test']);
        $storage->recipients['a@x.test'] = ['email' => 'a@x.test', 'id' => 7, 'disable' => 1];
        $this->run_($storage, ['skip_inactive_members' => false]);

        $this->assertSame(['a@x.test'], $this->mails);
    }

    public function testABrokenTransportStopsTheSendAndKeepsTheRecipients(): void
    {
        $emails = ['a@x.test', 'b@x.test', 'c@x.test', 'd@x.test'];
        $storage = new InMemoryStorage($emails);
        $this->results = array_fill_keys($emails, DispatcherInterface::ERROR);

        $this->assertSame(RunResult::FAILED, $this->run_($storage, ['batch_size' => 50])->status);
        $this->assertSame('failed', $storage->state);
        $this->assertSame(['a@x.test', 'b@x.test'], $this->mails, 'Stops after the threshold');
        $this->assertSame([], $storage->log);
        $this->assertSame([], $storage->deactivated);
        $this->assertCount(1, $this->alerts);

        // No automatic retry
        $this->assertSame(RunResult::NOTHING, $this->run_($storage)->status);

        // "Continue send"
        [$storage->state, $this->results, $this->mails] = ['sending', [], []];
        $this->assertSame(RunResult::SENT, $this->run_($storage, ['batch_size' => 50])->status);
        $this->assertSame($emails, $this->mails);
    }

    public function testARejectedAddressIsDeactivated(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $this->results['b@x.test'] = DispatcherInterface::REJECTED;

        $this->assertSame(RunResult::SENT, $this->run_($storage)->status);
        $this->assertSame(['b@x.test'], $storage->deactivated);
        $this->assertSame([], $this->alerts);
    }

    public function testASingleRejectedAddressInTheLastBatchDoesNotFail(): void
    {
        $storage = new InMemoryStorage(['a@x.test']);
        $this->results['a@x.test'] = DispatcherInterface::REJECTED;

        $this->assertSame(RunResult::SENT, $this->run_($storage)->status);
        $this->assertSame(['a@x.test'], $storage->deactivated);
    }

    public function testAnExceptionMarksTheIssueAsFailed(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $this->beforeSend = static fn () => throw new \RuntimeException('Boom');

        $this->assertSame(RunResult::FAILED, $this->run_($storage)->status);
        $this->assertSame('Boom', $storage->error);
        $this->assertSame([], $storage->log);
        $this->assertSame(['Boom'], $this->alerts);
    }

    public function testStopsWhenTheSendIsCancelled(): void
    {
        $storage = new InMemoryStorage(['a@x.test', 'b@x.test']);
        $this->beforeSend = static fn () => $storage->approved = false;

        $this->assertSame(RunResult::CANCELLED, $this->run_($storage)->status);
        $this->assertCount(1, $this->mails);
    }

    public function testFailsWithoutRecipients(): void
    {
        $this->assertSame(RunResult::FAILED, $this->run_(new InMemoryStorage([]))->status);
    }

    public function testADryRunOnlyMailsTheTestList(): void
    {
        $storage = new InMemoryStorage(['a@x.test'], true, ['t@x.test']);

        $this->assertSame(RunResult::DRY_RUN, $this->run_($storage)->status);
        $this->assertSame(['t@x.test'], $this->mails);
        $this->assertSame([], $storage->log);
        $this->assertFalse($storage->sent);
        $this->assertSame(RunResult::NOTHING, $this->run_($storage)->status);
    }

    private function run_(InMemoryStorage $storage, array $config = [], bool $web = false): RunResult
    {
        $dispatcher = $this->createStub(DispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            function (Issue $issue, \Closure $batch): void {
                $batch(function (array $recipient): string {
                    $this->beforeSend?->__invoke();
                    $this->mails[] = $recipient['email'];

                    return $this->results[$recipient['email']] ?? DispatcherInterface::SENT;
                });
            },
        );

        $alert = $this->createStub(AlertInterface::class);
        $alert->method('failed')->willReturnCallback(
            function (Issue $issue, int $done, int $total, string $error): void {
                $this->alerts[] = $error;
            },
        );

        $config += ['batch_size' => 2, 'web_batch_size' => 1, 'web_time_budget' => 10, 'failure_threshold' => 5, 'skip_inactive_members' => true, 'log_retention_days' => 30];

        return (new ScheduledSendRunner($storage, $dispatcher, $alert, new NullLogger(), $this->clock, $config))->run(self::NOW, $web);
    }
}
