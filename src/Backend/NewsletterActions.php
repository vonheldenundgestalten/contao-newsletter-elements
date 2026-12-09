<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Backend;

use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\DataContainer;
use Contao\Message;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use VHUG\NewsletterElementsBundle\Rendering\MailLinter;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;

/**
 * The "key" actions of the newsletter back end module.
 */
class NewsletterActions
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        #[Autowire(service: 'contao.csrf.token_manager')]
        private readonly CsrfTokenManagerInterface $tokenManager,
        private readonly TranslatorInterface $translator,
        private readonly NewsletterRenderer $renderer,
        private readonly MailLinter $linter,
        private readonly string $contaoCsrfTokenName,
    ) {
    }

    /**
     * The complete mail of an element newsletter, as HTML or with &part=text.
     */
    public function preview(DataContainer $dc): string
    {
        $newsletter = $this->getRecord($dc);

        if (!$this->renderer->hasElements((int) $newsletter['id'])) {
            $this->framework->getAdapter(Message::class)->addInfo($this->trans('nlPreviewClassic'));
            $this->back($newsletter);
        }

        $channel = $this->connection->fetchAssociative('SELECT template FROM tl_newsletter_channel WHERE id=?', [$newsletter['pid']]);
        $newsletter['template'] = $newsletter['template'] ?: ($channel['template'] ?? '');
        $this->renderer->reset();

        if ('text' === $this->requestStack->getCurrentRequest()->query->get('part')) {
            throw new ResponseException(new Response($this->renderer->renderText($newsletter), 200, ['Content-Type' => 'text/plain; charset=UTF-8']));
        }

        $html = $this->renderer->renderHtml($newsletter);
        $warnings = $this->linter->check($html);

        if ($warnings) {
            $box = '<div style="background:#fff3cd;color:#000;padding:8px 16px;font:14px/20px sans-serif"><strong>'
                .htmlspecialchars($this->trans('nlWarnings')).'</strong><br>'
                .implode('<br>', array_map('htmlspecialchars', $warnings)).'</div>';
            $html = preg_replace_callback('/<body[^>]*>/', static fn (array $match): string => $match[0].$box, $html, 1);
        }

        throw new ResponseException(new Response($html));
    }

    /**
     * Resume a failed send. Recipients in the send log are not mailed again.
     */
    public function continueSend(DataContainer $dc): void
    {
        $newsletter = $this->getRecord($dc);
        $this->checkToken();

        $changed = $this->connection->executeStatement(
            "UPDATE tl_newsletter SET sendState='sending', sendApproved=1, sendLock=0, sendError='' WHERE id=? AND sendState='failed'",
            [$newsletter['id']],
        );

        $this->framework->getAdapter(Message::class)->addInfo($this->trans($changed ? 'nlContinued' : 'nlNothingToDo'));
        $this->back($newsletter);
    }

    /**
     * Removes the approval. A partly sent issue becomes "failed", so it can be continued.
     */
    public function cancelSend(DataContainer $dc): void
    {
        $newsletter = $this->getRecord($dc);
        $this->checkToken();

        $changed = $this->connection->executeStatement(
            "UPDATE tl_newsletter SET sendApproved=0, sendLock=0,
                sendState=IF(sendState='sending', IF(sendDone>0, 'failed', 'idle'), sendState),
                sendError=IF(sendState='failed' AND sendError='', ?, sendError)
                WHERE id=? AND sendApproved=1",
            [$this->trans('nlCancelledPartly'), $newsletter['id']],
        );

        $this->framework->getAdapter(Message::class)->addInfo($this->trans($changed ? 'nlCancelled' : 'nlNothingToDo'));
        $this->back($newsletter);
    }

    /**
     * @return array<string, mixed>
     */
    private function getRecord(DataContainer $dc): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_newsletter WHERE id=?', [$dc->id]);

        if (!$row || !$this->security->isGranted(ContaoCorePermissions::DC_PREFIX.'tl_newsletter', new ReadAction('tl_newsletter', $row))) {
            throw new AccessDeniedException('Not enough permissions for newsletter ID '.$dc->id);
        }

        return $row;
    }

    private function checkToken(): void
    {
        $token = (string) $this->requestStack->getCurrentRequest()->query->get('rt');

        if (!$this->tokenManager->isTokenValid(new CsrfToken($this->contaoCsrfTokenName, $token))) {
            throw new AccessDeniedException('Invalid request token');
        }
    }

    private function back(array $newsletter): never
    {
        $request = $this->requestStack->getCurrentRequest();

        throw new RedirectResponseException($request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo().'?do=newsletter&table=tl_newsletter&id='.$newsletter['pid']);
    }

    private function trans(string $key): string
    {
        return $this->translator->trans('MSC.'.$key, [], 'contao_default');
    }
}
