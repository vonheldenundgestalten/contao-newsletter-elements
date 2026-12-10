<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Rendering;

use Contao\ContentModel;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\Image\Studio\Figure;
use Contao\CoreBundle\Image\Studio\FigureBuilder;
use Contao\CoreBundle\Image\Studio\Studio;
use Contao\StringUtil;

/**
 * Turns a file into the data of a mail safe <img>: one source with an absolute
 * URL and fixed width and height. No srcset, no lazy loading, no SVG.
 */
class MailImageFactory
{
    /**
     * @param list<string>          $imageSizes   Names of the configured sizes, with leading underscore
     * @param array<string, string> $defaultSizes Size name per element type, see "default_sizes"
     */
    public function __construct(
        private readonly Studio $studio,
        private readonly array $imageSizes = [],
        private readonly array $defaultSizes = [],
    ) {
    }

    /**
     * The size configured for the element type if the project defines it.
     */
    public function configuredSize(string $type): string|null
    {
        $name = '_'.($this->defaultSizes[$type] ?? '');

        return \in_array($name, $this->imageSizes, true) ? $name : null;
    }

    /**
     * The size of the host project if it defines one, otherwise our own.
     */
    public function defaultSize(string $type, string $fallback): string
    {
        return $this->configuredSize($type) ?? $fallback;
    }

    /**
     * @param string|null $size The serialized value of an image size field
     */
    public static function isEmptySize(string|null $size): bool
    {
        return [] === array_filter(StringUtil::deserialize($size, true));
    }

    /**
     * @return array{src: string, width: int, height: int, alt: string, caption: string, link: string}|null
     */
    public function fromContentModel(ContentModel $model, string $defaultSize, int $displayWidth, RenderContext $context): array|null
    {
        if (!$model->singleSRC) {
            return null;
        }

        $builder = $this->studio->createFigureBuilder()
            ->fromUuid($model->singleSRC)
            ->setSize(self::isEmptySize($model->size) ? $defaultSize : $model->size)
        ;

        if ($model->overwriteMeta) {
            $builder->setOverwriteMetadata($model->getOverwriteMetadata());
        }

        return $this->build($builder, $displayWidth, $context);
    }

    /**
     * @return array{src: string, width: int, height: int, alt: string, caption: string, link: string}|null
     */
    public function fromUuid(string $uuid, string $size, int $displayWidth, RenderContext $context): array|null
    {
        return $this->build($this->studio->createFigureBuilder()->fromUuid($uuid)->setSize($size), $displayWidth, $context);
    }

    private function build(FigureBuilder $builder, int $displayWidth, RenderContext $context): array|null
    {
        /** @var Figure|null $figure */
        $figure = $builder->setLocale(str_replace('-', '_', $context->locale))->buildIfResourceExists();

        if (null === $figure) {
            return null;
        }

        $img = $figure->getImage()->getImg();
        $src = (string) $img['src'];

        if (str_ends_with(strtolower($src), '.svg') || str_ends_with(strtolower($src), '.svgz')) {
            return null;
        }

        $metadata = $figure->hasMetadata() ? $figure->getMetadata() : new Metadata([]);
        $width = min($displayWidth, (int) ($img['width'] ?? 0) ?: $displayWidth);
        $ratio = !empty($img['width']) && !empty($img['height']) ? $img['height'] / $img['width'] : 0;

        return [
            'src' => $context->absoluteUrl($src),
            'width' => $width,
            'height' => (int) round($width * $ratio),
            'alt' => $metadata->getAlt(),
            'caption' => $metadata->getCaption(),
            'link' => $context->absoluteUrl($metadata->getUrl()),
        ];
    }
}
