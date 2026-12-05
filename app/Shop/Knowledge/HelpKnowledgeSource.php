<?php

namespace App\Shop\Knowledge;

use App\Shop\Help\HelpRepository;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;

/**
 * Help pages (FAQ, shipping, returns, …): one document per section, cited
 * with the section anchor, e.g. /de/hilfe/versand#lieferzeiten.
 */
class HelpKnowledgeSource implements KnowledgeSource
{
    public function __construct(private readonly HelpRepository $help) {}

    public function name(): string
    {
        return 'help';
    }

    public function documents(string $locale): iterable
    {
        foreach ($this->help->sections($locale) as $section) {
            yield new Document(
                key: "{$section->pageKey}#{$section->anchor}",
                locale: $locale,
                title: $section->title(),
                content: $section->markdown,
                url: $section->url(),
                // Only the section's own headings: the page title is shared by all
                // sections of a page and would make them tie in fuzzy matching.
                keywords: array_values(array_filter([$section->heading, $section->group])),
                metadata: ['page' => $section->pageKey, 'anchor' => $section->anchor],
            );
        }
    }
}
