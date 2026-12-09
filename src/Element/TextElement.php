<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

#[AsContentElement(type: 'nl_text', category: 'newsletter', template: 'newsletter_element/nl_text')]
class TextElement extends AbstractNewsletterElement
{
    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        return [
            'headline' => $this->headline($model),
            'text' => (string) $model->text,
        ];
    }
}
