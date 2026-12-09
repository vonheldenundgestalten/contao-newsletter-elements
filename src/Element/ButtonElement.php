<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

#[AsContentElement(type: 'nl_button', category: 'newsletter', template: 'newsletter_element/nl_button')]
class ButtonElement extends AbstractNewsletterElement
{
    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        $url = (string) $model->url;

        if ('' === $url) {
            return null;
        }

        return [
            // Insert tags like {{link_url::1}} are resolved later, for the whole body
            'url' => $context->absoluteUrl($url),
            'label' => $model->linkTitle ?: $url,
            'style' => 'secondary' === $model->nl_buttonStyle ? 'secondary' : 'primary',
            'align' => 'center' === $model->nl_align ? 'center' : 'left',
            'note' => (string) $model->nl_buttonNote,
        ];
    }
}
