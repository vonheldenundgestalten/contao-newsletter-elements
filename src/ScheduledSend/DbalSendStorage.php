<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class DbalSendStorage implements SendStorageInterface
{
    private const DUE = "n.sendApproved=1 AND n.sendAt!='' AND CAST(n.sendAt AS UNSIGNED)<=:now AND (n.sendState='sending' OR (n.sendState='idle' AND n.sent=0))";

    private const NOT_LOGGED = 'r.pid=:channel AND r.active=1 AND NOT EXISTS (SELECT 1 FROM tl_newsletter_send_log l WHERE l.pid=:id AND l.recipient=r.email)';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function findDueIssue(int $now): Issue|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT n.id, n.subject, n.pid, n.sendTestOnly, c.title AS channelTitle, c.nl_testRecipients
                FROM tl_newsletter n JOIN tl_newsletter_channel c ON c.id=n.pid
                WHERE '.self::DUE.' AND (n.sendLock=0 OR n.sendLock<:stale)
                ORDER BY CAST(n.sendAt AS UNSIGNED), n.id LIMIT 1',
            ['now' => $now, 'stale' => $now - self::LOCK_TIMEOUT],
        );

        if (!$row) {
            return null;
        }

        return new Issue(
            (int) $row['id'],
            (string) $row['subject'],
            (int) $row['pid'],
            (string) $row['channelTitle'],
            (bool) $row['sendTestOnly'],
            array_values(array_filter(array_map('trim', StringUtil::trimsplit(',', (string) $row['nl_testRecipients'])))),
        );
    }

    public function acquireLock(int $id, int $now): bool
    {
        return 1 === (int) $this->connection->executeStatement(
            "UPDATE tl_newsletter n SET n.sendState='sending', n.sendLock=:now, n.sendError=''
                WHERE n.id=:id AND ".self::DUE.' AND (n.sendLock=0 OR n.sendLock<:stale)',
            ['id' => $id, 'now' => $now, 'stale' => $now - self::LOCK_TIMEOUT],
        );
    }

    public function releaseLock(int $id): void
    {
        $this->connection->update('tl_newsletter', ['sendLock' => 0], ['id' => $id]);
    }

    public function nextRecipients(Issue $issue, int $limit): array
    {
        // The same token data as the core back end send
        return $this->connection->fetchAllAssociative(
            'SELECT *, r.id AS recipient, r.email FROM tl_newsletter_recipients r
                LEFT JOIN tl_member m ON r.email=m.email
                WHERE '.self::NOT_LOGGED.' ORDER BY r.email LIMIT '.max(1, $limit),
            ['channel' => $issue->channelId, 'id' => $issue->id],
        );
    }

    public function countRemaining(Issue $issue): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT r.email) FROM tl_newsletter_recipients r WHERE '.self::NOT_LOGGED,
            ['channel' => $issue->channelId, 'id' => $issue->id],
        );
    }

    public function countDone(int $id): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_newsletter_send_log WHERE pid=?', [$id]);
    }

    public function claim(int $id, string $email, int $now): bool
    {
        try {
            $this->connection->insert('tl_newsletter_send_log', ['pid' => $id, 'recipient' => $email, 'tstamp' => $now]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function unclaim(int $id, array $emails): void
    {
        foreach ($emails as $email) {
            $this->connection->delete('tl_newsletter_send_log', ['pid' => $id, 'recipient' => $email]);
        }
    }

    public function progress(int $id, int $done, int $total, int $now): bool
    {
        $this->connection->executeStatement(
            "UPDATE tl_newsletter SET sendDone=?, sendTotal=?, sendLock=? WHERE id=? AND sendState='sending' AND sendApproved=1",
            [$done, $total, $now, $id],
        );

        // Do not rely on the affected rows: nothing changes within the same second
        return (bool) $this->connection->fetchOne("SELECT 1 FROM tl_newsletter WHERE id=? AND sendState='sending' AND sendApproved=1", [$id]);
    }

    public function markStarted(int $id, int $now): void
    {
        $this->connection->executeStatement('UPDATE tl_newsletter SET sent=1, date=? WHERE id=? AND sent=0', [$now, $id]);
    }

    public function deactivate(array $emails): void
    {
        foreach ($emails as $email) {
            $this->connection->update('tl_newsletter_recipients', ['active' => 0], ['email' => $email]);
        }
    }

    public function markSent(int $id): void
    {
        $this->connection->update('tl_newsletter', ['sendState' => 'sent', 'sendLock' => 0], ['id' => $id]);
    }

    public function markDryRun(int $id): void
    {
        $this->connection->update('tl_newsletter', ['sendState' => 'dryrun', 'sendLock' => 0], ['id' => $id]);
    }

    public function markFailed(int $id, string $error): void
    {
        $this->connection->update('tl_newsletter', ['sendState' => 'failed', 'sendLock' => 0, 'sendError' => mb_substr($error, 0, 255)], ['id' => $id]);
    }

    public function purgeLog(int $before): void
    {
        $this->connection->executeStatement(
            "DELETE FROM tl_newsletter_send_log WHERE tstamp<? AND pid IN (SELECT id FROM tl_newsletter WHERE sendState='sent')",
            [$before],
        );
    }
}
