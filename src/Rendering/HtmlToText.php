<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

/**
 * Small HTML to plain text conversion for the text part of a mail. Links are
 * printed as "Text: URL", images as "[alt]", layout tables are ignored.
 */
class HtmlToText
{
    private const BLOCKS = ['address', 'blockquote', 'div', 'figure', 'figcaption', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ol', 'p', 'table', 'tr', 'ul'];

    public function convert(string $html): string
    {
        if ('' === trim($html)) {
            return '';
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"><body>'.$html.'</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $text = $this->walk($document->getElementsByTagName('body')->item(0));
        $text = str_replace("\u{a0}", ' ', $text);
        $text = preg_replace(['/[ \t]+/', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text);

        return trim($text);
    }

    private function walk(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return preg_replace('/\s+/u', ' ', $node->nodeValue ?? '');
        }

        if (!$node instanceof \DOMElement) {
            return '';
        }

        if (\in_array($node->tagName, ['style', 'script', 'head'], true) || $node->hasAttribute('data-text-skip')) {
            return '';
        }

        if ('br' === $node->tagName) {
            return "\n";
        }

        if ('img' === $node->tagName) {
            $alt = trim($node->getAttribute('alt'));

            return '' === $alt ? '' : "[$alt]";
        }

        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= $this->walk($child);
        }

        if ('a' === $node->tagName) {
            $url = $node->getAttribute('href');
            $label = trim($text);

            if ('' === $url || str_starts_with($url, '#')) {
                return $text;
            }

            $plain = preg_replace('/^(mailto|tel):/', '', $url);

            if ('' === $label || $label === $url || $label === $plain) {
                return $plain;
            }

            // A linked image only: the alt text and the target
            return rtrim($label, ':').': '.$plain;
        }

        if ('li' === $node->tagName) {
            return "\n- ".trim($text);
        }

        if (preg_match('/^h[1-6]$/', $node->tagName)) {
            return "\n\n".trim($text)."\n\n";
        }

        if (\in_array($node->tagName, self::BLOCKS, true)) {
            return "\n\n".$text."\n\n";
        }

        return 'td' === $node->tagName ? $text.' ' : $text;
    }
}
