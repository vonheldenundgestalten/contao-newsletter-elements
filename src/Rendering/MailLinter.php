<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

/**
 * Static checks of a finished mail. The warnings are shown in the preview.
 */
class MailLinter
{
    /**
     * @return list<string>
     */
    public function check(string $html): array
    {
        $warnings = [];

        if (preg_match('/<(script|picture|video|form|iframe)\b/i', $html, $match)) {
            $warnings[] = "Element <$match[1]> does not work in mails";
        }

        if (\strlen($html) > 90 * 1024) {
            $warnings[] = 'The HTML is larger than 90 KB, Gmail cuts off mails above 102 KB';
        }

        preg_match_all('/<img\b[^>]*>/i', $html, $images);

        foreach ($images[0] as $img) {
            preg_match('/\ssrc="([^"]*)"/i', $img, $src);
            $source = $src[1] ?? '';

            if (!str_contains($img, ' alt="') || str_contains($img, ' alt=""')) {
                $warnings[] = 'Image without alternative text: '.basename($source);
            }

            if (!str_starts_with($source, 'https://')) {
                $warnings[] = 'Image source is not an absolute https URL: '.$source;
            }

            if (preg_match('/\.(svg|webp|avif)(\?|$)/i', $source)) {
                $warnings[] = 'Image format not supported by all mail clients: '.basename($source);
            }
        }

        preg_match_all('/<a\b[^>]*\shref="([^"]*)"/i', $html, $links);

        foreach ($links[1] as $href) {
            if (!preg_match('@^(https?:|mailto:|tel:|#)@i', $href)) {
                $warnings[] = 'Link is not absolute: '.$href;
            }
        }

        return array_values(array_unique($warnings));
    }
}
