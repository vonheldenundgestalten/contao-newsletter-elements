<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

#[AsContentElement(type: 'nl_text_image', category: 'newsletter', template: 'newsletter_element/nl_text_image')]
class TextImageElement extends AbstractNewsletterElement
{
    public function __construct(private readonly MailImageFactory $images)
    {
    }

    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        return [
            'headline' => $this->headline($model),
            'text' => (string) $model->text,
            'image' => $this->images->fromContentModel($model, $this->images->defaultSize('newsletter_textimage', '_newsletter_half'), 252, $context),
            'position' => 'right' === $model->nl_imagePosition ? 'right' : 'left',
        ];
    }
}
