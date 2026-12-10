<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

#[AsContentElement(type: 'nl_image', category: 'newsletter', template: 'newsletter_element/nl_image')]
class ImageElement extends AbstractNewsletterElement
{
    public function __construct(private readonly MailImageFactory $images)
    {
    }

    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        $full = 'full' === $model->nl_imageWidth;
        $image = $this->images->fromContentModel($model, $this->images->defaultSize('newsletter_image', $full ? '_newsletter_full' : '_newsletter_content'), $full ? 600 : 536, $context);

        if (null === $image) {
            return null;
        }

        return [
            'headline' => $this->headline($model),
            'image' => $image,
            'full_width' => $full,
        ];
    }
}
