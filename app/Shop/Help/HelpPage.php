<?php

namespace App\Shop\Help;

final readonly class HelpPage
{
    /**
     * @param  list<HelpSection>  $sections
     */
    public function __construct(
        public string $key,
        public string $locale,
        public string $slug,
        public string $path,
        public string $title,
        public string $html,
        public array $sections,
    ) {}

    public function section(string $anchor): ?HelpSection
    {
        foreach ($this->sections as $section) {
            if ($section->anchor === $anchor) {
                return $section;
            }
        }

        return null;
    }
}
