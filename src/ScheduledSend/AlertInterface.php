<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

interface AlertInterface
{
    public function failed(Issue $issue, int $done, int $total, string $error): void;
}
