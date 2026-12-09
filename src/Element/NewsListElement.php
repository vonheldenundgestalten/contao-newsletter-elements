<?php

declare(strict_types=1);

namespace VHUG\NewsletterElementsBundle\Element;

use Contao\ContentModel;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\NewsModel;
use Contao\StringUtil;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use VHUG\NewsletterElementsBundle\Rendering\MailImageFactory;
use VHUG\NewsletterElementsBundle\Rendering\RenderContext;

/**
 * Only registered if the news bundle is installed.
 */
#[AsContentElement(type: 'nl_news_list', category: 'newsletter', template: 'newsletter_element/nl_news_list')]
class NewsListElement extends AbstractNewsletterElement
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
        private readonly MailImageFactory $images,
    ) {
    }

    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        $this->framework->initialize();
        $items = [];

        foreach ($this->findNews($model) as $news) {
            try {
                $url = $context->absoluteUrl($this->urlGenerator->generate($news, [], UrlGeneratorInterface::ABSOLUTE_URL));
            } catch (ExceptionInterface) {
                continue;
            }

            if ($model->nl_utm) {
                $url = self::addCampaign($url, (string) ($context->newsletter['alias'] ?? ''));
            }

            $image = null;

            if ($model->nl_newsShowImage && $news->addImage && $news->singleSRC) {
                $size = $model->size ? StringUtil::deserialize($model->size, true) : null;
                $image = $this->images->fromUuid($news->singleSRC, empty($size[2]) ? '_newsletter_thumb' : $model->size, 120, $context);
            }

            $items[] = [
                'headline' => $news->headline,
                'teaser' => trim(html_entity_decode(strip_tags((string) $news->teaser), ENT_QUOTES | ENT_HTML5)),
                'url' => $url,
                'image' => $image,
            ];
        }

        if (!$items) {
            return null;
        }

        return [
            'headline' => $this->headline($model),
            'items' => $items,
            'read_more' => (string) $model->nl_readMore,
        ];
    }

    public static function addCampaign(string $url, string $campaign): string
    {
        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $url .= (str_contains($url, '?') ? '&' : '?').http_build_query([
            'utm_source' => 'newsletter',
            'utm_medium' => 'email',
            'utm_campaign' => $campaign,
        ]);

        return null === $fragment ? $url : $url.'#'.$fragment;
    }

    /**
     * Published news only, checked at the time of rendering (= sending).
     *
     * @return iterable<NewsModel>
     */
    private function findNews(ContentModel $model): iterable
    {
        $adapter = $this->framework->getAdapter(NewsModel::class);
        $table = 'tl_news';
        $time = time() - time() % 60;
        $published = ["$table.published=1", "($table.start='' OR $table.start<=$time)", "($table.stop='' OR $table.stop>$time)"];
        $limit = (int) $model->nl_newsLimit ?: 3;

        if ('picked' === $model->nl_newsMode) {
            $ids = array_filter(array_map('intval', StringUtil::deserialize($model->nl_newsItems, true)));

            if (!$ids) {
                return [];
            }

            $list = implode(',', $ids);

            return $adapter->findBy([...$published, "$table.id IN ($list)"], null, ['order' => "FIELD($table.id, $list)"]) ?? [];
        }

        $archives = array_filter(array_map('intval', StringUtil::deserialize($model->nl_newsArchives, true)));

        if (!$archives) {
            return [];
        }

        $columns = [...$published, "$table.pid IN (".implode(',', $archives).')'];
        $options = ['order' => "$table.date DESC"];

        if ('since' === $model->nl_newsMode) {
            $columns[] = "$table.date>=".(int) $model->nl_newsSince;
        } else {
            $options['limit'] = $limit;
        }

        return $adapter->findBy($columns, null, $options) ?? [];
    }
}
