<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\ScheduledSend;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\TestCase;
use VHUG\NewsletterElementsBundle\ScheduledSend\DbalSendStorage;

/**
 * Selection and locking on a real MySQL or MariaDB database. Set
 * TEST_DATABASE_URL=mysql://user:password@127.0.0.1:3306/empty_database
 * to run it. The tables of that database are dropped!
 */
class DbalSendStorageTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private Connection $db;

    protected function setUp(): void
    {
        if (!$url = getenv('TEST_DATABASE_URL')) {
            $this->markTestSkipped('TEST_DATABASE_URL is not set');
        }

        $this->db = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql']))->parse($url));

        foreach (['tl_newsletter', 'tl_newsletter_channel', 'tl_newsletter_recipients', 'tl_member', 'tl_newsletter_send_log'] as $table) {
            $this->db->executeStatement("DROP TABLE IF EXISTS $table");
        }

        $this->db->executeStatement("CREATE TABLE tl_newsletter (id INT PRIMARY KEY, pid INT, subject VARCHAR(255), sent INT DEFAULT 0, date VARCHAR(10) DEFAULT '', sendAt VARCHAR(10) DEFAULT '', sendApproved INT DEFAULT 0, sendTestOnly INT DEFAULT 0, sendState VARCHAR(16) DEFAULT 'idle', sendLock INT DEFAULT 0, sendDone INT DEFAULT 0, sendTotal INT DEFAULT 0, sendError VARCHAR(255) DEFAULT '')");
        $this->db->executeStatement('CREATE TABLE tl_newsletter_channel (id INT PRIMARY KEY, title VARCHAR(255), nl_testRecipients VARCHAR(255))');
        $this->db->executeStatement('CREATE TABLE tl_newsletter_recipients (id INT AUTO_INCREMENT PRIMARY KEY, pid INT, email VARCHAR(255), active INT)');
        $this->db->executeStatement('CREATE TABLE tl_member (id INT PRIMARY KEY, email VARCHAR(255), disable INT)');
        $this->db->executeStatement('CREATE TABLE tl_newsletter_send_log (id INT AUTO_INCREMENT PRIMARY KEY, pid INT, recipient VARCHAR(255), tstamp INT, UNIQUE KEY (pid, recipient))');
        $this->db->insert('tl_newsletter_channel', ['id' => 1, 'title' => 'C', 'nl_testRecipients' => 'a@x.test, b@x.test']);
    }

    public function testSelectsOnlyApprovedDueAndUnsentIssues(): void
    {
        $storage = new DbalSendStorage($this->db);

        $this->issue(1, ['sendApproved' => 0]);
        $this->issue(2, ['sendAt' => (string) (self::NOW + 60)]);
        $this->issue(3, ['sent' => 1]);
        $this->issue(4, ['sendState' => 'failed']);
        $this->issue(5, ['sendState' => 'dryrun']);
        $this->issue(6, ['sendAt' => '']);

        $this->assertNull($storage->findDueIssue(self::NOW));

        $this->issue(7, ['sendAt' => (string) (self::NOW - 10)]);
        $this->issue(8, ['sendAt' => (string) (self::NOW - 20)]);

        $issue = $storage->findDueIssue(self::NOW);

        $this->assertSame(8, $issue->id, 'The oldest first');
        $this->assertSame(['a@x.test', 'b@x.test'], $issue->testRecipients);
    }

    public function testOnlyOneRunGetsTheLock(): void
    {
        $storage = new DbalSendStorage($this->db);
        $this->issue(1);

        $this->assertTrue($storage->acquireLock(1, self::NOW));
        $this->assertFalse($storage->acquireLock(1, self::NOW));
        $this->assertNull($storage->findDueIssue(self::NOW + 60));

        // Resumes although the issue is marked as sent after the first batch
        $storage->markStarted(1, self::NOW);
        $this->assertTrue($storage->acquireLock(1, self::NOW + 601), 'A stale lock is taken over');

        $storage->releaseLock(1);
        $this->assertTrue($storage->acquireLock(1, self::NOW + 602));
    }

    public function testKeepsTheSendLog(): void
    {
        $storage = new DbalSendStorage($this->db);
        $this->issue(1);

        foreach ([['a@x.test', 1], ['b@x.test', 1], ['c@x.test', 0]] as [$email, $active]) {
            $this->db->insert('tl_newsletter_recipients', ['pid' => 1, 'email' => $email, 'active' => $active]);
        }

        $issue = $storage->findDueIssue(self::NOW);

        $this->assertSame(2, $storage->countRemaining($issue));
        $this->assertTrue($storage->claim(1, 'a@x.test', self::NOW));
        $this->assertFalse($storage->claim(1, 'a@x.test', self::NOW));
        $this->assertSame(['b@x.test'], array_column($storage->nextRecipients($issue, 50), 'email'));

        $storage->unclaim(1, ['a@x.test']);
        $this->assertSame(0, $storage->countDone(1));
    }

    public function testProgressReportsACancelledSend(): void
    {
        $storage = new DbalSendStorage($this->db);
        $this->issue(1);
        $storage->acquireLock(1, self::NOW);

        $this->assertTrue($storage->progress(1, 1, 2, self::NOW));
        $this->assertTrue($storage->progress(1, 1, 2, self::NOW), 'Also when nothing changes');

        $this->db->update('tl_newsletter', ['sendApproved' => 0], ['id' => 1]);
        $this->assertFalse($storage->progress(1, 1, 2, self::NOW));
    }

    private function issue(int $id, array $data = []): void
    {
        $this->db->insert('tl_newsletter', [...['id' => $id, 'pid' => 1, 'subject' => "S$id", 'sendApproved' => 1, 'sendAt' => (string) (self::NOW - 1)], ...$data]);
    }
}
