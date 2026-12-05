<?php

namespace App\Shop\Help;

use InvalidArgumentException;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * Loads the help pages (FAQ and policies) from Markdown and splits them
 * into sections with stable anchors.
 *
 * Section rules: an H2 with body text is a section; an H2 directly
 * followed by H3s is a group (FAQ), and each H3 is a section in it.
 * Every H2/H3 must have an explicit anchor: "## Heading {#anchor}".
 */
class HelpRepository
{
    private readonly Environment $environment;

    /** @var array<string, HelpPage> */
    private array $pages = [];

    /**
     * @param  array<string, array<string, string>>  $pageSlugs  key => [locale => slug]
     * @param  array<string, string>  $urlPrefixes  locale => prefix
     */
    public function __construct(
        private readonly string $path,
        private readonly array $pageSlugs,
        private readonly array $urlPrefixes,
    ) {
        $this->environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
        $this->environment->addExtension(new CommonMarkCoreExtension);
        $this->environment->addExtension(new GithubFlavoredMarkdownExtension);
        $this->environment->addExtension(new AttributesExtension);
    }

    public static function fromConfig(): self
    {
        /** @var array{path: string, pages: array<string, array<string, string>>, url_prefix: array<string, string>} $config */
        $config = config('shop.help');

        return new self($config['path'], $config['pages'], $config['url_prefix']);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->pageSlugs);
    }

    public function page(string $key, string $locale): HelpPage
    {
        return $this->pages["{$locale}.{$key}"] ??= $this->load($key, $locale);
    }

    public function findBySlug(string $slug, string $locale): ?HelpPage
    {
        foreach ($this->pageSlugs as $key => $slugs) {
            if (($slugs[$locale] ?? null) === $slug) {
                return $this->page($key, $locale);
            }
        }

        return null;
    }

    /**
     * @return list<HelpPage>
     */
    public function pages(string $locale): array
    {
        return array_map(fn (string $key) => $this->page($key, $locale), $this->keys());
    }

    /**
     * All sections of all pages in one locale (input for indexing).
     *
     * @return list<HelpSection>
     */
    public function sections(string $locale): array
    {
        return array_merge(...array_map(fn (HelpPage $page) => $page->sections, $this->pages($locale)));
    }

    private function load(string $key, string $locale): HelpPage
    {
        $slug = $this->pageSlugs[$key][$locale]
            ?? throw new InvalidArgumentException("Unknown help page [{$key}] for locale [{$locale}].");
        $prefix = $this->urlPrefixes[$locale]
            ?? throw new InvalidArgumentException("No help URL prefix for locale [{$locale}].");

        $file = "{$this->path}/{$locale}/{$key}.md";
        $markdown = is_file($file) ? file_get_contents($file) : false;

        if ($markdown === false) {
            throw new InvalidArgumentException("Help page file [{$locale}/{$key}.md] not found.");
        }

        $document = (new MarkdownParser($this->environment))->parse($markdown);
        $path = "/{$locale}/{$prefix}/{$slug}";
        $title = $this->title($document) ?? $key;

        return new HelpPage(
            key: $key,
            locale: $locale,
            slug: $slug,
            path: $path,
            title: $title,
            html: (new HtmlRenderer($this->environment))->renderDocument($document)->getContent(),
            sections: $this->split($document, $markdown, $key, $locale, $title, $path),
        );
    }

    private function title(Document $document): ?string
    {
        foreach ($document->children() as $node) {
            if ($node instanceof Heading && $node->getLevel() === 1) {
                return trim(StringContainerHelper::getChildText($node));
            }
        }

        return null;
    }

    /**
     * @return list<HelpSection>
     */
    private function split(Document $document, string $markdown, string $key, string $locale, string $title, string $path): array
    {
        $lines = preg_split('/\R/', $markdown) ?: [];

        $headings = [];
        foreach ($document->children() as $node) {
            if ($node instanceof Heading && in_array($node->getLevel(), [2, 3], true)) {
                $headings[] = $node;
            }
        }

        $sections = [];
        $group = null;

        foreach ($headings as $index => $heading) {
            $text = trim(StringContainerHelper::getChildText($heading));
            $attributes = $heading->data->get('attributes', []);
            $anchor = is_array($attributes) ? ($attributes['id'] ?? null) : null;

            if (! is_string($anchor) || $anchor === '') {
                throw new InvalidArgumentException("Heading [{$text}] in [{$locale}/{$key}.md] has no {#anchor}.");
            }

            $bodyStart = (int) $heading->getEndLine();
            $bodyEnd = isset($headings[$index + 1]) ? (int) $headings[$index + 1]->getStartLine() - 1 : count($lines);
            $body = trim(implode("\n", array_slice($lines, $bodyStart, max(0, $bodyEnd - $bodyStart))));

            if ($heading->getLevel() === 2) {
                if ($body === '') {
                    $group = $text;

                    continue;
                }
                $group = null;
            }

            $sections[] = new HelpSection(
                pageKey: $key,
                locale: $locale,
                pageTitle: $title,
                anchor: $anchor,
                heading: $text,
                group: $heading->getLevel() === 3 ? $group : null,
                markdown: $body,
                path: $path,
            );
        }

        return $sections;
    }
}
