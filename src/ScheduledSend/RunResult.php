<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

final class RunResult
{
    public const NOTHING = 'nothing';
    public const LOCKED = 'locked';
    public const PARTIAL = 'partial';
    public const SENT = 'sent';
    public const DRY_RUN = 'dryrun';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    public function __construct(
        public readonly string $status,
        public readonly int $issueId = 0,
        public readonly int $sent = 0,
        public readonly int $failed = 0,
    ) {
    }
}
