<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Environment;
use Contao\NewsletterModel;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

class CoreDispatcher implements DispatcherInterface
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly NewsletterRenderer $renderer,
        private readonly SynchronousMailer $mailer,
        private readonly RequestStack $requestStack,
        private readonly array $sendConfig,
    ) {
    }

    public function dispatch(Issue $issue, \Closure $batch): void
    {
        $this->framework->initialize();
        $this->renderer->reset();

        $newsletter = NewsletterModel::findById($issue->id)?->row() ?? throw new \RuntimeException("Newsletter ID $issue->id does not exist");
        $context = $this->renderer->createContext($newsletter);

        // Contao caches host, base URL and so on. In the web cron they belong to the
        // visitor's request, afterwards they must not stay those of the newsletter.
        Environment::reset();

        try {
            $this->send($issue, $context, $batch);
        } finally {
            Environment::reset();
        }
    }

    private function send(Issue $issue, RenderContext $context, \Closure $batch): void
    {
        $this->renderer->inFrontendScope($context, function () use ($issue, $batch): void {
            $request = $this->requestStack->getCurrentRequest();
            $request->setSession(new Session(new MockArraySessionStorage()));

            $sender = $this->framework->createInstance(CoreNewsletterSender::class);
            $sender->prepare($issue->id, $this->sendConfig['synchronous'] ? $this->mailer : null);

            $batch(function (array $recipient) use ($sender): string {
                $this->mailer->pullTransportError();

                if ($sender->sendOne($recipient)) {
                    return self::SENT;
                }

                return $this->mailer->pullTransportError() ? self::ERROR : self::REJECTED;
            });
        });
    }
}
