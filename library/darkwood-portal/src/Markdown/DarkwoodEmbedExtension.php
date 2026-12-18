<?php

declare(strict_types=1);

namespace App\Markdown;

use App\Service\PublishedPodcasts;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_slice;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

final readonly class DarkwoodEmbedExtension implements ExtensionInterface, NodeRendererInterface
{
    public const string FRAME_POLICY = 'frame-src https://blog.darkwood.com https://slide.darkwood.com https://page.darkwood.com/cards/ https://flow.darkwood.com/docs/ https://itch.io/embed-upload/ https://darkwaar.com https://heroclip.darkwood.com https://djmatyo91.darkwood.com https://uniflow.io https://geo.darkwood.com https://job.darkwood.com ' . self::YOUTUBE_EMBED_URL . "; object-src 'none'";
    private const string YOUTUBE_EMBED_URL = 'https://www.youtube.com/embed/';

    private const array PRODUCTS = [
        'game' => ['Darkwaar', 'darkwaar.com', 'games', '[a-z0-9]+(?:-[a-z0-9]+)*', 'assets/docs/(?:blog|games)/(?:[A-Za-z0-9_-]+/)+[A-Za-z0-9_-]+\.(?:png|jpe?g|webp)'],
        'clip' => ['HeroClip', 'heroclip.darkwood.com', 'clips', '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}', 'media/clips/[a-z0-9-]+/thumbnail\.(?:jpe?g|webp|png)'],
        'podcast' => ['Podcast', 'podcast.darkwood.com', '(?:(?:fr|de)/)?', '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}', null, 'embed/episodes'],
        'set' => ['DJ Matyo', 'djmatyo91.darkwood.com', 'sets', '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}', 'covers/[a-zA-Z0-9_-]+\.(?:svg|png|jpe?g|webp)'],
        'workflow' => ['Uniflow', 'uniflow.io', 'feed/public', '[a-z0-9]+(?:-[a-z0-9]+)*', 'assets/images/[A-Za-z0-9_-]+\.(?:svg|png|jpe?g|webp)', 'embed/flows'],
        'map' => ['Geo', 'geo.darkwood.com', 'maps', '[a-z0-9]+(?:-[a-z0-9]+)*', 'covers/[a-z0-9-]+\.svg'],
        'job' => ['Darkwood Job', 'job.darkwood.com', 'offers', '[1-9][0-9]{0,9}/[a-z0-9]+(?:-[a-z0-9]+)*', null],
    ];

    private const array PRODUCT_ICONS = [
        'game' => 'darkwaar.svg',
        'clip' => 'heroclip.svg',
        'set' => 'djmatyo.svg',
        'podcast' => 'podcast.svg',
        'workflow' => 'uniflow.svg',
        'map' => 'geo.svg',
        'job' => 'job.svg',
        'flow' => 'flow.svg',
        'slide' => 'slide.svg',
    ];

    public function __construct(private TranslatorInterface $translator, private AssetMapperInterface $assetMapper) {}

    public static function usedIn(string $markdown): bool
    {
        return str_contains($markdown, 'darkwood-embed');
    }

    /** @phpstan-assert-if-true string $videoId */
    public static function isYouTubeVideoId(mixed $videoId): bool
    {
        return is_string($videoId) && preg_match('~\A[A-Za-z0-9_-]{11}\z~D', $videoId) === 1;
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addRenderer(FencedCode::class, $this, 20);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?HtmlElement
    {
        if (!$node instanceof FencedCode || $node->getInfo() !== 'darkwood-embed') {
            return null;
        }

        $data = json_decode($node->getLiteral(), true, 4);
        if (!is_array($data) || !is_string($data['type'] ?? null)) {
            return null;
        }

        $type = $data['type'];
        if ($type === 'itch') {
            return $this->renderItch($data);
        }
        if ($type === 'youtube') {
            return $this->renderYouTube($data);
        }
        if ($type === 'game-runtime') {
            return $this->renderGameRuntime($data);
        }
        if (in_array($type, ['slide', 'page', 'flow'], true)) {
            return $this->renderDocumentCard($type, $data);
        }
        if (!isset(self::PRODUCTS[$type])) {
            return null;
        }

        [$product, $host, $path, $id, $coverPath] = self::PRODUCTS[$type];
        $embedPath = self::PRODUCTS[$type][5] ?? 'embed/' . $path;
        $origin = 'https://' . $host;
        $inputPath = match ($type) {
            'map' => '(?:maps|cards)/',
            'podcast' => $path,
            default => $path . '/',
        };
        $url = $data['url'] ?? null;
        $title = $data['title'] ?? null;
        if (!is_string($url) || preg_match('~\A' . preg_quote($origin, '~') . '/' . $inputPath . '(' . $id . ')\z~', $url, $matches) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 160) {
            return null;
        }

        $coverUrl = $data['cover'] ?? null;
        $cover = $coverPath !== null && is_string($coverUrl) && preg_match('~\A' . preg_quote($origin, '~') . '/' . $coverPath . '\z~', $coverUrl) === 1
            ? self::cover($coverUrl)
            : '';
        $description = is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 320) : '';
        if ($type === 'podcast') {
            $episode = PublishedPodcasts::dailyEpisodes()[$matches[1]] ?? null;
            if ($episode !== null) {
                $audio = new HtmlElement('audio', [
                    'controls' => '',
                    'preload' => 'metadata',
                    'aria-label' => $episode['title'],
                    'src' => '/daily-audio/' . basename($episode['audio_file']),
                    'style' => 'width:100%;display:block',
                ]);

                return $this->playerCard($type, $product, $title, $description, '', 'podcast', $audio, $url);
            }
        }

        $ratio = match ($type) {
            'set', 'podcast', 'job' => 'audio',
            'map', 'workflow' => 'map',
            'game' => 'portrait',
            default => 'landscape',
        };
        if (in_array($type, ['game', 'clip'], true) && in_array($data['orientation'] ?? null, ['portrait', 'landscape'], true)) {
            $ratio = $data['orientation'];
        }

        $iframe = new HtmlElement('iframe', [
            'src' => ($type === 'podcast' ? 'https://blog.darkwood.com' : $origin) . '/' . $embedPath . '/' . $matches[1],
            'title' => $product . ' — ' . $title,
            'sandbox' => match ($type) {
                'clip', 'podcast' => '',
                'job' => 'allow-top-navigation-by-user-activation',
                default => 'allow-scripts allow-same-origin',
            },
            'allow' => in_array($type, ['set', 'podcast', 'map', 'workflow', 'job'], true) ? "autoplay 'none'" : "fullscreen; autoplay 'none'",
            'loading' => 'lazy',
            'referrerpolicy' => 'no-referrer',
        ]);

        return $this->playerCard(
            $type,
            $product,
            $title,
            $description,
            $cover,
            $ratio,
            $iframe,
            $type === 'podcast' ? $url : $origin . '/' . $path . '/' . $matches[1],
        );
    }

    public function articleCard(
        string $title,
        string $summary,
        ?string $image,
        string $lang,
        string $day,
        string $date,
        string $url,
        string $cta,
    ): HtmlElement {
        $metadata = new HtmlElement('ul', ['class' => 'dw-embed-meta'], [
            new HtmlElement('li', [], new HtmlElement('time', ['datetime' => $day], Xml::escape($date))),
        ]);
        $iframe = new HtmlElement('iframe', [
            'src' => $url . '?reader=1', 'title' => $title, 'lang' => $lang,
            'sandbox' => 'allow-scripts', 'loading' => 'lazy', 'referrerpolicy' => 'no-referrer',
        ]);

        return $this->playerCard(
            'blog-article',
            'Darkwood Blog',
            $title,
            $summary,
            $image === null ? '' : self::cover($image),
            'article',
            $iframe,
            $url,
            $metadata,
            $lang,
            $cta,
        );
    }

    private function playerCard(
        string $type,
        string $product,
        string $title,
        string $description,
        HtmlElement|string $cover,
        string $ratio,
        HtmlElement $player,
        string $url,
        ?HtmlElement $metadata = null,
        ?string $lang = null,
        ?string $label = null,
    ): HtmlElement {
        $intro = self::intro($cover, $title, $description);
        $link = new HtmlElement('a', ['href' => $url], Xml::escape($this->translator->trans('blog.embed.original')));
        if ($lang !== null) {
            $intro->setAttribute('lang', $lang);
            $link->setAttribute('hreflang', $lang);
        }
        $class = 'dw-embed dw-embed--' . $ratio . ($type === 'blog-article' ? ' dw-blog-card' : '');

        return new HtmlElement('section', ['class' => $class, 'data-darkwood-embed' => '', 'aria-label' => $title], [
            $this->productHeader($type, $product),
            $intro,
            $metadata ?? '',
            new HtmlElement('div', ['class' => 'dw-embed-actions'], [
                new HtmlElement('button', [
                    'type' => 'button', 'hidden' => '', 'data-open-player' => '',
                    'data-close-label' => $this->translator->trans('blog.embed.close'),
                    'aria-expanded' => 'false',
                ], Xml::escape($label ?? $this->translator->trans('blog.embed.' . $type))),
                $link,
            ]),
            new HtmlElement('div', ['class' => 'dw-embed-player', 'hidden' => '']),
            new HtmlElement('template', [], $player),
        ]);
    }

    /** The upload ID comes from itch.io's verified Embed game screen, not an arbitrary iframe URL. */
    private function renderGameRuntime(array $data): ?HtmlElement
    {
        $url = $data['url'] ?? null;
        $title = $data['title'] ?? null;
        if (!is_string($url) || preg_match('~\Ahttps://darkwaar\.com/game-runtime/[a-z0-9]+(?:-[a-z0-9]+)*/[a-z0-9]+(?:[.-][a-z0-9]+)*/index\.html\z~', $url) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 160) {
            return null;
        }

        $iframe = new HtmlElement('iframe', [
            'src' => $url,
            'title' => $title,
            'sandbox' => 'allow-scripts allow-same-origin',
            'allow' => 'fullscreen',
            'allowfullscreen' => '',
            'loading' => 'lazy',
            'referrerpolicy' => 'no-referrer',
        ]);

        return $this->playerCard('game', 'Darkwaar', $title, '', '', 'landscape', $iframe, $url);
    }

    private function renderItch(array $data): ?HtmlElement
    {
        $url = $data['url'] ?? null;
        $title = $data['title'] ?? null;
        $upload = $data['upload_id'] ?? null;
        if (!is_string($url) || preg_match('~\Ahttps://[a-z0-9]+(?:-[a-z0-9]+)*\.itch\.io/[a-z0-9]+(?:-[a-z0-9]+)*\z~', $url) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 160
            || !is_int($upload) || $upload < 1 || $upload > 9999999999) {
            return null;
        }
        $description = is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 320) : '';
        $iframe = new HtmlElement('iframe', [
            'src' => 'https://itch.io/embed-upload/' . $upload . '?color=333333',
            'title' => 'itch.io — ' . $title,
            'sandbox' => 'allow-scripts allow-same-origin',
            'allow' => "fullscreen; autoplay 'none'",
            'allowfullscreen' => '',
            'loading' => 'lazy',
            'referrerpolicy' => 'no-referrer',
        ]);

        return $this->playerCard('itch', 'itch.io', $title, $description, '', 'landscape', $iframe, $url, label: $this->translator->trans('blog.embed.game'));
    }

    private function renderDocumentCard(string $type, array $data): ?HtmlElement
    {
        if (!in_array($type, ['slide', 'page', 'flow'], true)) {
            return null;
        }
        [$product, $urlPattern, $coverPattern] = match ($type) {
            'slide' => [
                'Darkwood Slide',
                '~\Ahttps://slide\.darkwood\.com/\?presentation=[a-z0-9]+(?:-[a-z0-9]+)*\z~',
                '~\Ahttps://slide\.darkwood\.com/images/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.(?:png|jpe?g|webp|svg)\z~',
            ],
            'page' => [
                'Darkwood Page',
                '~\Ahttps://page\.darkwood\.com/cards/[a-z0-9]+(?:-[a-z0-9]+)*/\z~',
                '~\Ahttps://page\.darkwood\.com/assets/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.(?:png|jpe?g|webp|svg)\z~',
            ],
            'flow' => ['Flow', '~\Ahttps://flow\.darkwood\.com/docs/(?:[a-z0-9]+(?:-[a-z0-9]+)*/)+\z~', null],
        };
        $url = $data['url'] ?? null;
        $title = $data['title'] ?? null;
        if (!is_string($url) || preg_match($urlPattern, $url) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 160) {
            return null;
        }

        $coverUrl = $data['cover'] ?? null;
        $cover = $coverPattern !== null && is_string($coverUrl) && preg_match($coverPattern, $coverUrl) === 1
            ? self::cover($coverUrl)
            : '';
        $description = is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 320) : '';
        $details = [];
        if ($type === 'slide') {
            $count = $data['slide_count'] ?? null;
            if (is_int($count) && $count > 0) {
                $details[] = $this->translator->trans('blog.embed.slide_count', ['%count%' => $count]);
            }
        } elseif ($type === 'page') {
            foreach ([
                'kind' => ['product', 'component', 'content', 'tool', 'infrastructure', 'operations', 'experiment', 'other'],
                'status' => ['backlog', 'working', 'done'],
            ] as $field => $allowed) {
                if (in_array($data[$field] ?? null, $allowed, true)) {
                    $details[] = $this->translator->trans('blog.embed.page_' . $field, ['%value%' => $data[$field]]);
                }
            }
            if (is_array($data['topics'] ?? null)) {
                $topics = array_filter(array_slice($data['topics'], 0, 8), static fn ($topic): bool => is_string($topic) && preg_match('~\A[a-z0-9][a-z0-9-]{0,47}\z~', $topic) === 1);
                if ($topics !== []) {
                    $details[] = $this->translator->trans('blog.embed.page_topics', ['%value%' => implode(', ', $topics)]);
                }
            }
        }

        $metadata = $details === [] ? null : new HtmlElement('ul', ['class' => 'dw-embed-meta'], array_map(
            static fn (string $detail): HtmlElement => new HtmlElement('li', [], Xml::escape($detail)),
            $details,
        ));
        $iframe = new HtmlElement('iframe', [
            'src' => $url, 'title' => $title, 'loading' => 'lazy',
            'sandbox' => 'allow-scripts allow-same-origin', 'referrerpolicy' => 'no-referrer',
        ]);

        return $this->playerCard($type, $product, $title, $description, $cover, $type, $iframe, $url, $metadata);
    }

    private function productHeader(string $type, string $product): HtmlElement
    {
        $icon = self::PRODUCT_ICONS[$type] ?? null;
        $logo = match ($type) {
            'blog-article' => '/logo.svg',
            'itch' => '/blog/itch-io.svg',
            'page' => 'https://page.darkwood.com/assets/mark.svg',
            default => $icon === null ? null : $this->assetMapper->getAsset('darkwood/images/products/' . $icon)?->publicPath,
        };

        return new HtmlElement('div', ['class' => 'dw-embed-product'], [
            $logo === null ? '' : new HtmlElement('span', [
                'class' => 'dw-embed-logo',
                'aria-hidden' => 'true',
                'style' => "background-image: url('" . $logo . "')",
            ]),
            new HtmlElement('span', [], Xml::escape($product)),
        ]);
    }

    private static function cover(string $url): HtmlElement
    {
        return new HtmlElement('img', ['src' => $url, 'alt' => '', 'loading' => 'lazy', 'decoding' => 'async', 'referrerpolicy' => 'no-referrer'], '', true);
    }

    private static function intro(HtmlElement|string $cover, string $title, string $description): HtmlElement
    {
        return new HtmlElement('div', ['class' => 'dw-embed-intro'], [
            $cover,
            new HtmlElement('div', [], [
                new HtmlElement('div', ['class' => 'dw-embed-title'], Xml::escape($title)),
                $description === '' ? '' : new HtmlElement('p', [], Xml::escape($description)),
            ]),
        ]);
    }

    private function renderYouTube(array $data): ?HtmlElement
    {
        $url = $data['url'] ?? null;
        $title = $data['title'] ?? null;
        if (!is_string($url) || preg_match('~\Ahttps://www\.youtube\.com/watch\?v=([A-Za-z0-9_-]{11})\z~', $url, $matches) !== 1
            || !is_string($title) || trim($title) === '' || mb_strlen($title) > 160) {
            return null;
        }

        $iframe = new HtmlElement('iframe', [
            'src' => self::YOUTUBE_EMBED_URL . $matches[1],
            'title' => $title,
            'loading' => 'lazy',
            'referrerpolicy' => 'strict-origin-when-cross-origin',
            'allow' => 'encrypted-media; picture-in-picture; fullscreen',
        ]);

        return $this->playerCard('youtube', 'YouTube', $title, '', '', 'landscape', $iframe, $url, label: $this->translator->trans('blog.embed.clip'));
    }
}
