<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Tests\Rendering;

use Contao\CoreBundle\Image\Studio\Studio;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VHUG\NewsletterElementsBundle\EventListener\DefaultImageSizeListener;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;

class DefaultImageSizeTest extends TestCase
{
    #[DataProvider('elements')]
    public function testPreselectsOnlyAnEmptySize(string $type, string|null $size, string|null $expected): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['type' => $type, 'size' => $size]);
        $connection
            ->expects($expected ? $this->once() : $this->never())
            ->method('update')
            ->with('tl_content', ['size' => serialize(['', '', $expected])], ['id' => 5])
        ;

        $dc = $this->createStub(DataContainer::class);
        $dc->method('__get')->willReturn(5);

        $factory = new MailImageFactory($this->createStub(Studio::class), ['_newsletter_image'], ['nl_image' => 'newsletter_image', 'nl_text_image' => 'missing']);

        (new DefaultImageSizeListener($connection, $factory))($dc);
    }

    public static function elements(): iterable
    {
        yield 'empty' => ['nl_image', '', '_newsletter_image'];
        yield 'empty size array' => ['nl_image', serialize(['', '', '']), '_newsletter_image'];
        yield 'picked size stays' => ['nl_image', serialize(['', '', '_other']), null];
        yield 'size not defined' => ['nl_text_image', null, null];
        yield 'other element' => ['text', null, null];
    }
}
