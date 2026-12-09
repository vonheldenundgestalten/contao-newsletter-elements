<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * One cron run: pick one due issue, lock it, send one batch.
 *
 * The send log guarantees that nobody gets an issue twice. An address is logged
 * before the mail goes out, so a killed process may lose a mail, never double it.
 */
class ScheduledSendRunner
{
    public function __construct(
        private readonly SendStorageInterface $storage,
        private readonly DispatcherInterface $dispatcher,
        private readonly AlertInterface $alert,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock,
        private readonly array $sendConfig,
    ) {
    }

    /**
     * @param bool $web Called by the web cron: small batch and limited time
     */
    public function run(int $now, bool $web = false): RunResult
    {
        $started = $this->seconds();
        $this->storage->purgeLog($now - 86400 * $this->sendConfig['log_retention_days']);

        $issue = $this->storage->findDueIssue($now);

        if (null === $issue) {
            return new RunResult(RunResult::NOTHING);
        }

        if (!$this->storage->acquireLock($issue->id, $now)) {
            return new RunResult(RunResult::LOCKED, $issue->id);
        }

        try {
            return $issue->testOnly ? $this->sendTest($issue) : $this->sendBatch($issue, $now, $web, $web ? $started + $this->webTimeBudget() : null);
        } catch (\Throwable $exception) {
            return $this->fail($issue, $exception->getMessage());
        }
    }

    /**
     * Sends to the test list of the channel. Nothing is logged or marked as sent.
     */
    private function sendTest(Issue $issue): RunResult
    {
        if (!$issue->testRecipients) {
            return $this->fail($issue, 'The channel has no test recipients');
        }

        $sent = $failed = 0;

        $this->dispatcher->dispatch($issue, static function (\Closure $send) use ($issue, &$sent, &$failed): void {
            foreach ($issue->testRecipients as $email) {
                DispatcherInterface::SENT === $send(['email' => $email]) ? ++$sent : ++$failed;
            }
        });

        if ($failed) {
            return $this->fail($issue, "$failed test mail(s) rejected by the transport, see the system log", $sent, $failed);
        }

        $this->storage->markDryRun($issue->id);

        return new RunResult(RunResult::DRY_RUN, $issue->id, $sent);
    }

    /**
     * @param float|null $deadline Do not start a mail that would probably end after it
     */
    private function sendBatch(Issue $issue, int $now, bool $web, float|null $deadline): RunResult
    {
        $recipients = $this->storage->nextRecipients($issue, $this->sendConfig[$web ? 'web_batch_size' : 'batch_size']);
        $total = $this->storage->countDone($issue->id) + $this->storage->countRemaining($issue);

        if (0 === $total) {
            return $this->fail($issue, 'The channel has no active recipients');
        }

        // One failing address is tolerated also in small batches
        $allowed = max(1, intdiv(\count($recipients) * $this->sendConfig['failure_threshold'], 100));
        $rejected = $errors = [];
        $sent = 0;
        $cancelled = false;

        if ($recipients) {
            $this->dispatcher->dispatch($issue, function (\Closure $send) use ($issue, $recipients, $total, $allowed, $now, $deadline, &$rejected, &$errors, &$sent, &$cancelled): void {
                $slowest = 0.0;

                foreach ($recipients as $index => $recipient) {
                    // At least one mail per run, or a slow preparation would stall the issue
                    if (null !== $deadline && $index > 0 && $this->seconds() + $slowest > $deadline) {
                        return;
                    }

                    $email = (string) $recipient['email'];

                    if (!$this->storage->progress($issue->id, $this->storage->countDone($issue->id), $total, max($now, time()))) {
                        $cancelled = true;

                        return;
                    }

                    if (!$this->storage->claim($issue->id, $email, $now)) {
                        continue;
                    }

                    if ($this->sendConfig['skip_inactive_members'] && $this->isInactiveMember($recipient, $now)) {
                        $this->logger->info(\sprintf('Newsletter %s: skipped %s as the member is not active', $issue->id, $email));
                        continue;
                    }

                    $this->storage->markStarted($issue->id, $now);

                    $before = $this->seconds();

                    try {
                        $result = $send($recipient);
                    } catch (\Throwable $exception) {
                        $this->storage->unclaim($issue->id, [$email]);

                        throw $exception;
                    }

                    $slowest = max($slowest, $this->seconds() - $before);

                    match ($result) {
                        DispatcherInterface::SENT => ++$sent,
                        DispatcherInterface::REJECTED => $rejected[] = $email,
                        default => $errors[] = $email,
                    };

                    // At once, so that a killed request cannot leave it marked as sent
                    if (DispatcherInterface::ERROR === $result) {
                        $this->storage->unclaim($issue->id, [$email]);
                    }

                    if (\count($rejected) + \count($errors) > $allowed) {
                        return;
                    }
                }
            });
        }

        $failed = \count($rejected) + \count($errors);
        $abort = $failed > $allowed || ($errors && 0 === $sent);

        // Errors are not logged and tried again later. If nothing at all went through, the refused
        // addresses may be a problem of the server, too: keep them as they are
        if ($abort && 0 === $sent) {
            $this->storage->unclaim($issue->id, $rejected);
        } else {
            $this->storage->deactivate($rejected);
        }

        if ($abort) {
            return $this->fail($issue, \sprintf('%d mail(s) could not be sent, see the system log', $failed), $sent, $failed, $total);
        }

        $done = $this->storage->countDone($issue->id);

        if ($cancelled || !$this->storage->progress($issue->id, $done, $total, time())) {
            $this->storage->releaseLock($issue->id);

            return new RunResult(RunResult::CANCELLED, $issue->id, $sent, $failed);
        }

        if (0 === $this->storage->countRemaining($issue)) {
            $this->storage->markStarted($issue->id, $now);
            $this->storage->markSent($issue->id);

            return new RunResult(RunResult::SENT, $issue->id, $sent, $failed);
        }

        $this->storage->releaseLock($issue->id);

        return new RunResult(RunResult::PARTIAL, $issue->id, $sent, $failed);
    }

    private function fail(Issue $issue, string $error, int $sent = 0, int $failed = 0, int $total = 0): RunResult
    {
        $done = $this->storage->countDone($issue->id);
        $total = $total ?: $done + $this->storage->countRemaining($issue);

        $this->storage->progress($issue->id, $done, $total, time());
        $this->storage->markFailed($issue->id, $error);
        $this->logger->error(\sprintf('Scheduled send of newsletter %d failed: %s', $issue->id, $error));

        try {
            $this->alert->failed($issue, $done, $total, $error);
        } catch (\Throwable $exception) {
            $this->logger->critical('The alert mail about the failed newsletter could not be sent: '.$exception->getMessage());
        }

        return new RunResult(RunResult::FAILED, $issue->id, $sent, $failed);
    }

    /**
     * Well below max_execution_time, which also covers the rest of the request.
     */
    private function webTimeBudget(): int
    {
        $budget = $this->sendConfig['web_time_budget'];
        $limit = (int) \ini_get('max_execution_time');

        return $limit > 0 ? min($budget, max(1, intdiv($limit, 2))) : $budget;
    }

    private function seconds(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }

    /**
     * Same rule as in Contao\Newsletter::send().
     */
    private function isInactiveMember(array $recipient, int $time): bool
    {
        // "id" is the member ID, NULL if there is no member with this address
        return null !== ($recipient['id'] ?? null)
            && (!empty($recipient['disable'])
                || (!empty($recipient['start']) && $recipient['start'] > $time)
                || (!empty($recipient['stop']) && $recipient['stop'] <= $time));
    }
}
