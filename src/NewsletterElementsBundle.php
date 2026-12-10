<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use VHUG\NewsletterElementsBundle\DependencyInjection\ImageSizesPass;
use VHUG\NewsletterElementsBundle\DependencyInjection\NewsletterElementPass;
use VHUG\NewsletterElementsBundle\Element\NewsListElement;

class NewsletterElementsBundle extends AbstractBundle
{
    protected string $extensionAlias = 'vhug_newsletter_elements';

    // Neutral defaults. Host projects override them in config/config.yaml
    private const THEME = [
        'font_family' => 'Helvetica, Arial, sans-serif',
        'page_background' => '#f2f2f2',
        'card_background' => '#ffffff',
        'heading_color' => '#111111',
        'text_color' => '#333333',
        'muted_color' => '#6b6b6b',
        'link_color' => '#1a4fa0',
        'line_color' => '#dddddd',
        'button_background' => '#1a4fa0',
        'button_color' => '#ffffff',
        'button_radius' => '4px',
    ];

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Before Contao's fragment pass, after the autoconfiguration
        $container->addCompilerPass(new NewsletterElementPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new ImageSizesPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $theme = $definition->rootNode()->children()->arrayNode('theme')->addDefaultsIfNotSet()->children();

        foreach (self::THEME as $name => $default) {
            $theme->scalarNode($name)->defaultValue($default)->end();
        }

        // Off by default, see Rendering\FontEmbedder
        $font = $theme->arrayNode('embed_fonts')->arrayPrototype()->children();
        $font->scalarNode('family')->isRequired()->end();
        $font->integerNode('weight')->defaultValue(400)->end();
        $font->scalarNode('file')->isRequired()->info('woff2 file, relative to the project directory')->end();

        $definition->rootNode()
            ->children()
                ->arrayNode('default_sizes')
                    ->info('Image size (name under contao.image.sizes) per element type, preselected in the element. Ignored if not defined')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('nl_image')->defaultValue('newsletter_image')->end()
                        ->scalarNode('nl_text_image')->defaultValue('newsletter_textimage')->end()
                        ->scalarNode('nl_news_list')->defaultValue('newsletter_textimage')->end()
                    ->end()
                ->end()
                ->arrayNode('tracking')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('campaign')->defaultNull()->info('mtm_campaign. {year} and {month} of the issue date are replaced. Defaults to the issue alias')->end()
                        ->scalarNode('content')->defaultValue('news')->info('mtm_content is this value plus the position of the news item, e.g. news-1')->end()
                    ->end()
                ->end()
                ->arrayNode('scheduled_send')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('batch_size')->min(1)->defaultValue(50)->info('Mails per run on the command line')->end()
                        ->integerNode('web_batch_size')->min(1)->defaultValue(10)->info('Mails per run of the web cron')->end()
                        ->integerNode('web_time_budget')->min(1)->defaultValue(10)->info('Seconds a web cron run may send, at most half of max_execution_time')->end()
                        ->integerNode('failure_threshold')->min(0)->max(100)->defaultValue(5)->info('Percent of a batch')->end()
                        ->scalarNode('alert_recipient')->defaultNull()->info('Defaults to the Contao administrator e-mail address')->end()
                        ->booleanNode('synchronous')->defaultTrue()->info('Send directly (not through the messenger queue), so that transport errors are noticed')->end()
                        ->booleanNode('skip_inactive_members')->defaultTrue()->info('Same rule as the core back end send')->end()
                        ->integerNode('log_retention_days')->min(1)->defaultValue(30)->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // Mail sizes are twice the display width. No webp/avif: Outlook cannot show them
        $formats = ['jpg' => ['jpg'], 'png' => ['png'], 'gif' => ['gif'], 'webp' => ['jpg'], 'avif' => ['jpg']];

        $size = static fn (int $width, array $more = []): array => [
            'width' => $width,
            'resize_mode' => 'proportional',
            'densities' => '1x',
            'formats' => $formats,
            ...$more,
        ];

        $builder->prependExtensionConfig('contao', [
            'image' => [
                'sizes' => [
                    'newsletter_full' => $size(1200),
                    'newsletter_content' => $size(1072),
                    'newsletter_half' => $size(520),
                    'newsletter_thumb' => $size(240, ['height' => 160, 'resize_mode' => 'crop']),
                ],
            ],
        ]);
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('vhug_newsletter_elements.theme', $config['theme'])
            ->set('vhug_newsletter_elements.scheduled_send', $config['scheduled_send'])
            ->set('vhug_newsletter_elements.tracking', $config['tracking'])
            ->set('vhug_newsletter_elements.default_sizes', $config['default_sizes'])
            // Filled by the ImageSizesPass
            ->set('vhug_newsletter_elements.image_sizes', [])
        ;

        $container->import('../config/services.yaml');

        if (isset($builder->getParameter('kernel.bundles')['ContaoNewsBundle'])) {
            $container->services()->set(NewsListElement::class)->autowire()->autoconfigure()
                ->arg('$tracking', '%vhug_newsletter_elements.tracking%')
            ;
        }
    }
}
