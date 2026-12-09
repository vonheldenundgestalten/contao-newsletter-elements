<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\StringUtil;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Email;

class MailAlert implements AlertInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly SynchronousMailer $mailer,
        private readonly LoggerInterface $logger,
        private readonly array $sendConfig,
    ) {
    }

    public function failed(Issue $issue, int $done, int $total, string $error): void
    {
        $this->framework->initialize();

        [, $admin] = StringUtil::splitFriendlyEmail((string) $this->framework->getAdapter(Config::class)->get('adminEmail'));
        $recipient = $this->sendConfig['alert_recipient'] ?: $admin;

        if (!$recipient) {
            $this->logger->critical('No recipient for the newsletter alert: set vhug_newsletter_elements.scheduled_send.alert_recipient');

            return;
        }

        $this->mailer->send((new Email())
            ->from($admin ?: $recipient)
            ->to($recipient)
            ->subject('Newsletter send failed: '.$issue->subject)
            ->text(
                "The scheduled send of a newsletter has stopped and is not retried automatically.\n\n"
                ."Issue: $issue->subject (ID $issue->id)\n"
                ."Channel: $issue->channelTitle\n"
                ."Sent: $done of $total\n"
                ."Error: $error\n\n"
                ."Fix the cause, then use \"Continue send\" in the newsletter back end.\n",
            ));
    }
}
