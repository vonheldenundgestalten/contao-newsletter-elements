<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Module;

use Contao\Input;
use Contao\ModuleNewsletterReader;
use Contao\NewsletterModel;
use Contao\StringUtil;
use Contao\System;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;

/**
 * Core reader that shows the elements of an issue instead of the content field.
 * No recipient data: tokens show their fallback.
 */
class NewsletterReader extends ModuleNewsletterReader
{
    protected function compile()
    {
        parent::compile();

        $newsletter = NewsletterModel::findSentByParentAndIdOrAlias(Input::get('auto_item'), StringUtil::deserialize($this->nl_channels, true));
        $renderer = System::getContainer()->get(NewsletterRenderer::class);

        if (null !== $newsletter && !$newsletter->sendText && $renderer->hasElements((int) $newsletter->id)) {
            $this->Template->content = $renderer->renderBody($newsletter->row());
        }
    }
}
