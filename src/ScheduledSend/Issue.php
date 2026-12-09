<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

final class Issue
{
    /**
     * @param list<string> $testRecipients
     */
    public function __construct(
        public readonly int $id,
        public readonly string $subject,
        public readonly int $channelId,
        public readonly string $channelTitle,
        public readonly bool $testOnly = false,
        public readonly array $testRecipients = [],
    ) {
    }
}
