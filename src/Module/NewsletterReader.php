<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Module;

use Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag;
use Contao\Input;
use Contao\ModuleNewsletterReader;
use Contao\NewsletterModel;
use Contao\StringUtil;
use Contao\System;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;

/**
 * Core reader that shows the elements of an issue instead of the content field.
 * No recipient data: tokens show their fallback.
 *
 * Core only shows sent issues. An unsent one is shown with the signed, expiring
 * link of a test mail or preview, and never otherwise.
 */
class NewsletterReader extends ModuleNewsletterReader
{
    protected function compile()
    {
        if ($draft = $this->findSignedDraft()) {
            $this->showDraft($draft);

            return;
        }

        parent::compile();

        $newsletter = NewsletterModel::findSentByParentAndIdOrAlias(Input::get('auto_item'), StringUtil::deserialize($this->nl_channels, true));

        if (null !== $newsletter && $this->hasElementContent($newsletter)) {
            $this->Template->content = $this->renderElements($newsletter);
        }
    }

    private function findSignedDraft(): NewsletterModel|null
    {
        $container = System::getContainer();
        $request = $container->get('request_stack')->getCurrentRequest();

        if (!$request || !$request->query->has('_hash') || !$container->get('uri_signer')->checkRequest($request)) {
            return null;
        }

        $newsletter = NewsletterModel::findByIdOrAlias(Input::get('auto_item'));

        if (
            null === $newsletter
            || $newsletter->sent
            || !\in_array((int) $newsletter->pid, array_map('intval', StringUtil::deserialize($this->nl_channels, true)), true)
            || !$this->hasElementContent($newsletter)
        ) {
            return null;
        }

        return $newsletter;
    }

    private function showDraft(NewsletterModel $newsletter): void
    {
        global $objPage;

        // Never cache or index a draft
        $objPage->cache = 0;
        $objPage->clientCache = 0;
        $objPage->noSearch = 1;

        $responseContext = System::getContainer()->get('contao.routing.response_context_accessor')->getResponseContext();

        if ($responseContext?->has(HtmlHeadBag::class)) {
            $htmlHeadBag = $responseContext->get(HtmlHeadBag::class);
            $htmlHeadBag->setTitle((string) $newsletter->subject);
            $htmlHeadBag->setMetaRobots('noindex,nofollow');
        }

        $this->Template->subject = $newsletter->subject;
        $this->Template->content = $this->renderElements($newsletter);
    }

    private function hasElementContent(NewsletterModel $newsletter): bool
    {
        return !$newsletter->sendText && System::getContainer()->get(NewsletterRenderer::class)->hasElements((int) $newsletter->id);
    }

    private function renderElements(NewsletterModel $newsletter): string
    {
        return '<div style="max-width:640px;margin:0 auto">'.System::getContainer()->get(NewsletterRenderer::class)->renderBody($newsletter->row()).'</div>';
    }
}
