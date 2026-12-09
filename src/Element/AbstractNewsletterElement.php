<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\StringUtil;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use VHUG\NewsletterElementsBundle\Rendering\NewsletterRenderer;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

/**
 * Base class for all newsletter elements, also for those of host projects.
 *
 * Register a subclass with #[AsContentElement(type: 'nl_x', category: 'newsletter',
 * template: 'newsletter_element/nl_x')], add a tl_content palette and a template.
 */
abstract class AbstractNewsletterElement extends AbstractContentElementController
{
    /**
     * Variables for the template. Return null to leave the element out.
     *
     * @return array<string, mixed>|null
     */
    abstract public function buildContext(ContentModel $model, RenderContext $context): array|null;

    public static function getSubscribedServices(): array
    {
        $services = parent::getSubscribedServices();
        $services[NewsletterRenderer::class] = NewsletterRenderer::class;

        return $services;
    }

    /**
     * Only used for the preview in the back end element list. Sending goes through
     * the NewsletterRenderer, which also works on the command line.
     */
    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        return new Response($this->container->get(NewsletterRenderer::class)->renderElementPreview($model));
    }

    /**
     * @return array{text: string, tag: string}
     */
    protected function headline(ContentModel $model): array
    {
        $headline = StringUtil::deserialize($model->headline, true);
        $tag = $headline['unit'] ?? 'h2';

        return [
            'text' => (string) ($headline['value'] ?? ''),
            'tag' => preg_match('/^h[1-6]$/', $tag) ? $tag : 'h2',
        ];
    }
}
