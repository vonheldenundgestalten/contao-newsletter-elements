<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Psr\Container\ContainerInterface;

class ElementRegistry
{
    /**
     * Both arguments are set by the NewsletterElementPass.
     *
     * @param list<string> $types
     */
    public function __construct(
        private readonly ContainerInterface $elements,
        private readonly array $types = [],
    ) {
    }

    /**
     * @return list<string>
     */
    public function getTypes(): array
    {
        return $this->types;
    }

    public function get(string $type): AbstractNewsletterElement|null
    {
        return $this->elements->has($type) ? $this->elements->get($type) : null;
    }
}
