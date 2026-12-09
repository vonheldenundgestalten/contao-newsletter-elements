<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\ScheduledSend;

use VHUG\NewsletterElementsBundle\ScheduledSend\Issue;
use VHUG\NewsletterElementsBundle\ScheduledSend\SendStorageInterface;

class InMemoryStorage implements SendStorageInterface
{
    public Issue|null $issue;

    public string $state = 'idle';

    public string $error = '';

    public int $lock = 0;

    public bool $approved = true;

    public bool $sent = false;

    /** @var array<string, array<string, mixed>> */
    public array $recipients = [];

    /** @var array<string, int> */
    public array $log = [];

    /** @var list<string> */
    public array $deactivated = [];

    public function __construct(array $emails, bool $testOnly = false, array $testRecipients = [])
    {
        $this->issue = new Issue(1, 'Subject', 1, 'Channel', $testOnly, $testRecipients);

        foreach ($emails as $email) {
            $this->recipients[$email] = ['email' => $email, 'id' => null];
        }
    }

    public function findDueIssue(int $now): Issue|null
    {
        $locked = $this->lock && $this->lock >= $now - self::LOCK_TIMEOUT;

        return $this->approved && !$locked && \in_array($this->state, ['idle', 'sending'], true) ? $this->issue : null;
    }

    public function acquireLock(int $id, int $now): bool
    {
        if (!$this->findDueIssue($now)) {
            return false;
        }

        [$this->state, $this->lock] = ['sending', $now];

        return true;
    }

    public function releaseLock(int $id): void
    {
        $this->lock = 0;
    }

    public function nextRecipients(Issue $issue, int $limit): array
    {
        return \array_slice(array_values(array_diff_key($this->recipients, $this->log)), 0, $limit);
    }

    public function countRemaining(Issue $issue): int
    {
        return \count(array_diff_key($this->recipients, $this->log));
    }

    public function countDone(int $id): int
    {
        return \count($this->log);
    }

    public function claim(int $id, string $email, int $now): bool
    {
        if (isset($this->log[$email])) {
            return false;
        }

        $this->log[$email] = $now;

        return true;
    }

    public function unclaim(int $id, array $emails): void
    {
        $this->log = array_diff_key($this->log, array_flip($emails));
    }

    public function progress(int $id, int $done, int $total, int $now): bool
    {
        return 'sending' === $this->state && $this->approved;
    }

    public function markStarted(int $id, int $now): void
    {
        $this->sent = true;
    }

    public function deactivate(array $emails): void
    {
        $this->deactivated = [...$this->deactivated, ...$emails];
        $this->recipients = array_diff_key($this->recipients, array_flip($emails));
    }

    public function markSent(int $id): void
    {
        [$this->state, $this->lock] = ['sent', 0];
    }

    public function markDryRun(int $id): void
    {
        [$this->state, $this->lock] = ['dryrun', 0];
    }

    public function markFailed(int $id, string $error): void
    {
        [$this->state, $this->lock, $this->error] = ['failed', 0, $error];
    }

    public function purgeLog(int $before): void
    {
    }
}
