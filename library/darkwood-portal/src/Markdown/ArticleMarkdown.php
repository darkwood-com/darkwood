<?php

declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\Table\TableExtension;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class ArticleMarkdown implements RuntimeExtensionInterface
{
    public function __construct(private DarkwoodEmbedExtension $embeds, private ?BlogArticleCards $cards = null) {}

    public function render(string $source): string
    {
        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'attributes' => ['allow' => ['class']],
        ]);
        $converter->getEnvironment()->addExtension(new AttributesExtension());
        $converter->getEnvironment()->addExtension(new TableExtension());
        $converter->getEnvironment()->addExtension(new MermaidExtension());
        $converter->getEnvironment()->addExtension($this->embeds);

        if ($this->cards instanceof BlogArticleCards && str_contains($source, 'blog-article')) {
            $env = $converter->getEnvironment();
            $env->addEventListener(DocumentParsedEvent::class, $this->cards->resolve(...));
            $env->addRenderer(FencedCode::class, $this->cards, 30);
        }

        return $converter->convert($source)->getContent();
    }
}
