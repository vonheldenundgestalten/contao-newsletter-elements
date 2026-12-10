<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

/**
 * Puts web fonts into the mail as data: URIs, for clients that should not or
 * cannot load them from the website. Off unless theme.embed_fonts lists files.
 *
 * Every font adds about 1.4 times its size to the HTML. Gmail clips mails whose
 * HTML is larger than 102 KB, and the font licence must allow the embedding.
 */
class FontEmbedder
{
    /**
     * @param array<string, mixed> $theme
     */
    public function __construct(
        private readonly array $theme,
        private readonly string $projectDir,
    ) {
    }

    public function embed(string $html): string
    {
        $css = '';

        foreach ($this->theme['embed_fonts'] ?? [] as $font) {
            $file = $this->projectDir.'/'.$font['file'];

            if (!is_file($file)) {
                continue;
            }

            $css .= \sprintf(
                "@font-face{font-family:'%s';font-weight:%d;font-style:normal;src:url('data:font/woff2;base64,%s') format('woff2')}\n",
                addslashes($font['family']),
                $font['weight'],
                base64_encode((string) file_get_contents($file)),
            );
        }

        // At the end of the head, so it wins over a remote declaration of the same font
        return '' === $css ? $html : str_replace('</head>', "<style>\n$css</style>\n</head>", $html);
    }
}
