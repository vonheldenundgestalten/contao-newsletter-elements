<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

/**
 * Everything an element may need to know about the issue it is part of.
 */
final class RenderContext
{
    /**
     * @param array<string, mixed> $newsletter The tl_newsletter row
     * @param string               $baseUrl    For example https://example.com (no trailing slash)
     */
    public function __construct(
        public readonly array $newsletter,
        public readonly string $baseUrl,
        public readonly string $locale,
    ) {
    }

    public function absoluteUrl(string $url): string
    {
        if ('' === $url || preg_match('@^(?:[a-z][a-z0-9+.-]*:|#|\{\{|##)@i', $url)) {
            return $url;
        }

        if (str_starts_with($url, '//')) {
            return 'https:'.$url;
        }

        return $this->baseUrl.'/'.ltrim($url, '/');
    }
}
