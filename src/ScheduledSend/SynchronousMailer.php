<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Contao\CoreBundle\Mailer\AvailableTransports;
use Contao\CoreBundle\Mailer\ContaoMailer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Contao queues mails in the messenger by default. For the scheduled send they go
 * straight to the transport, so that a broken SMTP server stops the send. The
 * transport of the channel (X-Transport header) is applied as usual.
 */
class SynchronousMailer implements MailerInterface
{
    private readonly MailerInterface $mailer;

    private bool $transportError = false;

    public function __construct(
        TransportInterface $transports,
        #[Autowire(service: 'contao.mailer.available_transports')]
        AvailableTransports $availableTransports,
        RequestStack $requestStack,
    ) {
        $this->mailer = new ContaoMailer(new Mailer($transports), $availableTransports, $requestStack);
    }

    /**
     * Whether a mail failed for another reason than its address since the last call.
     */
    public function pullTransportError(): bool
    {
        [$error, $this->transportError] = [$this->transportError, false];

        return $error;
    }

    public function send(RawMessage $message, Envelope|null $envelope = null): void
    {
        try {
            $this->mailer->send($message, $envelope);
        } catch (TransportExceptionInterface $exception) {
            // 550, 551 and 553 are the SMTP replies for an address that does not work
            $this->transportError = !\in_array($exception->getCode(), [550, 551, 553], true);

            throw $exception;
        }
    }
}
