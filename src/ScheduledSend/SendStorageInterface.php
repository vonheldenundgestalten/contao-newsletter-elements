<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

interface SendStorageInterface
{
    /** A lock older than this is considered stale (seconds) */
    public const LOCK_TIMEOUT = 600;

    /**
     * The oldest approved issue that is due and not locked.
     */
    public function findDueIssue(int $now): Issue|null;

    /**
     * Atomically lock the issue and set its state to "sending".
     */
    public function acquireLock(int $id, int $now): bool;

    public function releaseLock(int $id): void;

    /**
     * Active recipients that have no entry in the send log, with their token data.
     *
     * @return list<array<string, mixed>>
     */
    public function nextRecipients(Issue $issue, int $limit): array;

    /**
     * Number of active recipients without a log entry.
     */
    public function countRemaining(Issue $issue): int;

    public function countDone(int $id): int;

    /**
     * Log the recipient before sending. False if the entry already exists.
     */
    public function claim(int $id, string $email, int $now): bool;

    /**
     * @param list<string> $emails
     */
    public function unclaim(int $id, array $emails): void;

    /**
     * Store the progress and refresh the lock. False if the send was cancelled.
     */
    public function progress(int $id, int $done, int $total, int $now): bool;

    /**
     * Set the core "sent" flag and date, once.
     */
    public function markStarted(int $id, int $now): void;

    /**
     * @param list<string> $emails
     */
    public function deactivate(array $emails): void;

    public function markSent(int $id): void;

    public function markDryRun(int $id): void;

    public function markFailed(int $id, string $error): void;

    public function purgeLog(int $before): void;
}
