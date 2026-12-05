<?php

namespace Krivbass3d\SupportCopilot\Knowledge;

/**
 * One piece of knowledge from a source (a help section, a product), before
 * it is split into chunks. The URL is what the assistant cites.
 */
final readonly class Document
{
    /**
     * @param  string  $key  Stable key within the source, e.g. "versand#lieferzeiten" or a SKU.
     * @param  list<string>  $keywords  Short terms for fuzzy (trigram) matching: names, headings, brands.
     * @param  array<string, mixed>  $metadata  Extra data kept with every chunk, e.g. product_id.
     */
    public function __construct(
        public string $key,
        public string $locale,
        public string $title,
        public string $content,
        public ?string $url = null,
        public array $keywords = [],
        public array $metadata = [],
    ) {}
}
