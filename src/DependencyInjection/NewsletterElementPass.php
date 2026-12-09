<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use VHUG\NewsletterElementsBundle\Element\AbstractNewsletterElement;
use VHUG\NewsletterElementsBundle\Element\ElementRegistry;

/**
 * Collects every content element that extends AbstractNewsletterElement, also the
 * ones of the host project, so the renderer can find them by type.
 */
class NewsletterElementPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ElementRegistry::class)) {
            return;
        }

        $elements = [];

        foreach ($container->findTaggedServiceIds('contao.content_element') as $id => $tags) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);

            if (!is_a($class, AbstractNewsletterElement::class, true)) {
                continue;
            }

            foreach ($tags as $attributes) {
                $type = $attributes['type'] ?? Container::underscore(preg_replace('/Controller$/', '', substr(strrchr($class, '\\'), 1)));
                $elements[$type] = new Reference($id);
            }
        }

        $container->getDefinition(ElementRegistry::class)
            ->setArgument('$elements', ServiceLocatorTagPass::register($container, $elements))
            ->setArgument('$types', array_keys($elements))
        ;
    }
}
