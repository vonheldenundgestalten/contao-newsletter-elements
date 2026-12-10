<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Rendering;

use PHPUnit\Framework\TestCase;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use VHUG\NewsletterElementsBundle\Rendering\HtmlToText;
use VHUG\NewsletterElementsBundle\Rendering\MailLinter;

/**
 * Renders the shipped templates with plain Twig. The Contao filters are replaced.
 */
class TemplatesTest extends TestCase
{
    private const THEME = [
        'font_family' => '"Open Sans", sans-serif',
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

    public function testElementsFollowTheMailRules(): void
    {
        $image = ['src' => 'https://example.com/a.png', 'width' => 252, 'height' => 100, 'alt' => 'Alt', 'caption' => '', 'link' => ''];
        $headline = ['text' => 'Title <x>', 'tag' => 'h2'];

        $body = $this->render('nl_text', ['headline' => $headline, 'text' => '<p><a href="https://example.com">x</a></p>'])
            .$this->render('nl_image', ['headline' => $headline, 'image' => $image, 'full_width' => false])
            .$this->render('nl_text_image', ['headline' => $headline, 'text' => '<p>t</p>', 'image' => $image, 'position' => 'right'])
            .$this->render('nl_button', ['url' => 'https://example.com', 'label' => 'Go', 'style' => 'primary', 'align' => 'left', 'note' => 'n'])
            .$this->render('nl_divider', ['line' => true, 'height' => 32])
            .$this->render('nl_news_list', ['headline' => $headline, 'read_more' => 'More', 'items' => [['headline' => 'N', 'teaser' => 'T', 'url' => 'https://example.com/n', 'image' => $image]]]);

        $frame = $this->twig()->render('mail_newsletter_elements.html.twig', [
            'body' => $body, 'title' => 'S', 'preheader' => 'P', 'charset' => 'UTF-8', 'locale' => 'de', 'theme' => self::THEME,
            'web_view_url' => 'https://example.com/w', 'unsubscribe_url' => 'https://example.com/u', 'footer' => "A\n<B>",
        ]);
        $css = $this->twig()->render('newsletter_element/_inline.css.twig', ['theme' => self::THEME]);
        $html = (new CssToInlineStyles())->convert($frame, $css);

        $this->assertSame([], (new MailLinter())->check($html));
        $this->assertStringNotContainsString('srcset', $html);
        $this->assertStringNotContainsString('loading=', $html);
        $this->assertStringContainsString('Title &lt;x&gt;', $html);
        $this->assertStringContainsString('A<br />', $frame);
        // Apple Mail must not turn bare domains into blue links
        $this->assertStringContainsString('.nl-card a:not([style])', $html);
        $this->assertStringContainsString('&lt;B&gt;', $html);
        // Conditional comments for Outlook survive the inliner
        $this->assertStringContainsString('<!--[if mso]></td><td width="276" valign="top"><![endif]-->', $html);
        // Theme values are not escaped in the inlined CSS
        $this->assertMatchesRegularExpression('/<a href="https:\/\/example.com" style="color: #1a4fa0;/', $html);

        $text = (new HtmlToText())->convert($body);
        $this->assertStringContainsString('Go: https://example.com', $text);
        $this->assertStringContainsString('More: https://example.com/n', $text);
    }

    private function render(string $element, array $context): string
    {
        return $this->twig()->render("newsletter_element/$element.html.twig", [...$context, 'theme' => self::THEME, 'locale' => 'de']);
    }

    private function twig(): Environment
    {
        $templates = \dirname(__DIR__, 2).'/contao/templates';
        $loader = new FilesystemLoader($templates);
        $loader->addPath($templates, 'Contao');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('sanitize_html', static fn (string $html): string => $html, ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('trans', static fn (string $id, array $parameters = [], string|null $domain = null, string|null $locale = null): string => $id));

        return $twig;
    }
}
