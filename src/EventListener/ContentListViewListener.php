<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;

/**
 * The element list of an issue shows the fields of the issue in its header.
 */
class ContentListViewListener
{
    #[AsCallback(table: 'tl_content', target: 'config.onload')]
    public function __invoke(DataContainer|null $dc = null): void
    {
        if ('tl_newsletter' !== ($GLOBALS['TL_DCA']['tl_content']['config']['ptable'] ?? null)) {
            return;
        }

        $GLOBALS['TL_DCA']['tl_content']['list']['sorting']['headerFields'] = ['subject', 'preheader'];
    }
}
