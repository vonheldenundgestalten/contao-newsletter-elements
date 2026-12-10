<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Rendering;

use Contao\CoreBundle\Image\Studio\Studio;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use VHUG\NewsletterElementsBundle\DependencyInjection\ImageSizesPass;
use VHUG\NewsletterElementsBundle\Element\NewsListElement;
use VHUG\NewsletterElementsBundle\Rendering\FontEmbedder;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;
use VHUG\NewsletterElementsBundle\Rendering\MailLinter;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

class MailRulesTest extends TestCase
{
    public function testMakesUrlsAbsolute(): void
    {
        $context = new RenderContext([], 'https://example.com', 'de');

        $this->assertSame('https://example.com/files/a.png', $context->absoluteUrl('files/a.png'));
        $this->assertSame('https://example.com/seite.html', $context->absoluteUrl('/seite.html'));
        $this->assertSame('https://cdn.example.com/a', $context->absoluteUrl('//cdn.example.com/a'));

        foreach (['https://other.test/', 'mailto:a@example.com', 'tel:+491', '#top', '{{link_url::1}}', '##link##', ''] as $url) {
            $this->assertSame($url, $context->absoluteUrl($url));
        }
    }

    public function testAppendsCampaignParametersBeforeTheFragment(): void
    {
        $this->assertSame(
            'https://example.com/a?b=1&mtm_campaign=may-26&mtm_source=newsletter&mtm_medium=email&mtm_content=news-2#c',
            NewsListElement::addCampaign('https://example.com/a?b=1#c', 'may-26', 'news-2'),
        );
    }

    public function testBuildsTheCampaignNameFromTheIssue(): void
    {
        $issue = ['alias' => 'may-26', 'date' => mktime(12, 0, 0, 5, 4, 2026)];

        $this->assertSame('may-26', NewsListElement::campaign(null, $issue));
        $this->assertSame('nl-2026-05', NewsListElement::campaign('nl-{year}-{month}', $issue));
    }

    public function testPrefersTheImageSizeOfTheHostProject(): void
    {
        $defaults = ['nl_image' => 'newsletter_image', 'nl_text_image' => 'newsletter_textimage'];
        $factory = new MailImageFactory($this->createStub(Studio::class), ['_newsletter_image'], $defaults);

        $this->assertSame('_newsletter_image', $factory->defaultSize('nl_image', '_newsletter_content'));
        $this->assertSame('_newsletter_half', $factory->defaultSize('nl_text_image', '_newsletter_half'));
        $this->assertNull($factory->configuredSize('nl_text_image'));
        $this->assertNull($factory->configuredSize('nl_text'));
        $this->assertTrue(MailImageFactory::isEmptySize(null));
        $this->assertTrue(MailImageFactory::isEmptySize(serialize(['', '', ''])));
        $this->assertFalse(MailImageFactory::isEmptySize(serialize(['', '', '_x'])));
    }

    public function testCollectsTheConfiguredImageSizes(): void
    {
        $container = new ContainerBuilder();
        $container->register('contao.image.picture_factory')->addMethodCall('setPredefinedSizes', [['_newsletter_image' => []]]);

        (new ImageSizesPass())->process($container);

        $this->assertSame(['_newsletter_image'], $container->getParameter('vhug_newsletter_elements.image_sizes'));
    }

    public function testEmbedsFontsOnlyWhenConfigured(): void
    {
        $html = '<html><head></head><body></body></html>';

        $this->assertSame($html, (new FontEmbedder([], __DIR__))->embed($html));

        $theme = ['embed_fonts' => [['family' => 'x', 'weight' => 700, 'file' => basename(__FILE__)]]];
        $result = (new FontEmbedder($theme, __DIR__))->embed($html);

        $this->assertStringContainsString("font-family:'x';font-weight:700", $result);
        $this->assertStringContainsString('data:font/woff2;base64,', $result);
    }

    public function testLintsAMail(): void
    {
        $linter = new MailLinter();

        $this->assertSame([], $linter->check('<img src="https://example.com/a.png" alt="x"><a href="https://example.com">x</a>'));
        $this->assertCount(5, $linter->check('<script></script><img src="a.webp"><a href="/x">x</a>'));
    }
}
