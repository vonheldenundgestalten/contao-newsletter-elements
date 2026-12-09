<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Cron;

use Contao\CoreBundle\Cron\Cron;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use VHUG\NewsletterElementsBundle\ScheduledSend\ScheduledSendRunner;

/**
 * Runs with the Contao cron, from a crontab as well as from the web cron. In a web
 * request it sends a small batch within a time budget.
 * Run it by hand with: vendor/bin/contao-console contao:cron "VHUG\NewsletterElementsBundle\Cron\ScheduledSendCron" --force
 */
#[AsCronJob('*/5 * * * *')]
class ScheduledSendCron
{
    public function __construct(private readonly ScheduledSendRunner $runner)
    {
    }

    public function __invoke(string $scope): void
    {
        $this->runner->run(time(), Cron::SCOPE_WEB === $scope);
    }
}
