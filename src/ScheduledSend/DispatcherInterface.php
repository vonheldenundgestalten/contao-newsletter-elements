<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

interface DispatcherInterface
{
    public const SENT = 'sent';

    /** The server refuses this address, it will never work */
    public const REJECTED = 'rejected';

    /** The mail could not be handed over (connection, login, temporary error) */
    public const ERROR = 'error';

    /**
     * Send one batch. The callback gets a function that sends to one recipient and
     * returns one of the constants above.
     *
     * @param \Closure(\Closure(array<string, mixed>): string): void $batch
     */
    public function dispatch(Issue $issue, \Closure $batch): void;
}
