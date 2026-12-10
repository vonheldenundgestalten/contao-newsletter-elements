# Contao Newsletter Elements

Content elements and scheduled sending for the newsletter of Contao 5.7 and 6.x (PHP 8.3+).
The core newsletter stays in charge of channels, recipients, double opt-in, unsubscribe and sending.

## Features

- Build an issue from elements: headline and text, image, text and image, button, divider or spacer, news teasers (with the news bundle).
- Table based mails with inlined CSS, dark mode and a generated plain text part. Images are linked.
- Used by the core "send" page including its preview mail, plus a "Mail preview" button in the issue list.
- Issues without elements are sent as before from the content field.
- Scheduled send by cron with approval, batches, lock, send log, test send and alert mail.

## Installation

This is a beta (0.9). The package is not on Packagist yet, so add the GitHub repository first:

```
composer config repositories.newsletter-elements vcs https://github.com/vonheldenundgestalten/contao-newsletter-elements
composer require vhugtech/contao-newsletter-elements:^0.9
vendor/bin/contao-console contao:migrate
```

Contao Manager users need the same `repositories` entry in the `composer.json` of their installation
before they can add the package (`"type": "vcs"` with the URL above).

Scheduled sending runs with the normal Contao cron. A command line cron job is recommended,
as for Contao in general:

```
* * * * * /usr/bin/php /path/to/project/vendor/bin/contao-console contao:cron
```

## Setup

In the newsletter channel:

- **Redirect page**: reader page. Its website root should have a **domain** and the language of the channel.
  Absolute URLs, texts such as "Unsubscribe" and image meta data come from there. One channel per language.
- **Unsubscribe page**, **mail footer** (plain text, e.g. the imprint) and **test recipients**.
- Leave the template empty (or `mail_default`) to use the neutral frame of this bundle.

Users who are not administrators need access to the newsletter module and channel, and the
newsletter element types in their user group.

## Writing an issue

Open the elements of an issue in the newsletter list. As soon as an issue has one visible element,
the elements are the mail and the content field is only the teaser. The "text" field of the issue,
if filled, replaces the generated plain text.

Simple tokens such as `##email##` work as in core.

## Scheduled send

Set "Send at", then tick "Approved for scheduled send". The cron job runs every five minutes and
sends one batch of one issue per run.

| Cron | Mails per run | Time limit |
| --- | --- | --- |
| Crontab (`contao:cron`) | `batch_size`, 50 | none |
| Web cron (no crontab) | `web_batch_size`, 10 | `web_time_budget`, 10 s, at most half of `max_execution_time` |

The web cron only runs while the website is visited, so a send takes longer and may stall on a quiet
site (at 10 mails every five minutes at most 120 an hour). It is not run if
`contao.cron.web_listener` is disabled.

- **Test send only** mails the test recipients of the channel and leaves the issue unsent.
- Nobody gets an issue twice: every address is logged before its mail goes out. If a process is killed,
  single mails may be missing, never doubled. The log is deleted 30 days after the issue was sent.
- A lock prevents parallel runs. The lock of a killed run or request expires after 10 minutes, then the
  next run continues from the send log.
- Addresses the server refuses (SMTP 550, 551, 553) are deactivated, as in core.
- If more than 5 % of a batch (at least two mails) fail, or nothing gets through, the send stops
  and an alert is mailed. It is not retried automatically: fix the cause, then use "Continue send".
  The alert uses the same mail server, so also watch the log if that server is down.
- Mails of the scheduled send are handed to the mail transport directly, not queued in the messenger.

## Configuration

All keys are optional (`config/config.yaml`):

```yaml
vhug_newsletter_elements:
    theme:
        font_family: 'Helvetica, Arial, sans-serif'
        page_background: '#f2f2f2'
        card_background: '#ffffff'
        heading_color: '#111111'
        text_color: '#333333'
        muted_color: '#6b6b6b'
        link_color: '#1a4fa0'
        line_color: '#dddddd'
        button_background: '#1a4fa0'
        button_color: '#ffffff'
        button_radius: '4px'
    default_sizes:                    # preselected in the element, ignored if the size is not defined
        nl_image: newsletter_image
        nl_text_image: newsletter_textimage
        nl_news_list: newsletter_textimage
    tracking:
        campaign: ~                   # mtm_campaign, e.g. 'nl-{year}-{month}'; default: issue alias
        content: news                 # mtm_content is this plus the position: news-1, news-2
    scheduled_send:
        batch_size: 50                # command line
        web_batch_size: 10
        web_time_budget: 10           # seconds
        failure_threshold: 5          # percent of a batch
        alert_recipient: ~            # default: Contao administrator address
        synchronous: true             # false: use the "mailer" service as core does (no failure detection)
        skip_inactive_members: true   # core rule: skip addresses of disabled members
        log_retention_days: 30
```

The image sizes `newsletter_full`, `newsletter_content`, `newsletter_half` and `newsletter_thumb`
can be redefined under `contao.image.sizes`. If your project defines `newsletter_image` and/or
`newsletter_textimage` there (or the names set in `default_sizes`), saving an image, text and image or
news element without a size preselects them. A size picked in the element always wins. Mails have one image source, so make the width
twice the display width and use jpg, png or gif.

## Embedded fonts (off by default)

Web fonts are normally loaded from your website. If the mail should carry them itself, list them:

```yaml
vhug_newsletter_elements:
    theme:
        embed_fonts:
            - { family: MyFont, weight: 400, file: files/fonts/myfont-regular.woff2 }
```

Check the font licence first, and mind the size: Gmail clips mails whose HTML is larger than
102 KB, which two ordinary font files already exceed. Keep font rules of your frame outside of
media queries, Thunderbird does not apply them there.

## News element

Pick news items and their order, or take the latest ones or those since a date (needs the news
bundle). Image, headline, teaser and link come from the news item. With "campaign parameters" the
links get `mtm_campaign`, `mtm_source=newsletter`, `mtm_medium=email` and `mtm_content` (Matomo;
source, medium and content need Matomo's MarketingCampaignsReporting plugin).

## Web view and test mails

The newsletter reader shows sent issues. In test mails and previews of an unsent issue the web view
link carries a signature that is valid for 30 days: the reader shows the draft only with it,
uncached and with `noindex`. Anyone who gets that link can see the draft.

## Theming

Override the Twig templates in your project, with the same paths under `templates/`:

- `mail_newsletter_elements.html.twig`: the frame (or choose your own `mail_*` template in the channel;
  it gets `body`, `subject`, `preheader`, `web_view_url`, `unsubscribe_url`, `footer`, `locale`, `theme`)
- `newsletter_element/_base.html.twig`: the wrapper of every element
- `newsletter_element/nl_*.html.twig`: single elements; an optional `nl_*.txt.twig` replaces the generated text
- `newsletter_element/_inline.css.twig`: CSS for rich text, inlined with every frame

## Own elements

A class in your project (autowired and autoconfigured):

```php
#[AsContentElement(type: 'nl_quote', category: 'newsletter', template: 'newsletter_element/nl_quote')]
class QuoteElement extends AbstractNewsletterElement
{
    public function buildContext(ContentModel $model, RenderContext $context): array|null
    {
        return ['text' => $model->text];
    }
}
```

Add a palette in `contao/dca/tl_content.php`, the labels `CTE.nl_quote` and the template:

```twig
{% extends "@Contao/newsletter_element/_base.html.twig" %}
{% block content %}<div class="nl-rte">{{ text|sanitize_html('contao')|raw }}</div>{% endblock %}
```

Use tables and inline styles: mail clients do not support modern CSS.

## Limits

- The core archive list shows no teaser; the core reader shows the elements.
- No tracking, no click statistics, no drag and drop builder.

## Tests

```
composer install
composer test
```

Set `TEST_DATABASE_URL=mysql://user:password@127.0.0.1:3306/empty_database` to include the
database tests for selection and locking. The newsletter tables of that database are dropped.

## License

[LGPL-3.0-or-later](LICENSE), like Contao. The LGPL adds permissions to the [GPL-3.0](COPYING).
