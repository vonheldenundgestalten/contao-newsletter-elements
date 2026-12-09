<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Rendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VHUG\NewsletterElementsBundle\Rendering\HtmlToText;

class HtmlToTextTest extends TestCase
{
    #[DataProvider('htmlProvider')]
    public function testConvertsHtml(string $html, string $expected): void
    {
        $this->assertSame($expected, (new HtmlToText())->convert($html));
    }

    public static function htmlProvider(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'paragraphs with umlauts' => ['<h2>Grüße</h2><p>Eins</p><p>Zwei&nbsp;drei</p>', "Grüße\n\nEins\n\nZwei drei"];
        yield 'list' => ['<ul><li>a</li><li><strong>b</strong></li></ul>', "- a\n- b"];
        yield 'link' => ['<p><a href="https://example.com/x">Read</a></p>', 'Read: https://example.com/x'];
        yield 'link with url as text' => ['<a href="https://example.com">https://example.com</a>', 'https://example.com'];
        yield 'mail link' => ['<a href="mailto:a@example.com">a@example.com</a>', 'a@example.com'];
        yield 'image' => ['<img src="x.png" alt="A cat"><img src="y.png" alt="">', '[A cat]'];
        yield 'layout table' => ['<table><tr><td><a href="https://example.com">Go</a></td></tr></table>', 'Go: https://example.com'];
        yield 'skipped part' => ['<table data-text-skip><tr><td>&nbsp;</td></tr></table><p>x</p>', 'x'];
        yield 'conditional comments' => ['<!--[if mso]><table><tr><td><![endif]--><p>x</p>', 'x'];
    }
}
