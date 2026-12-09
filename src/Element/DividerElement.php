<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

#[AsContentElement(type: 'nl_divider', category: 'newsletter', template: 'newsletter_element/nl_divider')]
class DividerElement extends AbstractNewsletterElement
{
    private const SPACING = ['s' => 16, 'm' => 32, 'l' => 48];

    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        return [
            'line' => 'space' !== $model->nl_dividerMode,
            'height' => self::SPACING[$model->nl_spacing] ?? self::SPACING['m'],
        ];
    }
}
