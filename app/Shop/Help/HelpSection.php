<?php

namespace App\Shop\Help;

/**
 * One addressable section of a help page: the unit that is indexed for
 * retrieval and cited as a source (page URL + anchor).
 */
final readonly class HelpSection
{
    public function __construct(
        public string $pageKey,
        public string $locale,
        public string $pageTitle,
        public string $anchor,
        public string $heading,
        public ?string $group,
        public string $markdown,
        public string $path,
    ) {}

    /**
     * Relative URL with anchor, e.g. /de/hilfe/versand#lieferzeiten.
     */
    public function url(): string
    {
        return $this->path.'#'.$this->anchor;
    }

    /**
     * Breadcrumb-like title, e.g. "Häufige Fragen (FAQ) › Bestellung › Wo finde ich …".
     */
    public function title(): string
    {
        return implode(' › ', array_filter([$this->pageTitle, $this->group, $this->heading]));
    }
}
