<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\EventListener;

use Contao\NewsletterBundle\Event\SendNewsletterEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;

/**
 * Replaces the mail of core with the rendered elements, for manual send, preview
 * and scheduled send. Issues without elements are not touched.
 */
#[AsEventListener]
class SendNewsletterListener
{
    public function __construct(private readonly NewsletterRenderer $renderer)
    {
    }

    public function __invoke(SendNewsletterEvent $event): void
    {
        $newsletter = $event->getNewsletterData();

        if (!$this->renderer->hasElements((int) ($newsletter['id'] ?? 0))) {
            return;
        }

        $recipient = [...$event->getRecipientData(), 'email' => $event->getRecipientAddress()];

        if ($event->isHtmlAllowed()) {
            $event->setHtml($this->renderer->renderHtml($newsletter, $recipient));
        }

        // A filled "text" field of the issue wins over the generated text
        if ('' === trim((string) ($newsletter['text'] ?? ''))) {
            $event->setText($this->renderer->renderText($newsletter, $recipient));
        }
    }
}
