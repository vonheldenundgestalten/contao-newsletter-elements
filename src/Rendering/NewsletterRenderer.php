<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

use Contao\BackendTemplate;
use Contao\ContentModel;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\InsertTag\InsertTagParser;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\CoreBundle\String\SimpleTokenParser;
use Contao\NewsletterChannelModel;
use Contao\NewsletterModel;
use Contao\PageModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext as RouterContext;
use Symfony\Contracts\Service\ResetInterface;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;
use Twig\Environment;
use VHUG\NewsletterElementsBundle\Element\ElementRegistry;

/**
 * Builds the HTML and text part of a newsletter that consists of elements.
 *
 * The body is rendered once per issue. Per recipient only the simple tokens are
 * replaced, the frame is rendered and the CSS is inlined.
 */
class NewsletterRenderer implements ResetInterface
{
    private const DEFAULT_FRAME = 'mail_newsletter_elements';

    /** @var array<int, array<string, mixed>> */
    private array $cache = [];

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Environment $twig,
        private readonly ElementRegistry $registry,
        private readonly HtmlToText $htmlToText,
        private readonly SimpleTokenParser $tokenParser,
        private readonly InsertTagParser $insertTagParser,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $router,
        private readonly UriSigner $uriSigner,
        private readonly FontEmbedder $fonts,
        private readonly array $theme,
    ) {
    }

    /**
     * An issue is an "element newsletter" as soon as it has one published element.
     */
    public function hasElements(int $newsletterId): bool
    {
        return [] !== $this->findElements($newsletterId);
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @param array<string, mixed> $newsletter The tl_newsletter row
     * @param array<string, mixed> $recipient  Simple token data of one recipient
     */
    public function renderHtml(array $newsletter, array $recipient = []): string
    {
        $issue = $this->prepare($newsletter);
        $newsletter = $issue['newsletter'];

        $variables = [
            'title' => (string) ($newsletter['subject'] ?? ''),
            'subject' => (string) ($newsletter['subject'] ?? ''),
            'preheader' => (string) ($newsletter['preheader'] ?? ''),
            'body' => $this->parseTokens($issue['html'], $recipient),
            'newsletter' => $newsletter,
            'recipient' => (string) ($recipient['email'] ?? ''),
            'charset' => 'UTF-8',
            'locale' => $issue['locale'],
            'theme' => $this->theme,
            'web_view_url' => $issue['web_view_url'],
            'unsubscribe_url' => $this->unsubscribeUrl($issue['unsubscribe_url'], $recipient),
            'footer' => $issue['footer'],
            'css' => '',
        ];

        $template = (string) ($newsletter['template'] ?? '');

        // The core template mail_default sanitizes the body and would destroy the layout
        if ('' === $template || 'mail_default' === $template) {
            $template = self::DEFAULT_FRAME;
        }

        if ($this->twig->getLoader()->exists("@Contao/$template.html.twig")) {
            $html = $this->twig->render("@Contao/$template.html.twig", $variables);
        } else {
            $legacy = $this->framework->createInstance(BackendTemplate::class, [$template]);
            $legacy->setData($variables);
            $html = $legacy->parse();
        }

        $css = $this->twig->render('@Contao/newsletter_element/_inline.css.twig', ['theme' => $this->theme]);

        return $this->fonts->embed((new CssToInlineStyles())->convert($html, $css));
    }

    /**
     * @param array<string, mixed> $newsletter
     * @param array<string, mixed> $recipient
     */
    public function renderText(array $newsletter, array $recipient = []): string
    {
        $issue = $this->prepare($newsletter);

        $text = $this->twig->render('@Contao/newsletter_element/_frame.txt.twig', [
            'body' => $this->parseTokens($issue['text'], $recipient),
            'locale' => $issue['locale'],
            'web_view_url' => $issue['web_view_url'],
            'unsubscribe_url' => $this->unsubscribeUrl($issue['unsubscribe_url'], $recipient),
            'footer' => $issue['footer'],
        ]);

        return trim(preg_replace('/\n{3,}/', "\n\n", $text))."\n";
    }

    /**
     * Elements only, without frame, for the web view.
     *
     * @param array<string, mixed> $newsletter
     */
    public function renderBody(array $newsletter): string
    {
        $css = $this->twig->render('@Contao/newsletter_element/_inline.css.twig', ['theme' => $this->theme]);
        $body = $this->parseTokens($this->prepare($newsletter)['html'], []);
        $html = (new CssToInlineStyles())->convert('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$body.'</body></html>', $css);

        return preg_replace('@^.*?<body[^>]*>|</body>.*$@s', '', $html);
    }

    /**
     * A single element as shown in the back end element list.
     */
    public function renderElementPreview(ContentModel $model): string
    {
        $newsletter = NewsletterModel::findById($model->pid);

        if (null === $newsletter || 'tl_newsletter' !== $model->ptable) {
            return '';
        }

        $newsletter = $newsletter->row();
        $context = $this->createContext($newsletter);
        $html = $this->renderElement($model, $context)['html'];
        $css = $this->twig->render('@Contao/newsletter_element/_inline.css.twig', ['theme' => $this->theme]);
        $html = (new CssToInlineStyles())->convert('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>', $css);

        return \sprintf(
            '<div style="max-width:600px;background:%s;padding:8px 0">%s</div>',
            htmlspecialchars((string) $this->theme['card_background']),
            preg_replace('@^.*?<body[^>]*>|</body>.*$@s', '', $html),
        );
    }

    /**
     * Base URL and language come from the website of the channel's reader page, so
     * they are the same in the back end and on the command line.
     *
     * @param array<string, mixed> $newsletter
     */
    public function createContext(array $newsletter): RenderContext
    {
        $this->framework->initialize();

        $channel = NewsletterChannelModel::findById((int) ($newsletter['pid'] ?? 0));
        $page = $channel?->jumpTo ? PageModel::findById($channel->jumpTo)?->loadDetails() : null;

        $request = $this->requestStack->getCurrentRequest();
        $locale = $page?->language ?: ($request?->getLocale() ?: 'en');

        if ($page?->domain) {
            $baseUrl = ($page->rootUseSSL ? 'https://' : 'http://').$page->domain;
        } else {
            $context = $this->router->getContext();
            $baseUrl = $request?->getSchemeAndHttpHost() ?: $context->getScheme().'://'.$context->getHost();

            if ('localhost' === parse_url($baseUrl, PHP_URL_HOST) && \PHP_SAPI === 'cli') {
                throw new \RuntimeException('No domain: set a domain in the website root of the channel\'s reader page or configure router.request_context.host');
            }
        }

        return new RenderContext($newsletter, rtrim($baseUrl, '/'), $locale);
    }

    /**
     * Run a callback with a front end request for the website of the issue, so that
     * insert tags, URLs and images do not depend on where the mail is sent from.
     */
    public function inFrontendScope(RenderContext $context, \Closure $callback): mixed
    {
        $current = $this->requestStack->getCurrentRequest();
        $request = Request::create($context->baseUrl.'/');
        $request->attributes->set('_scope', 'frontend');
        $request->setLocale($context->locale);

        if ($current?->hasSession()) {
            $request->setSession($current->getSession());
        }

        $routerContext = $this->router->getContext();
        $this->router->setContext((new RouterContext())->fromRequest($request));
        $this->requestStack->push($request);

        try {
            return $callback();
        } finally {
            $this->requestStack->pop();
            $this->router->setContext($routerContext);
        }
    }

    /**
     * @return list<ContentModel>
     */
    private function findElements(int $newsletterId): array
    {
        $this->framework->initialize();

        $elements = ContentModel::findPublishedByPidAndTable($newsletterId, 'tl_newsletter');

        return $elements ? array_values($elements->getModels()) : [];
    }

    /**
     * @param array<string, mixed> $newsletter
     *
     * @return array<string, mixed>
     */
    private function prepare(array $newsletter): array
    {
        $id = (int) ($newsletter['id'] ?? 0);

        if (isset($this->cache[$id])) {
            // The template may differ between calls, everything else stays cached
            $this->cache[$id]['newsletter'] = $newsletter;

            return $this->cache[$id];
        }

        $context = $this->createContext($newsletter);

        return $this->cache[$id] = $this->inFrontendScope($context, function () use ($newsletter, $context, $id): array {
            $html = '';
            $text = [];

            foreach ($this->findElements($id) as $model) {
                $element = $this->renderElement($model, $context);
                $html .= $element['html'];
                $text[] = $element['text'];
            }

            $channel = NewsletterChannelModel::findById((int) ($newsletter['pid'] ?? 0));
            $webView = '';
            $unsubscribe = '';

            if ($channel?->jumpTo && ($model = NewsletterModel::findById($id))) {
                $webView = $this->url($model, $context);

                // The reader shows an unsent issue only with this signature (test sends and previews)
                if ('' !== $webView && !$model->sent) {
                    $webView = $this->uriSigner->sign($webView, new \DateInterval('P30D'));
                }
            }

            if ($channel?->nl_unsubscribePage && ($page = PageModel::findById($channel->nl_unsubscribePage))) {
                $unsubscribe = $this->url($page, $context);
            }

            return [
                'newsletter' => $newsletter,
                'html' => $html,
                'text' => implode("\n\n", array_filter($text)),
                'locale' => $context->locale,
                'web_view_url' => $webView,
                'unsubscribe_url' => $unsubscribe,
                'footer' => $this->insertTagParser->replaceInline((string) $channel?->nl_footer),
            ];
        });
    }

    /**
     * @return array{html: string, text: string}
     */
    private function renderElement(ContentModel $model, RenderContext $context): array
    {
        $element = $this->registry->get($model->type);
        $variables = $element?->buildContext($model, $context);

        if (null === $variables) {
            return ['html' => '', 'text' => ''];
        }

        $variables += ['theme' => $this->theme, 'locale' => $context->locale, 'data' => $model->row()];
        $name = '@Contao/newsletter_element/'.$model->type;

        $html = $this->twig->render("$name.html.twig", $variables);
        $html = $this->insertTagParser->replaceInline($html);
        $html = $this->absoluteUrls($html, $context);

        $text = $this->twig->getLoader()->exists("$name.txt.twig")
            ? trim($this->insertTagParser->replaceInline($this->twig->render("$name.txt.twig", $variables)))
            : $this->htmlToText->convert($html);

        return ['html' => $html, 'text' => $text];
    }

    private function absoluteUrls(string $html, RenderContext $context): string
    {
        return preg_replace_callback(
            '/\s(href|src)="([^"]*)"/i',
            static fn (array $match): string => \sprintf(' %s="%s"', $match[1], $context->absoluteUrl($match[2])),
            $html,
        );
    }

    private function url(object $content, RenderContext $context): string
    {
        try {
            return $context->absoluteUrl($this->urlGenerator->generate($content, [], UrlGeneratorInterface::ABSOLUTE_URL));
        } catch (ExceptionInterface) {
            return '';
        }
    }

    private function parseTokens(string $content, array $recipient): string
    {
        // Parse the tokens that mail editors and sanitizers may have URL encoded
        $content = str_replace('%23%23', '##', $content);

        return $this->tokenParser->parse($content, $recipient);
    }

    private function unsubscribeUrl(string $url, array $recipient): string
    {
        if ('' === $url || empty($recipient['email'])) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'email='.rawurlencode((string) $recipient['email']);
    }
}
