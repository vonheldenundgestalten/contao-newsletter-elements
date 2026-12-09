<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\ScheduledSend;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\Database;
use Contao\Database\Result;
use Contao\Email;
use Contao\FilesModel;
use Contao\Newsletter;
use Contao\StringUtil;
use Contao\System;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Makes the protected send methods of core usable outside of the back end, so the
 * scheduled send produces the same mails as the manual one. The preparation is the
 * part of Newsletter::send() before the recipient loop.
 *
 * Needs a request with a session on the request stack.
 */
class CoreNewsletterSender extends Newsletter
{
    private Result $newsletter;

    private array $attachments = [];

    private string $text = '';

    private string $html = '';

    private MailerInterface|null $mailer = null;

    public function prepare(int $id, MailerInterface|null $mailer = null): void
    {
        $this->mailer = $mailer;
        $this->attachments = [];

        $newsletter = Database::getInstance()
            ->prepare('SELECT n.*, c.template AS channelTemplate, c.sender AS channelSender, c.senderName as channelSenderName, c.mailerTransport AS channelMailerTransport FROM tl_newsletter n LEFT JOIN tl_newsletter_channel c ON n.pid=c.id WHERE n.id=?')
            ->limit(1)
            ->execute($id)
        ;

        if ($newsletter->numRows < 1) {
            throw new \RuntimeException("Newsletter ID $id does not exist");
        }

        $newsletter->template = $newsletter->template ?: $newsletter->channelTemplate;
        $newsletter->sender = $newsletter->sender ?: $newsletter->channelSender;
        $newsletter->senderName = $newsletter->senderName ?: $newsletter->channelSenderName;

        if (!$newsletter->sender) {
            throw new \RuntimeException('No sender address given. Please check the newsletter channel settings.');
        }

        $container = System::getContainer();

        if ($newsletter->addFile && ($files = StringUtil::deserialize($newsletter->files, true))) {
            foreach (FilesModel::findMultipleByUuids($files) ?? [] as $file) {
                if (is_file($container->getParameter('kernel.project_dir').'/'.$file->path)) {
                    $this->attachments[] = $file->path;
                }
            }
        }

        $parser = $container->get('contao.insert_tag.parser');
        $html = (string) $newsletter->content;

        // Contao 6 sanitizes the content before sending, Contao 5 does not
        if (version_compare(ContaoCoreBundle::getVersion(), '6.0', '>=')) {
            $html = $container->get('contao.html_sanitizer')->sanitize($html);
        }

        $this->html = $this->convertRelativeUrls($parser->replaceInline($html));
        $this->text = $parser->replaceInline((string) $newsletter->text);
        $this->newsletter = $newsletter;
    }

    /**
     * @param array<string, mixed> $recipient
     */
    public function sendOne(array $recipient): bool
    {
        $session = System::getContainer()->get('request_stack')->getCurrentRequest()->getSession();
        $session->set('rejected_recipients', []);

        $email = $this->generateEmailObject($this->newsletter, $this->attachments);
        $this->sendNewsletter($email, $this->newsletter, $recipient, $this->text, $this->html);

        // Core catches transport errors and only remembers the address
        return !$session->get('rejected_recipients', []);
    }

    protected function generateEmailObject(Result $objNewsletter, $arrAttachments): Email
    {
        $email = parent::generateEmailObject($objNewsletter, $arrAttachments);

        if (null !== $this->mailer) {
            $mailer = $this->mailer;

            \Closure::bind(function () use ($mailer): void {
                $this->objMailer = $mailer;
            }, $email, Email::class)();
        }

        return $email;
    }
}
