<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Collects the names of the configured image sizes, so that the elements can use
 * the sizes of the host project as their default.
 */
class ImageSizesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('contao.image.picture_factory')) {
            return;
        }

        foreach ($container->getDefinition('contao.image.picture_factory')->getMethodCalls() as [$method, $arguments]) {
            if ('setPredefinedSizes' === $method) {
                $container->setParameter('vhug_newsletter_elements.image_sizes', array_keys($arguments[0]));
            }
        }
    }
}
