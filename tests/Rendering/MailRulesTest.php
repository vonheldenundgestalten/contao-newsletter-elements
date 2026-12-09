<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use VHUG\NewsletterElementsBundle\Element\NewsListElement;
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
            'https://example.com/a?b=1&utm_source=newsletter&utm_medium=email&utm_campaign=may-26#c',
            NewsListElement::addCampaign('https://example.com/a?b=1#c', 'may-26'),
        );
    }

    public function testLintsAMail(): void
    {
        $linter = new MailLinter();

        $this->assertSame([], $linter->check('<img src="https://example.com/a.png" alt="x"><a href="https://example.com">x</a>'));
        $this->assertCount(5, $linter->check('<script></script><img src="a.webp"><a href="/x">x</a>'));
    }
}
