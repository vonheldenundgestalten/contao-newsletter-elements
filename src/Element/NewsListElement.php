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
        private readonly array $tracking,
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

            if ($model->nl_mtm) {
                $url = self::addCampaign($url, self::campaign($this->tracking['campaign'], $context->newsletter), $this->tracking['content'].'-'.(\count($items) + 1));
            }

            $headline = html_entity_decode(strip_tags((string) $news->headline), ENT_QUOTES | ENT_HTML5);
            $image = null;

            if ($model->nl_newsShowImage && $news->addImage && $news->singleSRC) {
                $size = MailImageFactory::isEmptySize($model->size) ? $this->images->defaultSize('newsletter_textimage', '_newsletter_thumb') : $model->size;

                if ($image = $this->images->fromUuid($news->singleSRC, $size, 120, $context)) {
                    // The whole thumbnail links to the news item
                    $image['link'] = '';
                    $image['alt'] = $image['alt'] ?: $headline;
                }
            }

            $items[] = [
                'headline' => $headline,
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

    /**
     * @param array<string, mixed> $newsletter
     */
    public static function campaign(string|null $format, array $newsletter): string
    {
        if (null === $format || '' === $format) {
            return (string) ($newsletter['alias'] ?? '');
        }

        $date = (int) (($newsletter['date'] ?? 0) ?: ($newsletter['sendAt'] ?? 0) ?: time());

        return strtr($format, ['{year}' => date('Y', $date), '{month}' => date('m', $date)]);
    }

    /**
     * Matomo campaign parameters.
     */
    public static function addCampaign(string $url, string $campaign, string $content): string
    {
        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $url .= (str_contains($url, '?') ? '&' : '?').http_build_query([
            'mtm_campaign' => $campaign,
            'mtm_source' => 'newsletter',
            'mtm_medium' => 'email',
            'mtm_content' => $content,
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
